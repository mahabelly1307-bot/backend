<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Company;
use App\Models\User;
use App\Notifications\AccountResetMail;
use App\Notifications\AccountVerificationMail;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_login_and_token_revocation_work(): void
    {
        $this->seed([RoleSeeder::class, DepartmentSeeder::class]);

        $credentials = ['email' => 'nouveau@example.test', 'password' => 'Exemple#129'];
        $this->postJson('/api/auth/register', $credentials + [
            'name' => 'Client test',
            'account_type' => 'individual',
            'password_confirmation' => $credentials['password'],
        ])->assertCreated()->assertJsonPath('user.role.slug', 'client')->assertJsonPath('user.department', null)
            ->assertJsonPath('user.company_id', null);
        $this->postJson('/api/auth/login', array_replace($credentials, ['password' => 'Incorrect#129']))->assertUnauthorized();

        $token = $this->postJson('/api/auth/login', $credentials)->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email', $credentials['email']);
        $this->postJson('/api/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_registration_creates_a_company_without_allowing_access_to_an_existing_one(): void
    {
        $this->seed(RoleSeeder::class);
        Department::create(['name' => 'Administration', 'is_active' => true]);
        $company = Company::create(['name' => 'Entreprise existante']);
        $service = $company->departments()->create(['name' => 'Comptabilité']);
        $body = ['name' => 'Client test', 'email' => 'choix@example.test', 'password' => 'Exemple#129',
            'password_confirmation' => 'Exemple#129', 'department_name' => 'Comptabilité'];

        $this->getJson('/api/auth/departments')->assertOk()->assertExactJson(['data' => []]);
        $this->postJson('/api/auth/register', $body + ['company_name' => $company->name])
            ->assertUnprocessable()->assertJsonValidationErrors('company_name');
        $this->postJson('/api/auth/register', $body + ['company_name' => 'Nouvelle entreprise', 'department_id' => $service->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->postJson('/api/auth/register', $body + ['company_name' => 'Nouvelle entreprise'])
            ->assertCreated()->assertJsonPath('user.role.slug', 'company_client')
            ->assertJsonPath('user.company.name', 'Nouvelle entreprise')
            ->assertJsonPath('user.department.name', 'Comptabilité');
    }

    public function test_profile_and_password_updates_require_the_current_password_where_appropriate(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->client()->create(['password' => 'Actuel#129']);
        $token = $this->postJson('/api/auth/login', [
            'email' => $user->email, 'password' => 'Actuel#129',
        ])->assertOk()->json('token');

        $this->withToken($token)->putJson('/api/auth/profile', ['name' => 'Nom corrigé'])->assertOk();
        $this->putJson('/api/auth/profile', ['email' => 'autre@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $body = ['password' => 'Nouveau#129', 'password_confirmation' => 'Nouveau#129'];
        $this->putJson('/api/auth/password', $body + ['current_password' => 'Incorrect#129'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/auth/password', $body + ['current_password' => 'Actuel#129'])->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Nouveau#129'])->assertOk();
    }

    public function test_password_recovery_is_single_use_and_revokes_sessions(): void
    {
        $this->seed(RoleSeeder::class);
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $user = User::factory()->client()->create();
        $existing = $user->createToken('test');
        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();
        $sent = Notification::sent($user, AccountResetMail::class)->sole();
        $this->assertStringContainsString('/reset-password?token=', $sent->toMail($user)->actionUrl);

        $payload = ['email' => $user->email, 'token' => $sent->token,
            'password' => 'Recupere#129', 'password_confirmation' => 'Recupere#129'];
        $this->postJson('/api/auth/reset-password', $payload)->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $existing->accessToken->id]);
        $this->postJson('/api/auth/reset-password', $payload)->assertUnprocessable();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $payload['password']])->assertOk();
    }

    public function test_sensitive_mail_is_never_queued_for_logging_or_fallback_logging(): void
    {
        $this->seed(RoleSeeder::class);
        Notification::fake();
        $user = User::factory()->client()->unverified()->create();
        foreach (['log', 'failover'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertServiceUnavailable();
        }

        $this->withToken($user->createToken('test')->plainTextToken)
            ->postJson('/api/auth/email/resend')->assertServiceUnavailable();
        Notification::assertNothingSent();
    }

    public function test_email_verification_requires_a_signed_link(): void
    {
        $this->seed(RoleSeeder::class);
        config(['mail.default' => 'smtp']);
        Notification::fake();
        $user = User::factory()->client()->unverified()->create();

        $this->withToken($user->createToken('test')->plainTextToken)->postJson('/api/auth/email/resend')->assertOk();
        Notification::assertSentTo($user, AccountVerificationMail::class);

        $parameters = ['id' => $user->id, 'hash' => sha1($user->email)];
        $this->get(route('verification.verify', $parameters))->assertForbidden();
        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), $parameters);
        $this->get($link)->assertRedirect(config('app.frontend_url').'/login?email-verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
}
