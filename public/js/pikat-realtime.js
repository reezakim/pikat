// Sinyal real time PIKAT (P43), lihat App\Services\SinyalRealtime. Hanya dimuat bila PIKAT_REALTIME menyala.
//
// Sinyalnya kosong: "ada yang baru". Isinya tetap diambil lewat permintaan Livewire biasa.
// - Lonceng langsung dimuat ulang, dan suaranya mengikuti aturan yang sama dengan polling (pikat-suara.js).
// - Komponen bertanda data-pikat-segar disegarkan. Selama ada jendela terbuka atau kursor di kolom isiannya, penyegaran
//   ditunda dengan penahan milik pikat-polling.js, lalu dijalankan satu kali.
// - Sinyal beruntun dalam JEDA_GABUNG digabung menjadi satu penyegaran.
// - Setelah koneksi yang putus tersambung lagi, semuanya disegarkan satu kali, karena sinyal selama putus tidak diulang.
// Polling tidak diubah dan tetap berjalan sebagai cadangan.
(() => {
    if (window.pikatRealtime) {
        return;
    }
    window.pikatRealtime = true;

    const JEDA_GABUNG = 300;
    const JEDA_PERIKSA = 500;
    const { kanal, event } = document.currentScript.dataset;

    let penggabung = null;
    let pemeriksa = null;
    const tertunda = new Set();

    const idBertanda = () => new Set(
        [...document.querySelectorAll('[data-pikat-segar]')]
            .map((el) => el.closest('[wire\\:id]')?.getAttribute('wire:id'))
            .filter(Boolean),
    );

    const segarkanTertunda = () => {
        pemeriksa = null;

        tertunda.forEach((id) => {
            const komponen = window.Livewire.find(id);

            if (! komponen) {
                tertunda.delete(id);
            } else if (! window.pikatPolling?.ditahan({ el: komponen.$el })) {
                tertunda.delete(id);
                komponen.$refresh();
            }
        });

        if (tertunda.size > 0) {
            pemeriksa = setTimeout(segarkanTertunda, JEDA_PERIKSA);
        }
    };

    const segarkan = () => {
        penggabung = null;
        window.Livewire.dispatch('databaseNotificationsSent');
        idBertanda().forEach((id) => tertunda.add(id));
        clearTimeout(pemeriksa);
        segarkanTertunda();
    };

    const adaKabar = () => {
        penggabung ??= setTimeout(segarkan, JEDA_GABUNG);
    };

    const pasang = () => {
        let pernahTersambung = false;

        window.Echo.private(kanal)
            .listen(`.${event}`, adaKabar)
            // Dipanggil setiap kali kanal berhasil didengar, termasuk setelah tersambung lagi.
            .subscribed(() => {
                if (pernahTersambung) {
                    adaKabar();
                }
                pernahTersambung = true;
            });
    };

    document.addEventListener('livewire:navigated', () => {
        tertunda.clear();
        clearTimeout(pemeriksa);
        pemeriksa = null;
    });

    if (window.Echo) {
        pasang();
    } else {
        window.addEventListener('EchoLoaded', pasang, { once: true });
    }
})();
