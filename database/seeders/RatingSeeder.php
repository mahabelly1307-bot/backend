<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Ticket;
use App\Models\Rating;
use App\Models\TicketHistory;

class RatingSeeder extends Seeder
{
    public function run(): void
    {
        $tickets = Ticket::byStatus('closed')
            ->where('reference', 'like', 'SD-DEMO-%')
            ->whereNotNull('resolved_by')
            ->whereDoesntHave('rating')
            ->get();

        foreach ($tickets as $ticket) {

            DB::transaction(function () use ($ticket) {

                $factory = Rating::factory()
                    ->forTicket($ticket);

                $random = fake()->numberBetween(1, 100);

                if ($random <= 15) {
                    $factory = $factory->negative();
                } elseif ($random >= 80) {
                    $factory = $factory->excellent();
                }

                $rating = $factory->create()->refresh();

                TicketHistory::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $ticket->user_id,
                    'action' => 'rated',

                    'description' =>
                        "Technicien évalué : {$rating->score}/5",

                    'new_values' => [
                        'rating_id' => $rating->id,
                        'technician_id' => $rating->technician_id,
                        'score' => $rating->score,
                    ],

                    'created_at' => $rating->created_at,
                ]);
            });
        }
    }
}