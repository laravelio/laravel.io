<?php

return [
    'x' => [
        'client_id' => env('X_CLIENT_ID'),
        'client_secret' => env('X_CLIENT_SECRET'),
    ],

    'moderation' => [
        'provider' => env('AI_MODERATION_PROVIDER', 'laravel-cloud'),
        'model' => env('AI_MODERATION_MODEL') ?: null,
        'timeout' => 30,
    ],
];
