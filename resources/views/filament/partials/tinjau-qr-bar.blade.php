{{-- Bilah pemindai QR kamera & USB scanner di bagian atas daftar unit modal Tinjau pengajuan. --}}
<div class="pikat-tinjau-qr" data-pikat-tinjau-bar>
    <label for="pikat-tinjau-usb-input" class="pikat-tinjau-qr-label">
        Alokasi cepat dengan stiker QR
    </label>
    <div class="pikat-tinjau-qr-baris">
        <input
            id="pikat-tinjau-usb-input"
            type="text"
            class="pikat-tinjau-qr-input"
            data-pikat-tinjau-usb
            autocomplete="off"
            spellcheck="false"
            placeholder="Scan USB atau ketik nomor inventaris, lalu Enter"
        >
        <button
            type="button"
            class="pikat-qr-btn"
            data-pikat-qr-trigger="tinjau-unit"
        >
            <x-filament::icon icon="heroicon-o-qr-code" class="pikat-ikon" aria-hidden="true" />
            <span>Scan QR unit</span>
        </button>
    </div>
    <p
        wire:ignore
        class="pikat-qr-umpan"
        data-pikat-tinjau-umpan
        role="status"
        aria-live="polite"
        hidden
    ></p>
</div>
