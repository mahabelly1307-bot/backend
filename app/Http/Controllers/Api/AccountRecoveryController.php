<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AccountRecoveryController extends Controller
{
    public function forgot(Request $request): JsonResponse
    {
        $this->checkMailer();
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = strtolower(trim($data['email']));
        Password::sendResetLink(['email' => $email, 'is_active' => true]);

        return response()->json(['message' => 'Si un compte actif utilise cette adresse, un lien de réinitialisation sera envoyé.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'max:72', PasswordRule::min(8)->mixedCase()->numbers()->symbols()],
        ]);
        $credentials['email'] = strtolower(trim($credentials['email']));
        $status = DB::transaction(function () use ($credentials) {
            $account = User::active()->where('email', $credentials['email'])->lockForUpdate()->first();
            if ($account === null) {
                return Password::INVALID_USER;
            }

            return Password::reset($credentials + ['is_active' => true], function (User $user, string $password) {
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                $user->save();
                $user->tokens()->delete();
                DB::afterCommit(fn () => event(new PasswordReset($user)));
            });
        }, attempts: 3);

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Le lien est invalide ou a expiré.']);
        }

        return response()->json(['message' => 'Votre mot de passe a été réinitialisé.']);
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $this->checkMailer();
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['message' => $user->hasVerifiedEmail() ? 'Votre adresse est déjà vérifiée.' : 'Le lien de vérification a été envoyé.']);
    }

    public function verify(string $id, string $hash): RedirectResponse
    {
        $user = User::active()->findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->away(rtrim(config('app.frontend_url'), '/').'/login?email-verified=1');
    }

    private function checkMailer(): void
    {
        abort_if(! app()->environment('testing') && in_array(config('mail.default'), ['log', 'array', null], true),
            503, 'Le service d’e-mail est indisponible.');
    }
}
