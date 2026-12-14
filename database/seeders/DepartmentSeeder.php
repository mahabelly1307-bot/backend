<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Department;
use App\Models\Company;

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
            Department::withTrashed()->updateOrCreate(
                ['name' => $name, 'company_id' => Company::INTERNAL_ID],
                [
                    'description' => $description,
                    'is_active' => true,
                ]
            );
        }
    }
}
