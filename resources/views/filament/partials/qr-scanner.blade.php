{{-- Modal pemindai QR global panel Admin (staf berhak manageLabels). html5-qrcode di-import lazy saat tombol diklik. --}}
<meta
    name="pikat-qr-scan"
    data-endpoint="{{ route('admin.aset.scan-tercatat', [], false) }}"
    data-csrf="{{ csrf_token() }}"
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
