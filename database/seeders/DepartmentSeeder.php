<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Department;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            'Informatique' => 'Gestion des systèmes informatiques.',
            'Ressources humaines' => 'Gestion du personnel.',
            'Administration' => 'Services administratifs.',
            'Maintenance' => 'Maintenance des équipements.',
            'Commercial' => 'Gestion commerciale et clients.',
        ];

        foreach ($departments as $name => $description) {
            Department::updateOrCreate(
                ['name' => $name],
                [
                    'description' => $description,
                    'is_active' => true,
                ]
            );
        }
    }
}