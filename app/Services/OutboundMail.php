<?php

namespace App\Services;

class OutboundMail
{
    public static function available(): bool
    {
        return self::canDeliver(config('mail.default'), []);
    }

    private static function canDeliver(?string $name, array $visited): bool
    {
        if ($name === null || in_array($name, $visited, true)) {
            return false;
        }

        $mailer = config('mail.mailers.'.$name, []);
        $transport = $mailer['transport'] ?? null;

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $children = $mailer['mailers'] ?? [];
            $visited[] = $name;

            return $children !== [] && collect($children)->every(fn ($child) => self::canDeliver($child, $visited));
        }

        return $transport !== null && ! in_array($transport, ['log', 'array'], true);
    }
}
