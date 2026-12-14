<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\Company;
use App\Models\Role;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    // Inscription d'un client

    public function registrationDepartments(): JsonResponse
    {
        abort_unless(Setting::getValue('registration_enabled', true), 403, 'Les inscriptions sont désactivées.');

        return response()->json(['data' => []]);
    }

    public function register(
        RegisterRequest $request
    ): JsonResponse {

        if (!Setting::getValue('registration_enabled', true)) {
            return response()->json([
                'success' => false,
                'message' => 'Les inscriptions sont désactivées.',
            ], 403);
        }

        $data = $request->validated();

        $role = Role::where('slug', isset($data['company_name']) ? 'company_client' : 'client')
            ->firstOrFail();

        $user = DB::transaction(function () use ($data, $role) {

            $user = new User();

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
            ]);

            $user->role_id = $role->id;
            if (isset($data['company_name'])) {
                $company = Company::create(['name' => $data['company_name']]);
                $user->company_id = $company->id;
                if (isset($data['department_name'])) {
                    $user->department_id = $company->departments()->create(['name' => $data['department_name']])->id;
                }
            }
            $user->is_active = true;

            $user->save();

            return $user;
        });

        $user->load(['role', 'department.company', 'company']);

        return response()->json([
            'success' => true,
            'message' => 'Votre compte a été créé avec succès.',
            'user' => new UserResource($user),
        ], 201);
    }

    // Connexion

    public function login(
        LoginRequest $request
    ): JsonResponse {

        $data = $request->validated();

        $user = User::with(['role', 'department.company', 'company'])
            ->where('email', $data['email'])
            ->first();

        if (!$user || !Hash::check(
            $data['password'],
            $user->password
        )) {
            return response()->json([
                'success' => false,
                'message' => 'Email ou mot de passe incorrect.',
            ], 401);
        }

        if (!$user->is_active) {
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
                'message' => 'Votre compte ne possède pas de rôle valide.',
            ], 403);
        }

        $token = $user->createToken(
            $data['device_name'] ?? 'supportdesk-web',
            ['*'],
            now()->addHours(24)
        )->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Connexion réussie.',
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 86400,
            'user' => new UserResource($user),
        ]);
    }

    // Utilisateur connecté

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()
            ->load(['role', 'department.company', 'company']);

        return response()->json([
            'success' => true,
            'user' => new UserResource($user),
        ]);
    }

    // Modifier le profil

    public function updateProfile(
        UpdateProfileRequest $request
    ): JsonResponse {

        $user = $request->user();

        $user->fill(
            $request->safe()->only([
                'name',
                'email',
                'phone',
            ])
        );

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $user->load(['role', 'department.company', 'company']);

        return response()->json([
            'success' => true,
            'message' => 'Profil modifié avec succès.',
            'user' => new UserResource($user),
        ]);
    }

    // Modifier le mot de passe

    public function changePassword(
        ChangePasswordRequest $request
    ): JsonResponse {

        $user = $request->user();

        DB::transaction(function () use ($user, $request) {

            $user->password = Hash::make(
                $request->validated('password')
            );

            $user->save();

            // Révoquer tous les tokens existants
            $user->tokens()->delete();
        });

        return response()->json([
            'success' => true,
            'message' =>
                'Mot de passe modifié. Veuillez vous reconnecter.',
        ]);
    }

    // Déconnexion de l'appareil actuel

    public function logout(Request $request): JsonResponse
    {
        $request->user()
            ->currentAccessToken()
            ?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Déconnexion réussie.',
        ]);
    }

    // Déconnexion de tous les appareils

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' =>
                'Vous êtes déconnecté de tous les appareils.',
        ]);
    }
}
