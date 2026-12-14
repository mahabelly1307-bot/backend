<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\OutboundMail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class AccountVerificationMail extends VerifyEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public function __construct(private string $recipient)
    {
        $this->afterCommit();
        $this->locale('fr');
    }

    public function shouldSend(User $user, string $channel): bool
    {
        return OutboundMail::available()
            && $user->is_active
            && $user->email === $this->recipient
            && ! $user->hasVerifiedEmail();
    }

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Vérifier votre adresse e-mail SupportDesk')
            ->greeting('Bonjour,')
            ->line('Confirmez cette adresse pour votre compte SupportDesk.')
            ->action('Vérifier mon adresse e-mail', $url)
            ->salutation('L’équipe SupportDesk');
    }
}
