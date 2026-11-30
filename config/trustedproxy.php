<?php

return [
    // Alamat atau subnet proxy (misal cloudflared), dipisah koma. Kosong = tidak memercayai siapa pun.
    // Jangan memakai "*": siapa pun bisa memalsukan alamat IP, padahal batas login bergantung padanya.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
