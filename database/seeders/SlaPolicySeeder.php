<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Priority;
use App\Models\SlaPolicy;

class SlaPolicySeeder extends Seeder
{
    public function run(): void
    {
        $policies = [
            ['low', 'SLA Basse', 1440, 4320],
            ['medium', 'SLA Moyenne', 480, 2880],
            ['high', 'SLA Haute', 120, 720],
            ['critical', 'SLA Critique', 30, 240],
        ];

        foreach ($policies as $policy) {
            $priority = Priority::where(
                'slug',
                $policy[0]
            )->firstOrFail();

            SlaPolicy::updateOrCreate(
                ['priority_id' => $priority->id],
                [
                    'name' => $policy[1],
                    'response_minutes' => $policy[2],
                    'resolution_minutes' => $policy[3],
                    'is_active' => true,
                ]
            );
        }
    }
}