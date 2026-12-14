<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\BrowserPush;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

class SendBrowserPush implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 180;

    public function __construct(private int $subscriptionId, private string $notificationId) {}

    public function uniqueId(): string
    {
        return $this->subscriptionId.':'.$this->notificationId;
    }

    public function backoff(): array
    {
        return [15, 45];
    }

    public function handle(): void
    {
        if (! BrowserPush::enabled()) {
            return;
        }

        $target = PushSubscription::find($this->subscriptionId);
        if ($target === null || ! BrowserPush::supportedEndpoint($target->endpoint)) {
            return;
        }

        $owner = User::active()->find($target->user_id, ['id']);
        if ($owner === null || ! $owner->notifications()->whereKey($this->notificationId)->exists()) {
            return;
        }

        $options = config('notification_channels.push');
        $push = new WebPush(['VAPID' => [
            'subject' => $options['subject'], 'publicKey' => $options['public_key'], 'privateKey' => $options['private_key'],
        ]], ['TTL' => 300], 8, ['allow_redirects' => false]);
        $subscription = Subscription::create([
            'endpoint' => $target->endpoint,
            'keys' => ['p256dh' => $target->p256dh, 'auth' => $target->auth],
        ]);

        try {
            $report = $push->sendOneNotification($subscription, '{}');
        } catch (\Throwable) {
            throw new RuntimeException('Le service push est temporairement indisponible.');
        }

        if ($report->isSubscriptionExpired()) {
            $target->delete();
        } elseif (! $report->isSuccess()) {
            throw new RuntimeException('Le service push a refusé la notification.');
        }
    }
}
