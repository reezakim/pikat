<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta
        name="pikat-scanner-hp-client"
        data-kirim-url="{{ $endpointKirim }}"
        data-csrf="{{ csrf_token() }}"
    >
    <title>Pemindai HP | PIKAT</title>
    <link rel="icon" href="{{ asset('brand/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/pikat-scanner-hp.css') }}?v={{ filemtime(public_path('css/pikat-scanner-hp.css')) }}">
    @vite('resources/js/pikat-scanner-hp.js')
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
                <div class="hp-judul-grup">
                    <h1 class="hp-judul">Pemindai HP · PIKAT</h1>
                    <span class="hp-status-pil" data-hp-status-koneksi data-keadaan="terhubung">
                        <svg class="hp-status-ikon" viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true">
                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/>
                        </svg>
                        <span data-hp-status-teks>Terhubung ke PC</span>
                    </span>
                </div>
            </div>

            <form method="POST" action="{{ $endpointKeluar }}" class="hp-keluar-form">
                @csrf
                <button type="submit" class="hp-keluar-btn">Keluar</button>
            </form>
        </div>
    </header>

    <main class="hp-utama">
        <p class="hp-meta">
            Sesi {{ $namaPetugas }}, berlaku sampai {{ $berlakuSampai }}.
        </p>

        <section class="hp-seksi hp-seksi-kamera" aria-labelledby="hp-kamera-judul">
            <div class="hp-seksi-kepala">
                <h2 id="hp-kamera-judul" class="hp-seksi-judul">Kamera QR</h2>
                <button
                    type="button"
                    class="hp-btn-senter"
                    data-hp-senter
                    aria-pressed="false"
                    hidden
                >
                    <svg class="hp-ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="18" height="18" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z"/>
                    </svg>
                    <span data-hp-senter-label>Nyalakan senter</span>
                </button>
            </div>

            <div
                id="hp-pratinjau"
                class="hp-pratinjau"
                data-hp-pratinjau
                data-keadaan="memuat"
            ></div>

            <p
                class="hp-pesan"
                data-hp-pesan
                data-nada="info"
                role="status"
                aria-live="polite"
            >Menyiapkan kamera belakang...</p>

            <div class="hp-panduan-http" data-hp-panduan-http hidden>
                <p class="hp-panduan-judul">Kamera tidak aktif di koneksi HTTP LAN</p>
                <p class="hp-panduan-teks">
                    Browser HP membutuhkan HTTPS untuk membuka kamera. Untuk uji dengan kabel USB tanpa HTTPS, jalankan perintah ini di PC lalu buka alamat lokal di HP:
                </p>
                <p class="hp-kode-baris"><code>adb reverse tcp:8080 tcp:8080</code></p>
                <p class="hp-panduan-teks">
                    Setelah itu buka <code>http://localhost:8080/admin/scanner-hp</code> atau kirim kode secara manual lewat kolom di bawah.
                </p>
            </div>

            <div class="hp-kamera-aksi">
                <button
                    type="button"
                    class="hp-btn-sekunder"
                    data-hp-coba-lagi
                    hidden
                >Coba buka kamera lagi</button>
            </div>
        </section>

        <section class="hp-seksi" aria-labelledby="hp-manual-judul">
            <form class="hp-manual-form" data-hp-manual-form>
                <label id="hp-manual-judul" for="hp-input-manual" class="hp-label">
                    Input kode manual cadangan
                </label>
                <div class="hp-manual-baris">
                    <input
                        id="hp-input-manual"
                        class="hp-input"
                        data-hp-manual
                        type="text"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        placeholder="Contoh: PIKAT-PER-39"
                    >
                    <button type="submit" class="hp-btn-utama" data-hp-kirim-btn>
                        Kirim ke PC
                    </button>
                </div>
                <p
                    class="hp-umpan"
                    data-hp-umpan
                    data-nada="info"
                    role="status"
                    aria-live="polite"
                    hidden
                ></p>
            </form>
        </section>

        <section class="hp-seksi" aria-labelledby="hp-riwayat-judul">
            <h2 id="hp-riwayat-judul" class="hp-seksi-judul">Riwayat scan terakhir</h2>
            <p class="hp-kosong" data-hp-riwayat-kosong>
                Belum ada QR dipindai. Arahkan kamera ke stiker aset atau masukkan kode manual di atas.
            </p>
            <ol class="hp-riwayat-daftar" data-hp-riwayat-daftar hidden></ol>
        </section>
    </main>
</body>
</html>
