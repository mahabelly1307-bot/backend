<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Role;
use App\Models\Department;
use App\Models\Company;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            return;
        }

        $roles = Role::pluck('id', 'slug');
        $departments = Department::where('company_id', Company::INTERNAL_ID)
            ->whereIn('name', ['Administration', 'Informatique', 'Commercial'])->pluck('id', 'name');

        $accounts = [
            ['Administrateur SupportDesk',
                'admin@supportdesk.test',
                'Admin@123', 'admin'],

            ['Mohamed Amine',
                'manager@supportdesk.test',
                'Manager@123', 'manager'],

            ['Fatima Zahra',
                'manager2@supportdesk.test',
                'Manager@123', 'manager'],

            ['Ahmed Benali',
                'technician@supportdesk.test',
                'Tech@123', 'technician'],

            ['Sara Amine',
                'technician2@supportdesk.test',
                'Tech@123', 'technician'],

            ['Youssef Karim',
                'technician3@supportdesk.test',
                'Tech@123', 'technician'],

            ['Zakaria Idrissi',
                'technician4@supportdesk.test',
                'Tech@123', 'technician'],

            ['Omar Alami',
                'technician5@supportdesk.test',
                'Tech@123', 'technician'],

            ['Client Test',
                'client@supportdesk.test',
                'Client@123', 'client'],
        ];

        for ($i = 2; $i <= 10; $i++) {
            $accounts[] = [
                fake()->name(),
                "client{$i}@supportdesk.test",
                'Client@123',
                'client',
            ];
        }

        foreach ($accounts as $account) {

            $user = User::firstOrNew([
                'email' => $account[1],
            ]);

            if (!$user->exists) {
                $user->forceFill([
                    'name' => $account[0],
                    'password' => Hash::make($account[2]),
                    'role_id' => $roles[$account[3]],
                    'department_id' => $departments[match ($account[3]) {
                        'admin' => 'Administration',
                        'client' => null,
                        default => 'Informatique',
                    }] ?? null,
                    'email_verified_at' => now(),
                    'is_active' => true,
                ])->save();
            }
        }
    }
}
