<?php

/*
 * Hanya bagian yang diubah dari bawaan Livewire. Laravel menggabungkan config paket per kunci teratas,
 * jadi seluruh isi temporary_file_upload ditulis lengkap.
 */
return [
    // Unggahan sementara diterima sebelum formulir disimpan. Tanpa aturan ini, siapa pun yang login bisa
    // mengirim berkas apa saja sebesar 12 MB, 60 kali per menit, dan berkasnya baru dibersihkan setelah 24 jam.
    // Satu-satunya isian unggah di PIKAT adalah foto (FotoProfil, FotoBarang): JPG, PNG, WebP, maksimal 5 MB.
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        'directory' => null,
        'middleware' => 'throttle:10,1',
        'preview_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
