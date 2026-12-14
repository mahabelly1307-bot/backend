<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Administrateur',
                'slug' => 'admin',
                'description' => 'Administration complète du système.',
            ],
            [
                'name' => 'Responsable support',
                'slug' => 'manager',
                'description' => 'Gestion et supervision des tickets.',
            ],
            [
                'name' => 'Technicien',
                'slug' => 'technician',
                'description' => 'Traitement des réclamations.',
            ],
            [
                'name' => 'Client individuel',
                'slug' => 'client',
                'description' => 'Création et suivi des réclamations.',
            ],
            [
                'name' => 'Responsable entreprise',
                'slug' => 'company_client',
                'description' => 'Suit les réclamations et gère les services de son entreprise.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['slug' => $role['slug']],
                $role
            );
        }
    }
}
