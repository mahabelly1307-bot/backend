<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Status;

class StatusSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            ['Nouveau', 'new', '#2563EB', false],
            ['Assigné', 'assigned', '#9333EA', false],
            ['En cours', 'in_progress', '#F97316', false],
            ['En attente', 'on_hold', '#64748B', false],
            ['Résolu', 'resolved', '#16A34A', false],
            ['Clôturé', 'closed', '#475569', true],
            ['Réouvert', 'reopened', '#DC2626', false],
            ['Annulé', 'cancelled', '#991B1B', true],
        ];

        foreach ($statuses as $status) {
            Status::updateOrCreate(
                ['slug' => $status[1]],
                [
                    'name' => $status[0],
                    'color' => $status[2],
                    'is_final' => $status[3],
                ]
            );
        }
    }
}