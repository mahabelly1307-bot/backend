<?php

namespace App\Services;

use App\Events\NotificationInboxChanged;
use App\Jobs\SendBrowserPush;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketMail;
use Illuminate\Support\Str;

class TicketNotifications
{
    private const LABELS = [
        'ticket.created' => 'Nouveau ticket',
        'ticket.assigned' => 'Ticket affecté',
        'ticket.auto_assigned' => 'Ticket affecté automatiquement',
        'ticket.reassigned' => 'Ticket réaffecté',
        'ticket.in_progress' => 'Ticket en cours',
        'ticket.on_hold' => 'Ticket en attente',
        'ticket.resolved' => 'Ticket résolu',
        'ticket.closed' => 'Ticket clôturé',
        'ticket.reopened' => 'Ticket rouvert',
        'ticket.cancelled' => 'Ticket annulé',
        'comment.created' => 'Nouveau commentaire',
        'comment.internal_created' => 'Nouvelle note interne',
        'rating.low' => 'Évaluation faible',
        'sla.response_warning' => 'Échéance de réponse proche',
        'sla.response_breached' => 'Échéance de réponse dépassée',
        'sla.resolution_warning' => 'Échéance de résolution proche',
        'sla.resolution_breached' => 'Échéance de résolution dépassée',
    ];

    public function send(Ticket $ticket, string $event, ?int $actor = null): void
    {
        if (! isset(self::LABELS[$event])) {
            return;
        }

        $database = Setting::getValue('database_notifications_enabled', true);
        $email = Setting::getValue('email_notifications_enabled', false)
            && ! in_array(config('mail.default'), ['log', 'array', null], true);
        if (! $database && ! $email) {
            return;
        }

        $staffOnly = $event === 'rating.low' || str_starts_with($event, 'sla.');
        $internal = $staffOnly || $event === 'comment.internal_created';
        $technician = $event === 'rating.low' ? null : $ticket->activeAssignment()->value('technician_id');
        $owner = $internal ? null : $ticket->user_id;
        $recipients = User::active()->where(function ($users) use ($technician, $owner) {
            $users->whereHas('role', fn ($role) => $role->whereIn('slug', ['admin', 'manager']));
            if ($technician !== null) {
                $users->orWhere(fn ($member) => $member->whereKey($technician)->technicians());
            }
            if ($owner !== null) {
                $users->orWhereKey($owner);
            }
        });
        if ($actor !== null) {
            $recipients->whereKeyNot($actor);
        }

        $payload = ['event' => $event, 'label' => self::LABELS[$event], 'ticket_id' => $ticket->id, 'reference' => $ticket->reference];
        $push = $database && BrowserPush::enabled();
        $recipients->chunkById(100, function ($users) use ($database, $email, $push, $payload) {
            $subscriptions = $push ? PushSubscription::whereIn('user_id', $users->modelKeys())->get(['id', 'user_id'])->groupBy('user_id') : collect();
            foreach ($users as $user) {
                if ($database) {
                    $id = (string) Str::uuid();
                    $user->notifications()->create(['id' => $id, 'type' => 'supportdesk.ticket', 'data' => $payload]);
                    $this->inboxChanged($user->id);
                    foreach ($subscriptions->get($user->id, []) as $subscription) {
                        SendBrowserPush::dispatch($subscription->id, $id)->afterCommit();
                    }
                }
                if ($email && $user->email_verified_at !== null) {
                    $user->notify(new TicketMail($payload['label'], $payload['reference']));
                }
            }
        });
    }

    public function inboxChanged(int $userId): void
    {
        if (config('broadcasting.default') === 'reverb') {
            event(new NotificationInboxChanged($userId));
        }
    }
}
