<?php

// Hanya koneksi yang berbeda dari bawaan Laravel. Driver bawaannya tetap BROADCAST_CONNECTION, dan diganti menjadi
// "reverb" oleh App\Support\Realtime hanya bila PIKAT_REALTIME=true.
return [
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [
        // app dan scheduler mengirim sinyal lewat jaringan dalam compose, bukan lewat alamat publik.
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => 'reverb',
                'port' => 8080,
                'scheme' => 'http',
                'useTLS' => false,
                // Batas waktu di sini, bukan di client_options: pustaka Pusher menimpanya dengan 30 detik.
                'timeout' => 1,
            ],
            'client_options' => [
                'connect_timeout' => 1,
            ],
        ],
    ],
];
