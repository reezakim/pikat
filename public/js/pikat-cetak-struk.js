(() => {
    const kabariInduk = (jenis) => {
        if (window.parent && window.parent !== window) {
            try {
                window.parent.postMessage({ type: jenis }, window.location.origin);
            } catch {
                // Abaikan bila tidak dalam konteks frame same-origin.
            }
        }
    };

    window.addEventListener('beforeprint', () => kabariInduk('pikat-struk-cetak-mulai'));
    window.addEventListener('afterprint', () => kabariInduk('pikat-struk-cetak-selesai'));

    document.addEventListener('DOMContentLoaded', () => {
        const tombolCetak = document.querySelector('[data-tombol-cetak]');
        if (tombolCetak) {
            tombolCetak.addEventListener('click', () => {
                window.print();
            });
        }
    });

    // Bila dibuka dengan ?auto=1 (termasuk melalui hidden iframe Konfirmasi ATM), cetak otomatis setelah halaman siap.
    window.addEventListener('load', () => {
        if (document.body?.dataset.autoPrint !== '1') {
            return;
        }

        kabariInduk('pikat-struk-cetak-mulai');
        window.requestAnimationFrame(() => {
            window.print();
        });
    });
})();
