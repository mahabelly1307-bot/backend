<?php

namespace Database\Factories;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

class RatingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quality_score' => fake()->numberBetween(3, 5),
            'speed_score' => fake()->numberBetween(2, 5),
            'communication_score' => fake()->numberBetween(3, 5),
            'professionalism_score' => fake()->numberBetween(3, 5),

            'resolution_status' => 'yes',

            'feedback' => fake()->randomElement([
                'Très bon service, merci.',
                'Technicien professionnel et efficace.',
                'Le problème a été résolu rapidement.',
                'Bonne communication avec le technicien.',
                'Service satisfaisant.',
            ]),
        ];
    }

    public function forTicket(Ticket $ticket): static
    {
        if (!$ticket->canBeRated()) {
            throw new \InvalidArgumentException(
                'Ce ticket ne peut pas être évalué.'
            );
        }

        return $this->state(fn () => [
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
            'technician_id' => $ticket->resolved_by,
            'created_at' => $ticket->closed_at,
            'updated_at' => $ticket->closed_at,
        ]);
    }

    public function excellent(): static
    {
        return $this->state(fn () => [
            'quality_score' => 5,
            'speed_score' => 5,
            'communication_score' => 5,
            'professionalism_score' => 5,
            'feedback' => 'Excellent service !',
        ]);
    }

    public function negative(): static
    {
        return $this->state(fn () => [
            'quality_score' => 2,
            'speed_score' => 1,
            'communication_score' => 2,
            'professionalism_score' => 2,
            'feedback' => 'Le traitement a été trop lent.',
        ]);
    }
}