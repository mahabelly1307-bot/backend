<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class SlaMonitoring
{
    private const DEADLINES = [
        'response' => ['first_response_due_at', 'first_response_at'],
        'resolution' => ['due_at', 'resolved_at'],
    ];

    public function __construct(private TicketNotifications $notifications) {}

    public function check(): int
    {
        if (! Setting::getValue('sla_enabled', true)) {
            return 0;
        }

        $count = 0;
        $now = now();
        $before = $now->copy()->addMinutes(max(1, (int) Setting::getValue('sla_warning_minutes', 60)));
        Ticket::open()
            ->where(fn ($query) => $query->where('first_response_due_at', '<=', $before)->orWhere('due_at', '<=', $before))
            ->select('id')->chunkById(100, function ($tickets) use ($now, $before, &$count) {
                foreach ($tickets as $candidate) {
                    $count += DB::transaction(function () use ($candidate, $now, $before) {
                        $ticket = Ticket::open()->lockForUpdate()->find($candidate->id);
                        if ($ticket === null || $ticket->status->slug === 'cancelled') {
                            return 0;
                        }
                        $sent = 0;
                        foreach (self::DEADLINES as $key => [$deadlineField, $completedField]) {
                            $deadline = $ticket->{$deadlineField};
                            if ($ticket->{$completedField} !== null || $deadline === null || $deadline->gt($before)) {
                                continue;
                            }
                            $state = $deadline->lt($now) ? 'breached' : 'warning';
                            $event = "sla.{$key}_{$state}";
                            if ($ticket->histories()->where('action', $event)->exists()) {
                                continue;
                            }
                            $ticket->histories()->create(['action' => $event, 'description' => 'Alerte SLA générée.']);
                            $this->notifications->send($ticket, $event);
                            $sent++;
                        }

                        return $sent;
                    }, attempts: 3);
                }
            });

        return $count;
    }
}
