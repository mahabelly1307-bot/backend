<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Vous devez vous connecter.',
            ], 401);
        }

        if (!$user->is_active) {

            $user->tokens()->delete();

            return response()->json([
                'success' => false,
                'message' => 'Votre compte est désactivé.',
            ], 403);
        }

        if (!$user->hasAnyRole([
            'admin',
            'manager',
            'technician',
            'client',
            'company_client',
        ])) {
            return response()->json([
                'success' => false,
                'message' => 'Votre rôle est invalide.',
            ], 403);
        }

        return $next($request);
    }
}
