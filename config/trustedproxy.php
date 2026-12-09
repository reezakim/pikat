<?php

return [
    // Alamat atau subnet proxy (misal cloudflared), dipisah koma. Kosong = tidak memercayai siapa pun.
    // "*" memercayai siapa pun yang menyambung langsung, dan batas login bergantung pada alamat IP. Hanya dipakai di demo
    // lewat tunnel, yang port aplikasinya terikat ke 127.0.0.1 sehingga satu-satunya proxy adalah cloudflared.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
