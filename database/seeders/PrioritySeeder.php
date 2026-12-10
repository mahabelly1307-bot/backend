<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Priority;

class PrioritySeeder extends Seeder
{
    public function run(): void
    {
        $priorities = [
            ['Basse', 'low', 1, '#16A34A'],
            ['Moyenne', 'medium', 2, '#2563EB'],
            ['Haute', 'high', 3, '#F97316'],
            ['Critique', 'critical', 4, '#DC2626'],
        ];

        foreach ($priorities as $priority) {
            Priority::updateOrCreate(
                ['slug' => $priority[1]],
                [
                    'name' => $priority[0],
                    'level' => $priority[2],
                    'color' => $priority[3],
                ]
            );
        }
    }
}