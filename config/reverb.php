<?php

$appUrl = (string) env('APP_URL');
$appHost = parse_url($appUrl, PHP_URL_HOST);
$appScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));
$allowedOrigins = array_values(array_filter([$appHost]));

// Pada instalasi HTTP lokal (LAN / uji kabel USB adb reverse lewat localhost), izinkan juga origin localhost.
if ($appScheme !== 'https' && $appHost !== null) {
    $allowedOrigins = array_values(array_unique([...$allowedOrigins, 'localhost', '127.0.0.1']));
}

// Server WebSocket di container "reverb" (docker-compose, profil realtime). Alamat untuk browser ada di config/pikat.php.
return [
    'default' => 'reverb',

    'servers' => [
        'reverb' => [
            'host' => '0.0.0.0',
            'port' => 8080,
            'path' => '',
            'hostname' => null,
            'options' => ['tls' => []],
            'max_request_size' => 10_000,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],
    ],

    'apps' => [
        'provider' => 'config',

        'apps' => [
            [
                'key' => env('REVERB_APP_KEY'),
                'secret' => env('REVERB_APP_SECRET'),
                'app_id' => env('REVERB_APP_ID'),
                'options' => [],
                // Hanya halaman PIKAT sendiri. Nama host tanpa port, sesuai cara Reverb membandingkannya.
                'allowed_origins' => $allowedOrigins,
                'ping_interval' => 60,
                'activity_timeout' => 30,
                'max_connections' => null,
                'max_message_size' => 10_000,
                // Browser hanya mendengar. Tidak ada event yang boleh dikirim dari klien.
                'accept_client_events_from' => 'none',
                'rate_limiting' => ['enabled' => false],
            ],
        ],
    ],
];
