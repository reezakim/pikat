{{-- Modal pemindai QR & pairing HP Remote Scanner global panel Admin (staf berhak manageLabels). --}}
@php
    $sesiHp = app(\App\Services\ScannerPairingService::class)->sesiAktifMilik(auth()->user());
@endphp
<meta
    name="pikat-qr-scan"
    data-endpoint="{{ route('admin.aset.scan-tercatat', [], false) }}"
    data-csrf="{{ csrf_token() }}"
>
<meta
    name="pikat-scanner-hp"
    data-buat-url="{{ route('admin.scanner-hp.sesi.buat', [], false) }}"
    data-status-url="{{ route('admin.scanner-hp.sesi.status', [], false) }}"
    data-cabut-url="{{ route('admin.scanner-hp.sesi.cabut', [], false) }}"
    data-csrf="{{ csrf_token() }}"
    data-realtime-aktif="{{ \App\Support\Realtime::aktif() ? 'true' : 'false' }}"
    data-channel-key="{{ $sesiHp?->channel_key ?? '' }}"
    data-expires-at="{{ $sesiHp?->expires_at?->toIso8601String() ?? '' }}"
    data-expires-label="{{ $sesiHp ? \App\Support\Waktu::tampil($sesiHp->expires_at) : '' }}"
    data-terhubung="{{ $sesiHp?->sudahTerhubung() ? 'true' : 'false' }}"
    data-last-scan-seq="{{ (int) ($sesiHp?->last_scan_seq ?? 0) }}"
>
@vite('resources/js/pikat-qr-pemicu.js')

<div class="pikat-qr-modal" data-pikat-qr-modal data-terbuka="false" hidden>
    <div
        class="pikat-qr-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pikat-qr-judul"
        tabindex="-1"
    >
        <div class="pikat-qr-kepala">
            <div class="pikat-qr-judul-grup">
                <x-filament::icon icon="heroicon-o-qr-code" class="pikat-qr-ikon-judul" aria-hidden="true" />
                <h2 id="pikat-qr-judul" class="pikat-qr-judul" data-pikat-qr-judul>Scan QR</h2>
            </div>
            <button
                type="button"
                class="pikat-qr-tutup"
                data-pikat-qr-tutup
                aria-label="Tutup pemindai QR"
            >
                <x-filament::icon icon="heroicon-o-x-mark" class="pikat-ikon" aria-hidden="true" />
            </button>
        </div>

        <div
            id="pikat-qr-pratinjau"
            class="pikat-qr-pratinjau"
            data-pikat-qr-pratinjau
            data-keadaan="siap"
        ></div>

        <p
            class="pikat-qr-pesan"
            data-pikat-qr-pesan
            data-nada="info"
            role="status"
            aria-live="polite"
            hidden
        ></p>

        <div class="pikat-qr-coba-wrap">
            <button
                type="button"
                class="pikat-qr-aksi-sekunder"
                data-pikat-qr-coba-lagi
                hidden
            >Coba buka kamera lagi</button>
        </div>

        <form class="pikat-qr-manual-form" data-pikat-qr-manual-form>
            <label for="pikat-qr-manual" class="pikat-qr-manual-label">
                Atau pindai dengan USB scanner / ketik nomor inventaris
            </label>
            <div class="pikat-qr-manual-baris">
                <input
                    id="pikat-qr-manual"
                    class="pikat-qr-manual-input"
                    data-pikat-qr-manual
                    type="text"
                    autocomplete="off"
                    spellcheck="false"
                    placeholder="Contoh: PIKAT-ALA-073"
                >
                <button type="submit" class="pikat-qr-aksi-utama">Gunakan kode</button>
            </div>
            <p
                class="pikat-qr-umpan"
                data-pikat-qr-modal-status
                role="status"
                aria-live="polite"
                hidden
            ></p>
        </form>

        <div class="pikat-qr-kaki">
            <button type="button" class="pikat-qr-aksi-sekunder" data-pikat-qr-tutup>Batal</button>
        </div>
    </div>
</div>

<div class="pikat-qr-modal" data-pikat-hp-modal data-terbuka="false" hidden>
    <div
        class="pikat-qr-dialog pikat-hp-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pikat-hp-judul"
        tabindex="-1"
    >
        <div class="pikat-qr-kepala">
            <div class="pikat-qr-judul-grup">
                <x-filament::icon icon="heroicon-o-device-phone-mobile" class="pikat-qr-ikon-judul" aria-hidden="true" />
                <h2 id="pikat-hp-judul" class="pikat-qr-judul">Hubungkan HP sebagai scanner</h2>
            </div>
            <button
                type="button"
                class="pikat-qr-tutup"
                data-pikat-hp-tutup
                aria-label="Tutup dialog hubungkan HP"
            >
                <x-filament::icon icon="heroicon-o-x-mark" class="pikat-ikon" aria-hidden="true" />
            </button>
        </div>

        <p
            class="pikat-qr-pesan pikat-hp-status"
            data-pikat-hp-status
            data-nada="info"
            role="status"
            aria-live="polite"
        >Menunggu HP terhubung...</p>

        <div class="pikat-hp-qr-seksi" data-pikat-hp-qr-seksi>
            <div class="pikat-hp-qr-bingkai" data-pikat-hp-qr-bingkai aria-label="Kode QR pairing HP">
                <span class="pikat-hp-qr-muat" data-pikat-hp-qr-muat>Menyiapkan QR pairing...</span>
            </div>
            <p class="pikat-hp-petunjuk">
                Pindai QR ini dengan kamera HP pada Wi-Fi lab. HP hanya membuka pemindai QR tanpa akses ke panel Admin.
            </p>
        </div>

        <div class="pikat-hp-terhubung-info" data-pikat-hp-terhubung-info hidden>
            <p class="pikat-hp-petunjuk">
                HP terhubung ke layar ini. Anda dapat menutup jendela ini lalu mulai memindai stiker QR aset dari HP.
            </p>
        </div>

        <p class="pikat-hp-berlaku" data-pikat-hp-berlaku hidden></p>

        <div class="pikat-qr-kaki pikat-hp-kaki">
            <button type="button" class="pikat-qr-aksi-utama" data-pikat-hp-buat-baru>Buat QR baru</button>
            <button type="button" class="pikat-hp-aksi-bahaya" data-pikat-hp-putuskan hidden>Putuskan HP</button>
            <button type="button" class="pikat-qr-aksi-sekunder" data-pikat-hp-tutup>Tutup</button>
        </div>
    </div>
</div>

<div class="pikat-hp-toast" data-pikat-hp-toast role="status" aria-live="polite" hidden></div>
