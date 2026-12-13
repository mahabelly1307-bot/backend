<?php

use App\Models\Role;
use App\Models\User;
use App\Services\SlaMonitoring;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('supportdesk:check-sla', function (SlaMonitoring $monitoring) {
    $this->info($monitoring->check().' alerte(s) SLA enregistrée(s).');
})->purpose('Contrôler les échéances de réponse et de résolution');

Schedule::command('supportdesk:check-sla')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('supportdesk:first-admin {email} {--name=Administrateur}', function () {
    $role = Role::where('slug', 'admin')->first();
    if ($role === null) {
        $this->error('Initialisez les données de référence avant de créer le compte.');

        return 1;
    }

    $password = $this->secret('Mot de passe du premier administrateur');
    $data = Validator::make(
        ['email' => strtolower($this->argument('email')), 'name' => $this->option('name'), 'password' => $password],
        ['email' => ['required', 'email', 'max:255', 'unique:users,email'], 'name' => ['required', 'string', 'max:150'],
            'password' => ['required', 'max:72', Password::min(12)->mixedCase()->numbers()->symbols()]],
    )->validate();

    $created = DB::transaction(function () use ($data, $role) {
        Role::query()->lockForUpdate()->findOrFail($role->id);
        if (User::withTrashed()->where('role_id', $role->id)->exists()) {
            return false;
        }

        $user = new User($data);
        $user->role_id = $role->id;
        $user->is_active = true;
        $user->save();

        return true;
    }, attempts: 3);

    if (! $created) {
        $this->error('Un compte administrateur existe déjà.');

        return 1;
    }

    $this->info('Compte administrateur créé.');

    return 0;
})->purpose('Initialiser le premier administrateur sans identifiants de démonstration');
