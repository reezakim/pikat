// Polling status PIKAT (wire:poll dan ->poll() Filament), lihat App\Filament\Support\Polling.
//
// Membuka modal aksi Filament hanya merender ulang bagian modalnya, jadi atribut wire:poll halaman tetap ada
// dan Livewire terus polling. Di sini setiap aksi polling dibatalkan sebelum dikirim selama:
// - ada modal yang terbuka (isian Ajukan, Tinjau, Serahkan, dan lainnya), atau
// - kursor ada di kolom isian komponen itu (misalnya Cari barang),
// supaya isian yang sedang diketik tidak dirender ulang. Polling berikutnya jalan lagi setelah modal ditutup.
(() => {
    if (window.pikatPolling) {
        return;
    }

    const sedangMengisi = (komponen) => {
        const aktif = document.activeElement;

        return aktif !== null
            && aktif.matches('input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]), textarea, select, [contenteditable]')
            && komponen?.el?.contains(aktif);
    };

    // Dipakai juga oleh pikat-realtime.js, supaya sinyal menunggu dengan aturan yang sama.
    const ditahan = (komponen) => document.querySelector('.fi-modal-open') !== null
        || document.querySelector('[data-pikat-qr-modal][data-terbuka="true"]') !== null
        || sedangMengisi(komponen);

    window.pikatPolling = { ditahan };

    const pasang = () => window.Livewire.interceptAction(({ action }) => {
        // Lonceng (fi-no-database) tidak ditahan: render ulangnya tidak menyentuh isian halaman.
        if (action.metadata?.type !== 'poll' || action.component?.el?.classList?.contains('fi-no-database')) {
            return;
        }

        if (ditahan(action.component)) {
            action.cancel();
        }
    });

    if (window.Livewire?.interceptAction) {
        pasang();
    } else {
        document.addEventListener('livewire:init', pasang, { once: true });
    }
})();
