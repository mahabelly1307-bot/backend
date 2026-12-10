<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Données de référence
        $this->call([
            RoleSeeder::class,
            DepartmentSeeder::class,
            CategorySeeder::class,
            PrioritySeeder::class,
            StatusSeeder::class,
            SlaPolicySeeder::class,
            SettingSeeder::class,
        ]);

        // Données fictives uniquement en développement
        if (app()->environment('local', 'testing')) {
            $this->call([
                UserSeeder::class,
                TechnicianSpecialtySeeder::class,
                TicketSeeder::class,
                RatingSeeder::class,
                KnowledgeArticleSeeder::class,
            ]);
        }
    }
}