<?php

return [
    'username' => env('BKT_S2S_USERNAME'),
    'password' => env('BKT_S2S_PASSWORD'),

    'api_port' => (int) env('BKT_S2S_PORT', 7080),

    'reservation_ttl_minutes' => (int) env('BKT_S2S_RESERVATION_TTL_MINUTES', 15),

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('BKT_S2S_ALLOWED_IPS', ''))
    ))),

    'country_map' => [
        'AL' => 'albania',
        'USA' => 'usa',
        'US' => 'usa',
        'CA' => 'usa',
        'GB' => 'uk',
        'UK' => 'uk',
        'IT' => 'italy_greece',
        'GR' => 'italy_greece',
        'BE' => 'eu',
        'DE' => 'eu',
        'FR' => 'eu',
        'SE' => 'eu',
        'AT' => 'eu',
        'TR' => 'eu',
        'EU' => 'eu',
    ],
];
