<?php

namespace App\Notifications;

use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\OutboundMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketMail extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public function __construct(private string $label, private string $reference, private int $ticketId, private bool $staffOnly)
    {
        $this->afterCommit();
        $this->locale('fr');
    }

    public function shouldSend(User $user, string $channel): bool
    {
        return OutboundMail::available()
            && Setting::getValue('email_notifications_enabled', false)
            && $user->is_active && $user->hasVerifiedEmail()
            && (! $this->staffOnly || $user->hasAnyRole(['admin', 'manager', 'technician']))
            && Ticket::visibleTo($user)->whereKey($this->ticketId)->exists();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('SupportDesk — '.$this->label)
            ->greeting('Bonjour,')
            ->line($this->label)
            ->line('Ticket '.$this->reference)
            ->action('Ouvrir le ticket', rtrim(config('app.frontend_url'), '/').'/dashboard/tickets/'.$this->ticketId)
            ->salutation('L’équipe SupportDesk');
    }
}
