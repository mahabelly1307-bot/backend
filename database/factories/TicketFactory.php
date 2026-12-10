<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Category;
use App\Models\Priority;
use App\Models\Status;
use Illuminate\Database\Eloquent\Factories\Factory;

class TicketFactory extends Factory
{
    public function definition(): array
    {
        $client = User::clients()
            ->active()
            ->inRandomOrder()
            ->firstOrFail();

        $priority = Priority::inRandomOrder()
            ->firstOrFail();

        $sla = $priority->slaPolicy;

        $createdAt = now()->subDays(
            fake()->numberBetween(0, 30)
        );

        return [
            'user_id' => $client->id,

            'category_id' => Category::active()
                ->inRandomOrder()->firstOrFail()->id,

            'priority_id' => $priority->id,

            'status_id' => Status::where('slug', 'new')
                ->firstOrFail()->id,

            'department_id' => $client->department_id,

            'title' => fake()->randomElement([
                'Mon ordinateur ne démarre pas',
                'Problème de connexion Internet',
                'Impossible de me connecter',
                'Imprimante non détectée',
                'Erreur lors du lancement du logiciel',
                'Ordinateur très lent',
                'Problème avec le réseau Wi-Fi',
                'Écran noir au démarrage',
                'Impossible de recevoir les emails',
                'Demande de réinitialisation du mot de passe',
            ]),

            'description' => fake()->paragraph(3),

            'first_response_due_at' => $sla
                ? $createdAt->copy()
                    ->addMinutes($sla->response_minutes)
                : null,

            'due_at' => $sla
                ? $createdAt->copy()
                    ->addMinutes($sla->resolution_minutes)
                : null,

            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }
}