<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\OutboundMail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;

class AccountResetMail extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public function __construct(string $token, private string $recipient)
    {
        parent::__construct($token);
        $this->afterCommit();
        $this->locale('fr');
    }

    public function shouldSend(User $user, string $channel): bool
    {
        return OutboundMail::available()
            && $user->is_active
            && $user->email === $this->recipient
            && Password::tokenExists($user, $this->token);
    }

    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('Réinitialiser votre mot de passe SupportDesk')
            ->greeting('Bonjour,')
            ->line('Une réinitialisation du mot de passe de votre compte SupportDesk a été demandée.')
            ->action('Choisir un nouveau mot de passe', $url)
            ->line('Ce lien expire dans '.$minutes.' minutes.')
            ->line('Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer ce message.')
            ->salutation('L’équipe SupportDesk');
    }
}
