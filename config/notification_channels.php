<?php

return [
    'realtime_url' => env('REVERB_PUBLIC_URL'),

    'push' => [
        'subject' => env('VAPID_SUBJECT'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],
];
