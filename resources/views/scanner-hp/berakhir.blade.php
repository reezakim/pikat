<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sesi Pemindai Berakhir | PIKAT</title>
    <link rel="icon" href="{{ asset('brand/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/pikat-scanner-hp.css') }}?v={{ filemtime(public_path('css/pikat-scanner-hp.css')) }}">
</head>
<body>
    <header class="hp-kepala">
        <div class="hp-kepala-dalam">
            <div class="hp-merek">
                <img
                    class="hp-logo"
                    src="{{ asset('brand/pikat-ikon-putih.svg') }}"
                    alt=""
                    width="24"
                    height="24"
                >
                <span class="hp-judul">Pemindai HP · PIKAT</span>
            </div>
        </div>
    </header>

    <main class="hp-utama">
        <section class="hp-seksi hp-berakhir" aria-labelledby="hp-berakhir-judul">
            <h1 id="hp-berakhir-judul" class="hp-berakhir-judul">
                Sesi pemindai berakhir, pindai ulang QR dari PC Toolman
            </h1>
            <p class="hp-berakhir-teks">
                Tautan pemindai ini sudah kedaluwarsa, diputuskan dari PC, atau tidak dikenali. Untuk menyambungkan kembali, buka halaman Meja Kerja atau Unit Aset di PC Toolman, tekan <strong>Hubungkan HP</strong>, lalu pindai QR pairing baru.
            </p>
        </section>
    </main>
</body>
</html>
