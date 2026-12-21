// Pengenalan siswa PIKAT (P37): sambutan dengan animasi alur, lalu tur petunjuk di beranda.
//
// Hanya dimuat dari resources/views/filament/partials/pengenalan.blade.php, yang hanya dirender saat pengenalan akan tampil
// (App\Filament\Support\Pengenalan). GSAP dimuat saat sambutan dibuka (tidak sama sekali bila animasi dikurangi), driver.js
// saat tur dimulai. Langkah tur datang dari server lewat <script id="pikat-pengenalan-data">.
//
// Urutan: sambutan -> (halaman ganti kata sandi bila wajib ganti) -> beranda -> tur. Tahap di antara halaman disimpan di
// sessionStorage tab ini. "Sudah dilihat" dicatat di server dengan satu request saat selesai atau dilewati, jadi tidak muncul
// lagi di komputer mana pun. Tur hanya menjelaskan: tidak menunggu aksi dan tidak meminta mencoba.
import '../css/pikat-tur.css';

(() => {
    if (window.PikatPengenalan) {
        return;
    }

    const sumber = document.getElementById('pikat-pengenalan-data');
    const sambutan = document.querySelector('[data-pengenalan-sambutan]');

    if (sumber === null || sambutan === null) {
        return;
    }

    let data;

    try {
        data = JSON.parse(sumber.textContent);
    } catch (galat) {
        return;
    }

    window.PikatPengenalan = true;

    const kurangiGerak = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------------------------------------------------------------- tahap di tab ini

    /** null: sambutan belum ditutup. 'tur:<id langkah>': sambutan sudah, tur berikutnya mulai dari langkah itu. */
    const KUNCI = 'pikat-pengenalan:' + data.akun;

    const baca = () => {
        try {
            return window.sessionStorage.getItem(KUNCI);
        } catch (galat) {
            return null;
        }
    };

    const simpan = (nilai) => {
        try {
            if (nilai === null) {
                window.sessionStorage.removeItem(KUNCI);
            } else {
                window.sessionStorage.setItem(KUNCI, nilai);
            }
        } catch (galat) {
            // Penyimpanan diblokir: pengenalan tetap berjalan di halaman ini.
        }
    };

    if (data.ulangBaru) {
        simpan(null);
    }

    let sudahDitandai = false;

    /** Selesai atau dilewati: satu request. Tetap terkirim walau halaman berganti. */
    const tandai = () => {
        simpan(null);

        if (sudahDitandai) {
            return;
        }

        sudahDitandai = true;
        fetch(data.tandai, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': data.csrf },
        }).catch(() => {});
    };

    // ---------------------------------------------------------------- bantuan DOM

    const escape = (teks) => String(teks).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    /** Bisa dilihat: punya ukuran, tidak disembunyikan, dan tidak tergeser ke kiri luar layar (menu samping tertutup di HP). */
    const terlihat = (el) => {
        if (!el || !el.isConnected) {
            return false;
        }

        const kotak = el.getBoundingClientRect();

        if ((kotak.width === 0 && kotak.height === 0) || kotak.right <= 0) {
            return false;
        }

        return window.getComputedStyle(el).visibility !== 'hidden';
    };

    const cari = (pemilih) => {
        for (const satu of pemilih) {
            const el = Array.from(document.querySelectorAll(satu)).find(terlihat);

            if (el) {
                return el;
            }
        }

        return null;
    };

    /** Laci Misi demo (hanya di server demo) menutupi sasaran tur di HP; ditutup tanpa animasi. */
    const tutupMisi = () => window.dispatchEvent(new CustomEvent('pikat-misi-tutup'));

    const tanpaGaris = (path) => path.replace(/\/+$/, '');
    const diBeranda = () => tanpaGaris(window.location.pathname) === tanpaGaris(new URL(data.beranda, window.location.href).pathname);

    /** Halaman Profil saya: jendela Ganti kata sandi dibuka lagi (ditahan server selama pengenalan tampil). */
    const bukaGantiSandi = () => {
        if (!data.gantiSandi) {
            return;
        }

        const akar = document.querySelector('.fi-page')?.closest('[wire\\:id]');
        const halaman = akar ? window.Livewire?.find(akar.getAttribute('wire:id')) : null;

        if (halaman) {
            halaman.mountAction('gantiSandi');
        }
    };

    // ---------------------------------------------------------------- sambutan

    const kotak = sambutan.querySelector('[role="dialog"]');
    const alur = sambutan.querySelector('[data-tur-alur]');
    const kendali = sambutan.querySelector('[data-tur-kendali]');
    let animasi = null;
    let fokusSebelum = null;

    const diagramDiam = () => {
        alur.classList.add('is-diam');
        kendali.hidden = true;
        alur.querySelectorAll('[data-tur-simpul]').forEach((el) => el.classList.add('is-lewat'));
    };

    const kunciFokus = (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            lewati();

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const daftar = Array.from(kotak.querySelectorAll('a[href], button:not([disabled])')).filter(terlihat);
        const pertama = daftar[0];
        const terakhir = daftar[daftar.length - 1];

        if (event.shiftKey && (document.activeElement === pertama || document.activeElement === kotak)) {
            event.preventDefault();
            terakhir?.focus();
        } else if (!event.shiftKey && (document.activeElement === terakhir || !kotak.contains(document.activeElement))) {
            event.preventDefault();
            pertama?.focus();
        }
    };

    const bukaSambutan = async () => {
        tutupMisi();
        fokusSebelum = document.activeElement;
        sambutan.hidden = false;
        document.documentElement.classList.add('pikat-tur-terkunci');
        document.addEventListener('keydown', kunciFokus, true);
        kotak.focus();

        if (kurangiGerak()) {
            diagramDiam();

            return;
        }

        try {
            const { pasangAlur } = await import('./tur/alur.js');

            if (!sambutan.hidden) {
                animasi = pasangAlur(alur, kendali);
                animasi.mulai();
            }
        } catch (galat) {
            diagramDiam();
        }
    };

    const tutupSambutan = () => {
        animasi?.hentikan();
        animasi = null;
        sambutan.hidden = true;
        document.documentElement.classList.remove('pikat-tur-terkunci');
        document.removeEventListener('keydown', kunciFokus, true);

        if (fokusSebelum instanceof HTMLElement && fokusSebelum.isConnected) {
            fokusSebelum.focus();
        }
    };

    function lewati() {
        tutupSambutan();
        tandai();
        bukaGantiSandi();
    }

    sambutan.addEventListener('click', (event) => {
        const aksi = event.target.closest('[data-pengenalan-aksi]')?.dataset.pengenalanAksi;

        if (aksi === 'mulai') {
            tutupSambutan();
            simpan('tur:' + (data.langkah[0]?.id ?? ''));

            if (data.gantiSandi) {
                bukaGantiSandi();
            } else {
                lanjutTur();
            }
        } else if (aksi === 'lewati') {
            lewati();
        } else if (aksi === 'ulang') {
            animasi?.ulang();
        } else if (aksi === 'lewati-animasi') {
            animasi?.lewati();
        }
    });

    // ---------------------------------------------------------------- tur petunjuk

    const ada = (pemilih) => pemilih.some((satu) => document.querySelector(satu) !== null);

    /**
     * Langkah yang sasarannya ada di halaman ini; yang tidak ada dilewati diam-diam. Sasaran yang terlihat dipilih saat
     * langkah ditampilkan, bukan di awal: menu samping di HP masih ditata Alpine saat halaman baru dimuat.
     */
    const susunLangkah = () => data.langkah
        .filter((satu) => ada(satu.sasaran) || (satu.cadangan && ada([satu.cadangan.sasaran])))
        .map((satu) => ({
            ...satu,
            /** { el, teks } yang terlihat sekarang. Tidak satu pun terlihat: popover di tengah tanpa sorotan. */
            pilih() {
                const el = cari(satu.sasaran);

                if (el) {
                    return { el, teks: satu.teks };
                }

                const cadangan = satu.cadangan ? cari([satu.cadangan.sasaran]) : null;

                if (cadangan) {
                    return { el: cadangan, teks: satu.cadangan.teks };
                }

                return { el: undefined, teks: satu.teks };
            },
        }));

    const mulaiTur = async () => {
        tutupMisi();
        // Menunggu tata letak awal selesai (menu samping, gambar) sebelum sasaran dipilih.
        await new Promise((selesai) => window.setTimeout(selesai, 300));
        const langkah = susunLangkah();

        if (langkah.length === 0) {
            tandai();

            return;
        }

        let driver;

        try {
            [{ driver }] = await Promise.all([import('driver.js'), import('driver.js/dist/driver.css')]);
        } catch (galat) {
            // Gagal dimuat (koneksi): tidak ditandai, jadi pengenalan dicoba lagi di halaman berikutnya.
            return;
        }

        const idTersimpan = (baca() ?? '').replace(/^tur:/, '');
        const awal = Math.max(0, langkah.findIndex((satu) => satu.id === idTersimpan));
        let selesai = false;

        const pemandu = driver({
            animate: !kurangiGerak(),
            smoothScroll: !kurangiGerak(),
            // Esc = Lewati. Klik di lapisan gelap tidak menutup tur supaya tidak terlewat tanpa sengaja.
            allowClose: true,
            overlayClickBehavior: 'none',
            overlayColor: '#0F172A',
            overlayOpacity: 0.6,
            stagePadding: 6,
            stageRadius: 8,
            popoverOffset: 12,
            popoverClass: 'pikat-tur-popover',
            showButtons: ['next', 'previous'],
            showProgress: true,
            progressText: 'Langkah {{current}} dari {{total}}',
            nextBtnText: 'Lanjut',
            prevBtnText: 'Kembali',
            doneBtnText: 'Selesai',
            steps: langkah.map((satu) => ({
                element: () => satu.pilih().el,
                popover: { title: escape(satu.judul), description: escape(satu.teks) },
            })),
            onHighlightStarted: (el, step, { state }) => {
                simpan('tur:' + langkah[state.activeIndex ?? 0].id);
            },
            onPopoverRender: (popover, { state }) => {
                // Teks mengikuti sasaran yang benar-benar disorot (menu samping atau tombol pembuka menu).
                popover.description.textContent = langkah[state.activeIndex ?? 0].pilih().teks;

                const tombol = document.createElement('button');
                tombol.type = 'button';
                tombol.className = 'pikat-tur-tautan pikat-pengenalan-lewati';
                tombol.textContent = 'Lewati';
                tombol.addEventListener('click', () => akhiri());
                popover.footerButtons.prepend(tombol);
            },
            // Selesai di langkah terakhir, Lewati, dan Esc berakhir di sini.
            onDestroyStarted: () => akhiri(),
        });

        function akhiri() {
            if (selesai) {
                return;
            }

            selesai = true;
            tandai();
            pemandu.destroy();
        }

        pemandu.drive(awal);
    };

    /** Tur berjalan di beranda (Katalog). Dari halaman lain, pindah dulu; tahapnya tersimpan. */
    function lanjutTur() {
        if (diBeranda()) {
            mulaiTur();
        } else {
            window.location.assign(data.beranda);
        }
    }

    // ---------------------------------------------------------------- mulai

    const mulai = () => {
        if (baca() === null) {
            bukaSambutan();
        } else if (data.gantiSandi) {
            bukaGantiSandi();
        } else {
            lanjutTur();
        }
    };

    // Skrip modul berjalan sebelum Livewire mulai; jendela ganti kata sandi butuh Livewire.
    if (window.Livewire?.all?.().length) {
        mulai();
    } else {
        document.addEventListener('livewire:initialized', mulai, { once: true });
    }
})();
