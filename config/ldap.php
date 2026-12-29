<?php
return [
    'default' => env('LDAP_CONNECTION', 'default'),
    'logging' => env('LDAP_LOGGING', true), // Enable LDAP logging
    'connections' => [
        'default' => [
            'hosts' => [env('LDAP_HOST', 'ldap.aleat.dmz')],
            'username' => env('LDAP_USERNAME', 'CN=admin,DC=aleat,DC=dmz'),
            'password' => env('LDAP_PASSWORD', ''),
            'port' => env('LDAP_PORT', 389),
            'base_dn' => env('LDAP_BASE_DN', 'DC=aleat,DC=dmz'),
            'timeout' => env('LDAP_TIMEOUT', 5),
            'use_ssl' => env('LDAP_SSL', false),
            'use_tls' => env('LDAP_TLS', false),
            'use_sasl' => env('LDAP_SASL', false),
        ],
    ],

    'logging' => [
        'enabled' => env('LDAP_LOGGING', true),
        'channel' => env('LOG_CHANNEL', 'stack'),
        'level' => env('LOG_LEVEL', 'info'),
    ],

    'cache' => [
        'enabled' => env('LDAP_CACHE', false),
        'driver' => env('CACHE_DRIVER', 'file'),
    ],
];
