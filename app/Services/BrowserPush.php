<?php

namespace App\Services;

use App\Models\Setting;

class BrowserPush
{
    private const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];

    public static function enabled(): bool
    {
        return filled(config('notification_channels.push.subject'))
            && filled(config('notification_channels.push.public_key'))
            && filled(config('notification_channels.push.private_key'))
            && Setting::getValue('database_notifications_enabled', true)
            && Setting::getValue('push_notifications_enabled', true);
    }

    public static function supportedEndpoint(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        if ($url === false) {
            return false;
        }

        return ($url['scheme'] ?? null) === 'https'
            && in_array(strtolower($url['host'] ?? ''), self::HOSTS, true)
            && ! isset($url['user']) && ! isset($url['pass']) && ! isset($url['fragment'])
            && ($url['port'] ?? 443) === 443
            && strlen($url['path'] ?? '') > 1;
    }
}
