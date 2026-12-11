// Tur terpandu demo PIKAT (P34): sambutan dengan animasi alur (GSAP) dan tur per peran (driver.js).
//
// Hanya dimuat dari resources/views/filament/partials/tur-demo.blade.php, yang hanya dirender di APP_ENV=demo untuk
// siswa, toolman, dan kaprog (App\Filament\Support\MisiDemo). Langkah tur datang dari config/pikat-demo.php lewat
// <script id="pikat-tur-data">. Elemen sasaran ditandai data-tour="...", bukan kelas CSS Filament.
//
// Keadaan (sambutan sudah dilihat, tur aktif, langkah sekarang) disimpan di localStorage per peran, jadi tur berlanjut
// setelah pindah halaman. Langkah yang menunggu aksi peserta tidak memakai timer: tur menilai ulang setelah event yang
// sudah ada (Livewire "morphed", modal Filament dibuka atau ditutup, event "meja-diperbarui" setelah aksi Toolman
// berhasil, menu samping dibuka). Langkah selesai ikut mencentang misinya di panel Misi demo (event pikat-misi-centang).
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { gsap } from 'gsap';
import '../css/pikat-tur.css';

(() => {
    if (window.PikatTur) {
        return;
    }

    const sumber = document.getElementById('pikat-tur-data');

    if (sumber === null) {
        return;
    }

    let data;

    try {
        data = JSON.parse(sumber.textContent);
    } catch (galat) {
        return;
    }

    if (!data || !Array.isArray(data.langkah) || data.langkah.length === 0) {
        return;
    }

    window.PikatTur = true;

    const langkah = data.langkah;
    const KUNCI = 'pikat-demo-tur:' + data.peran;
    const KUNCI_MISI = 'pikat-demo-misi:' + data.peran;
    const kurangiGerak = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------------------------------------------------------------- simpanan

    const bacaJson = (kunci) => {
        try {
            const isi = JSON.parse(window.localStorage.getItem(kunci) || 'null');

            return isi !== null && typeof isi === 'object' ? isi : null;
        } catch (galat) {
            return null;
        }
    };

    /** { sambutan: bool, aktif: bool, langkah: id } */
    let keadaan = bacaJson(KUNCI) ?? {};

    const simpan = () => {
        try {
            window.localStorage.setItem(KUNCI, JSON.stringify(keadaan));
        } catch (galat) {
            // Penyimpanan diblokir (mode privat): tur tetap jalan di halaman ini, hanya tidak berlanjut.
        }
    };

    // ---------------------------------------------------------------- bantuan DOM

    const escape = (teks) => String(teks).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const chip = (teks) => '<span class="pikat-misi-chip">' + escape(teks) + '</span>';
    const teksPolos = (html) => {
        const wadah = document.createElement('div');
        wadah.innerHTML = html;

        return wadah.textContent.replace(/\s+/g, ' ').trim();
    };

    const semua = (nama) => Array.from(document.querySelectorAll('[data-tour="' + CSS.escape(nama) + '"]'));

    /**
     * Bisa dilihat: tidak disembunyikan, punya ukuran, dan tidak tergeser ke kiri luar layar (menu samping yang tertutup
     * di HP). Elemen di kanan layar tetap dihitung: biasanya di dalam tabel yang bisa digulir mendatar.
     */
    const terlihat = (el) => {
        if (!el || !el.isConnected) {
            return false;
        }

        const kotak = el.getBoundingClientRect();

        if (kotak.width === 0 && kotak.height === 0) {
            return false;
        }

        if (kotak.right <= 0) {
            return false;
        }

        return window.getComputedStyle(el).visibility !== 'hidden';
    };

    const cari = (nama) => semua(nama).find(terlihat) ?? null;

    /** Wadah terkecil yang memuat semua elemen bertanda sama (misalnya empat angka Ringkasan). */
    const gabungan = (nama) => {
        const daftar = semua(nama).filter(terlihat);

        if (daftar.length === 0) {
            return null;
        }

        let induk = daftar[0];

        while (induk && !daftar.every((el) => induk.contains(el))) {
            induk = induk.parentElement;
        }

        return induk;
    };

    /** Tombol pembuka menu samping Filament di HP. Dicari lewat atribut ARIA-nya, bukan kelas CSS. */
    const pembukaMenu = () => Array.from(document.querySelectorAll('[aria-controls="fi-main-sidebar"]'))
        .find((el) => terlihat(el) && el.getAttribute('aria-expanded') !== 'true') ?? null;

    const halaman = (kunci) => data.halaman?.[kunci] ?? null;

    const diHalaman = (kunci) => {
        const satu = halaman(kunci);

        return satu !== null && new RegExp(satu.pola).test(window.location.pathname);
    };

    const labelMenu = (nav) => Object.values(data.halaman ?? {}).find((satu) => satu.nav === nav)?.label ?? '';

    const nilaiIsian = (nama) => {
        const el = cari(nama);
        const isian = el?.matches('input, textarea') ? el : el?.querySelector('input, textarea');

        return (isian?.value ?? '').trim();
    };

    // ---------------------------------------------------------------- penilaian langkah

    /** Event yang terjadi sejak langkah sekarang dimulai (misalnya "meja-diperbarui"). */
    const peristiwa = new Set();
    let nilaiAwal = null;

    const terpenuhi = (syarat) => {
        if (!syarat || typeof syarat !== 'object') {
            return false;
        }

        if (syarat.halaman) {
            return diHalaman(syarat.halaman);
        }

        if (syarat.muncul) {
            return cari(syarat.muncul) !== null;
        }

        if (syarat.aktif) {
            return cari(syarat.aktif)?.getAttribute('aria-current') === 'true';
        }

        if (syarat.isi) {
            const nilai = nilaiIsian(syarat.isi);

            return nilai !== '' && nilai !== nilaiAwal;
        }

        if (syarat.peristiwa) {
            return peristiwa.has(syarat.peristiwa);
        }

        return false;
    };

    const indeks = () => langkah.findIndex((satu) => satu.id === keadaan.langkah);

    const keLangkah = (id) => {
        keadaan.langkah = id;
        simpan();
        peristiwa.clear();
        nilaiAwal = null;
    };

    /** Langkah selesai: centang misinya, lalu pindah ke langkah berikutnya. */
    const selesaikan = (satu, centang = true) => {
        if (centang && Number.isInteger(satu.misi)) {
            window.dispatchEvent(new CustomEvent('pikat-misi-centang', { detail: { indeks: satu.misi } }));
        }

        const berikut = langkah[langkah.indexOf(satu) + 1];

        if (berikut === undefined) {
            akhiri();

            return false;
        }

        keLangkah(berikut.id);

        return true;
    };

    // ---------------------------------------------------------------- driver.js

    let pemandu = null;
    /** Yang sedang disorot: { kunci, el, jendela }. */
    let tampil = null;
    let siaran = null;

    const umumkan = (teks) => {
        if (siaran === null) {
            siaran = document.createElement('div');
            siaran.className = 'pikat-tur-sr';
            siaran.setAttribute('aria-live', 'polite');
            document.body.append(siaran);
        }

        siaran.textContent = '';
        window.requestAnimationFrame(() => {
            siaran.textContent = teks;
        });
    };

    const lepasJendela = () => {
        delete document.documentElement.dataset.turJendela;
    };

    /**
     * Ada dialog modal lain yang sedang tampil (jendela aksi, lonceng notifikasi). Dikenali dari atribut ARIA-nya, bukan
     * kelas CSS. Dialog yang memuat sasaran sendiri (menu samping di HP) tidak dihitung.
     */
    const jendelaTerbuka = (sasaran) => Array.from(document.querySelectorAll('[role="dialog"][aria-modal="true"], [role="alertdialog"][aria-modal="true"]'))
        .some((el) => !el.closest('[data-tur-sambutan]') && !(sasaran && el.contains(sasaran)) && Array.from(el.children).some(terlihat));

    const sembunyikan = () => {
        tampil = null;
        lepasJendela();

        if (pemandu?.isActive()) {
            pemandu.destroy();
        }
    };

    const hentikan = () => {
        keadaan.aktif = false;
        simpan();
        tampil = null;
        lepasJendela();
        pemandu?.destroy();
    };

    const buatPemandu = () => driver({
        animate: !kurangiGerak(),
        smoothScroll: !kurangiGerak(),
        allowClose: true,
        overlayClickBehavior: 'none',
        overlayColor: '#0F172A',
        overlayOpacity: 0.6,
        stagePadding: 6,
        stageRadius: 8,
        popoverOffset: 12,
        popoverClass: 'pikat-tur-popover',
        showProgress: false,
        nextBtnText: 'Lanjut',
        prevBtnText: 'Kembali',
        doneBtnText: 'Lanjut',
        closeBtnLabel: 'Tutup tur',
        // Tombol tutup dan Esc menghentikan tur.
        onDestroyStarted: () => hentikan(),
    });

    /**
     * Menyorot satu elemen (atau popover di tengah bila el null).
     * mode: 'lanjut' (tombol Lanjut), 'tunggu' (menunggu aksi), 'kosong' (sasaran tidak ada), 'akhir'.
     */
    const sorot = ({ kunci, el, judul, teks, catatan = null, mode, satu = null }) => {
        // Peserta membuka jendela lain (misalnya menyetujui pengajuan sambil menunggu): popover disembunyikan supaya
        // tidak menutupi tombol jendela itu, dan muncul lagi setelah jendelanya ditutup.
        if (mode !== 'akhir' && jendelaTerbuka(el)) {
            sembunyikan();

            return;
        }

        if (tampil !== null && tampil.kunci === kunci && tampil.el === el && pemandu?.isActive()) {
            pemandu.refresh();

            return;
        }

        lepasJendela();
        tampil = { kunci, el, jendela: false };
        pemandu ??= buatPemandu();

        const nomor = indeks() + 1;
        let isi = '<p>' + teks + '</p>';

        if (catatan) {
            isi += '<p class="pikat-tur-catatan">Catatan: ' + catatan + '</p>';
        }

        if (mode === 'tunggu') {
            isi += '<p class="pikat-tur-petunjuk">Tur lanjut sendiri setelah kamu melakukannya.</p>';
        }

        if (mode !== 'akhir' && nomor > 0) {
            isi += '<p class="pikat-tur-progres">Langkah ' + nomor + ' dari ' + langkah.length + '</p>';
        }

        pemandu.highlight({
            element: el ?? undefined,
            focus: 'popover',
            // Sasaran belum ada: halaman tetap bisa dipakai (misalnya menyetujui pengajuan lain), sambil menunggu.
            allowPageInteraction: mode === 'kosong',
            popover: {
                title: escape(judul),
                description: isi,
                // Sasaran belum ada: popover ke sudut bawah supaya isi halaman tetap bisa dipakai.
                popoverClass: mode === 'kosong' ? 'pikat-tur-popover pikat-tur-sudut' : 'pikat-tur-popover',
                showButtons: mode === 'lanjut' ? ['next', 'close'] : ['close'],
                nextBtnText: 'Lanjut',
                onNextClick: () => {
                    if (mode === 'lanjut' && satu !== null && selesaikan(satu)) {
                        nilai();
                    }
                },
                onPopoverRender: (popover) => tambahTombol(popover, mode, satu),
            },
        });
    };

    /**
     * Langkah di dalam jendela Filament: tanpa lapisan gelap dan popover driver.js, karena popover menutupi tombol
     * kirim di HP. Jendela sudah menggelapkan halaman; petunjuknya (TurDemo::petunjukJendela) ditampilkan di atas isi
     * jendela lewat <html data-tur-jendela>. Fokus tetap di isian jendela, teksnya dibacakan lewat aria-live.
     */
    const tampilkanJendela = (satu, el) => {
        if (tampil !== null && tampil.kunci === satu.id && tampil.el === el) {
            return;
        }

        tampil = { kunci: satu.id, el, jendela: true };

        if (pemandu?.isActive()) {
            pemandu.destroy();
        }

        document.documentElement.dataset.turJendela = satu.sasaran;
        umumkan('Langkah tur: ' + satu.judul + '. ' + teksPolos(satu.teks));
    };

    const tombol = (teks, kelas, aksi) => {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = kelas;
        el.textContent = teks;
        el.addEventListener('click', aksi);

        return el;
    };

    const tautanSurvei = () => {
        try {
            const url = new URL(data.survei);
            const misi = bacaJson(KUNCI_MISI);
            url.searchParams.set('misi_selesai', String(Array.isArray(misi?.selesai) ? misi.selesai.length : 0));

            return url.toString();
        } catch (galat) {
            return data.survei;
        }
    };

    /** Tombol tambahan di popover: "Lewati langkah" saat sasaran tidak ada, dan pilihan di akhir tur. */
    const tambahTombol = (popover, mode, satu) => {
        const tambahan = [];

        if (mode === 'kosong' && satu !== null) {
            tambahan.push(tombol('Lewati langkah', 'pikat-tur-sekunder', () => {
                if (selesaikan(satu, false)) {
                    nilai();
                }
            }));
        }

        if (mode === 'akhir') {
            if (data.survei) {
                const survei = document.createElement('a');
                survei.className = 'pikat-tur-utama';
                survei.href = tautanSurvei();
                survei.textContent = 'Isi survei';
                survei.addEventListener('click', () => pemandu?.destroy());
                tambahan.push(survei);
            }

            tambahan.push(tombol('Coba peran lain', data.survei ? 'pikat-tur-sekunder' : 'pikat-tur-utama', () => {
                document.getElementById('pikat-tur-keluar')?.requestSubmit();
            }));
        }

        if (tambahan.length === 0) {
            return;
        }

        const wadah = document.createElement('div');
        wadah.className = 'pikat-tur-tambahan';
        wadah.append(...tambahan);
        popover.footer.before(wadah);
    };

    // ---------------------------------------------------------------- jalannya tur

    /** Satu putaran penilaian: maju bila aksinya sudah terjadi, mundur bila syaratnya hilang, lalu sorot. */
    const nilai = () => {
        if (!keadaan.aktif || pergi || jedaDiSurvei) {
            return;
        }

        // Batas putaran menjaga dari rantai "kembali" yang berputar.
        for (let putaran = 0; putaran <= langkah.length * 2; putaran++) {
            const i = indeks();

            if (i < 0) {
                keLangkah(langkah[0].id);
                continue;
            }

            const satu = langkah[i];

            if (satu.maju?.isi && nilaiAwal === null) {
                nilaiAwal = nilaiIsian(satu.maju.isi);
            }

            if (terpenuhi(satu.maju)) {
                if (!selesaikan(satu)) {
                    return;
                }

                continue;
            }

            const tujuan = satu.halaman ? halaman(satu.halaman) : null;

            if (tujuan !== null && !diHalaman(satu.halaman)) {
                if (tujuan.nav === null && satu.kembali) {
                    keLangkah(satu.kembali);
                    continue;
                }

                tunjukMenu(satu, tujuan);

                return;
            }

            if (satu.syarat && !terpenuhi(satu.syarat) && satu.kembali) {
                keLangkah(satu.kembali);
                continue;
            }

            const el = satu.sasaran ? (satu.gabung ? gabungan(satu.sasaran) : cari(satu.sasaran)) : null;

            if (satu.sasaran && el === null) {
                if (satu.sasaran.startsWith('nav-') && tunjukPembukaMenu(satu, labelMenu(satu.sasaran))) {
                    return;
                }

                if (satu.jendela && satu.kembali) {
                    keLangkah(satu.kembali);
                    continue;
                }

                sorot({
                    kunci: satu.id + ':kosong',
                    el: null,
                    judul: satu.judul,
                    teks: satu.kosong ?? 'Bagian ini belum ada di layar. Lewati langkah ini atau coba lagi nanti.',
                    mode: 'kosong',
                    satu,
                });

                return;
            }

            if (satu.jendela) {
                tampilkanJendela(satu, el);

                return;
            }

            sorot({
                kunci: satu.id,
                el,
                judul: satu.judul,
                teks: satu.teks,
                catatan: satu.catatan ?? null,
                mode: satu.maju === 'lanjut' ? 'lanjut' : 'tunggu',
                satu,
            });

            return;
        }
    };

    /** Peserta di halaman lain: tunjuk menu halaman tujuan. Langkahnya sendiri tidak berubah. */
    const tunjukMenu = (satu, tujuan) => {
        const nav = tujuan.nav ? cari(tujuan.nav) : null;
        const teks = 'Tur berlanjut di ' + chip(tujuan.label) + '. Buka ' + chip(tujuan.label) + ' dari menu.';

        if (nav !== null) {
            sorot({ kunci: satu.id + ':menu', el: nav, judul: tujuan.label, teks, mode: 'tunggu' });

            return;
        }

        if (tunjukPembukaMenu(satu, tujuan.label)) {
            return;
        }

        sorot({ kunci: satu.id + ':menu', el: null, judul: tujuan.label, teks, mode: 'tunggu' });
    };

    /** Menu samping tertutup (HP): sorot tombol menunya dulu. Terbukanya menu memicu penilaian ulang. */
    const tunjukPembukaMenu = (satu, label) => {
        const pembuka = pembukaMenu();

        if (pembuka === null) {
            return false;
        }

        sorot({
            kunci: satu.id + ':pembuka',
            el: pembuka,
            judul: label,
            teks: 'Tekan tombol menu ini, lalu pilih ' + chip(label) + '.',
            mode: 'tunggu',
        });

        return true;
    };

    const akhiri = () => {
        keadaan.aktif = false;
        keadaan.langkah = null;
        simpan();

        // Dirender setelah putaran penilaian ini selesai.
        window.requestAnimationFrame(() => sorot({
            kunci: 'akhir',
            el: null,
            judul: 'Kamu sudah mencoba alur ' + data.label,
            teks: 'Terima kasih sudah mencoba PIKAT. Ceritakan pengalamanmu lewat survei, atau coba alur peran lain.',
            mode: 'akhir',
        }));
    };

    const mulaiTur = () => {
        jedaDiSurvei = false;
        keadaan = { ...keadaan, sambutan: true, aktif: true };
        keLangkah(langkah[0].id);
        tampil = null;
        // Laci Misi demo ditutup supaya tidak menutupi bagian yang disorot (terutama di HP).
        window.dispatchEvent(new CustomEvent('pikat-misi-tutup'));
        nilai();
    };

    // Penilaian ulang dikumpulkan per frame, dan ditunda selama masih ada permintaan Livewire yang berjalan, supaya
    // jendela yang tertutup karena aksinya berhasil tidak dibaca sebagai "dibatalkan".
    let sibuk = 0;
    let pergi = false;
    // Tur yang sedang berjalan tidak menyela halaman survei; berlanjut di halaman lain, atau bila dimulai di sini.
    let jedaDiSurvei = document.querySelector('[data-survei], [data-survei-selesai]') !== null;
    let terjadwal = null;

    /** Menilai di frame sesudah pemicu terakhir. */
    const jadwalkan = () => {
        if (terjadwal !== null) {
            window.cancelAnimationFrame(terjadwal);
        }

        terjadwal = window.requestAnimationFrame(() => {
            terjadwal = null;

            if (sibuk === 0) {
                pulihkan();
                nilai();
            }
        });
    };

    /** Jendela Filament baru tampil sesudah event-nya (Alpine $watch, lalu transisi): tunggu satu frame lagi. */
    const jadwalkanSetelahTampil = () => window.requestAnimationFrame(jadwalkan);

    /** Morph Livewire menyamakan kelas elemen dengan HTML server; kelas sorotan driver.js dipasang lagi. */
    const pulihkan = () => {
        if (tampil === null || tampil.el === null) {
            return;
        }

        if (!tampil.el.isConnected) {
            tampil = null;

            return;
        }

        if (tampil.jendela) {
            return;
        }

        if (!tampil.el.classList.contains('driver-active-element')) {
            tampil.el.classList.add('driver-active-element');
        }

        pemandu?.refresh();
    };

    const pasangPendengar = () => {
        const livewire = window.Livewire;

        livewire?.hook?.('morphed', jadwalkan);
        livewire?.hook?.('commit', ({ succeed }) => succeed(({ effects }) => {
            // Pengajuan berhasil mengalihkan halaman. Jangan menilai jendela yang tertutup sebagai pembatalan.
            if (effects?.redirect) {
                pergi = true;
            }
        }));
        livewire?.interceptMessage?.(({ onFinish }) => {
            sibuk++;
            onFinish(() => {
                sibuk = Math.max(0, sibuk - 1);
                jadwalkan();
            });
        });

        const namaPeristiwa = new Set(langkah.map((satu) => satu.maju?.peristiwa).filter(Boolean));
        namaPeristiwa.forEach((nama) => window.addEventListener(nama, () => {
            peristiwa.add(nama);
            jadwalkan();
        }));

        document.addEventListener('x-modal-opened', jadwalkanSetelahTampil);
        window.addEventListener('modal-closed', jadwalkanSetelahTampil);
        // Jendela Filament selesai beranimasi: dinilai ulang, posisi sorotan ikut disesuaikan.
        document.addEventListener('transitionend', (event) => {
            if (keadaan.aktif && event.target instanceof Element && event.target.closest('[data-tour^="jendela-"]')) {
                jadwalkan();
            }
        });
        window.addEventListener('pikat-tur-ulangi', () => {
            tutupSambutan(false);
            mulaiTur();
        });

        const alpine = window.Alpine;

        if (alpine?.store && alpine.store('sidebar') !== undefined) {
            alpine.effect(() => {
                // Dibaca supaya efek ini berjalan lagi saat menu samping dibuka atau ditutup.
                void alpine.store('sidebar').isOpen;
                jadwalkan();
            });
        }
    };

    // ---------------------------------------------------------------- sambutan dan animasi alur

    const sambutan = document.querySelector('[data-tur-sambutan]');
    const kotak = sambutan?.querySelector('[role="dialog"]');
    const alur = sambutan?.querySelector('[data-tur-alur]');
    const kendali = sambutan?.querySelector('[data-tur-kendali]');
    let media = null;
    let garis = null;
    let fokusSebelum = null;

    /** Satu timeline: kartu barang bergerak melewati keenam simpul (sekitar 7 detik). */
    const bangunAlur = (tegak) => {
        const simpul = Array.from(alur.querySelectorAll('[data-tur-simpul]'));
        const nomor = simpul.map((el) => el.querySelector('.pikat-alur-nomor'));
        const kartu = alur.querySelector('[data-tur-kartu]');
        const teksKartu = alur.querySelector('[data-tur-kartu-teks]');
        const teksAwal = teksKartu.textContent;

        const posisi = (el) => {
            const wadah = alur.getBoundingClientRect();
            const kotakSimpul = el.getBoundingClientRect();

            return tegak
                ? { x: 0, y: kotakSimpul.top - wadah.top + (kotakSimpul.height - kartu.offsetHeight) / 2 }
                : { x: kotakSimpul.left - wadah.left + (kotakSimpul.width - kartu.offsetWidth) / 2, y: 0 };
        };

        const tl = gsap.timeline({ defaults: { ease: 'power2.inOut' } });

        tl.call(() => {
            simpul.forEach((el) => el.classList.remove('is-lewat'));
            teksKartu.textContent = teksAwal;
        });
        tl.set(kartu, { x: () => posisi(simpul[0]).x, y: () => posisi(simpul[0]).y });
        tl.fromTo(kartu, { autoAlpha: 0, scale: 0.9 }, { autoAlpha: 1, scale: 1, duration: 0.4, ease: 'power2.out' });

        simpul.forEach((el, i) => {
            if (i > 0) {
                tl.to(kartu, { x: () => posisi(el).x, y: () => posisi(el).y, duration: 0.55 }, '+=0.15');
            }

            if (i === simpul.length - 1) {
                tl.call(() => {
                    teksKartu.textContent = 'Bila rusak';
                }, null, '<');
            }

            tl.call(() => el.classList.add('is-lewat'));
            tl.fromTo(nomor[i], { scale: 1 }, { scale: 1.2, duration: 0.18, yoyo: true, repeat: 1, ease: 'power1.out' });
        });

        tl.to({}, { duration: 0.6 });

        return tl;
    };

    const mulaiAlur = () => {
        if (!alur) {
            return;
        }

        media = gsap.matchMedia();
        media.add(
            // Callback hanya berjalan bila salah satu kondisi cocok, jadi lebar dan sempit sama-sama didaftarkan.
            {
                lebar: '(min-width: 640px)',
                sempit: '(max-width: 639.98px)',
                kurang: '(prefers-reduced-motion: reduce)',
            },
            (konteks) => {
                const { lebar, kurang } = konteks.conditions;

                alur.classList.toggle('is-diam', kurang);
                kendali.hidden = kurang;

                if (kurang) {
                    // Diagram diam: semua simpul tampil tanpa kartu bergerak.
                    alur.querySelectorAll('[data-tur-simpul]').forEach((el) => el.classList.add('is-lewat'));
                    garis = null;

                    return;
                }

                garis = bangunAlur(!lebar);

                return () => {
                    garis = null;
                };
            },
        );
    };

    const ukurUlangAlur = () => {
        if (garis !== null) {
            const kemajuan = garis.progress();
            garis.invalidate().progress(kemajuan);
        }
    };

    const fokusDi = (wadah) => Array.from(wadah.querySelectorAll('a[href], button:not([disabled])')).filter(terlihat);

    const kunciFokus = (event) => {
        if (sambutan.hidden) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            tutupSambutan(true);

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const daftar = fokusDi(kotak);
        const pertama = daftar[0];
        const terakhir = daftar[daftar.length - 1];

        if (event.shiftKey && (document.activeElement === pertama || document.activeElement === kotak)) {
            event.preventDefault();
            terakhir?.focus();
        } else if (!event.shiftKey && document.activeElement === terakhir) {
            event.preventDefault();
            pertama?.focus();
        }
    };

    const bukaSambutan = () => {
        fokusSebelum = document.activeElement;
        sambutan.hidden = false;
        document.documentElement.classList.add('pikat-tur-terkunci');
        document.addEventListener('keydown', kunciFokus, true);
        window.addEventListener('resize', ukurUlangAlur);
        // Laci Misi demo yang terbuka sendiri pertama kali ada di belakang sambutan; ditutup supaya tidak bertumpuk.
        window.dispatchEvent(new CustomEvent('pikat-misi-tutup'));
        kotak.focus();
        mulaiAlur();
    };

    /** lewati: true bila peserta memilih mencoba sendiri (atau Esc). */
    function tutupSambutan(lewati) {
        if (!sambutan || sambutan.hidden) {
            return;
        }

        media?.revert();
        media = null;
        garis = null;
        sambutan.hidden = true;
        document.documentElement.classList.remove('pikat-tur-terkunci');
        document.removeEventListener('keydown', kunciFokus, true);
        window.removeEventListener('resize', ukurUlangAlur);
        keadaan.sambutan = true;

        if (lewati) {
            keadaan.aktif = false;
        }

        simpan();

        if (lewati && fokusSebelum instanceof HTMLElement) {
            fokusSebelum.focus();
        }
    }

    sambutan?.addEventListener('click', (event) => {
        const aksi = event.target.closest('[data-tur-aksi]')?.dataset.turAksi;

        if (aksi === 'mulai') {
            tutupSambutan(false);
            mulaiTur();
        } else if (aksi === 'lewati') {
            tutupSambutan(true);
        } else if (aksi === 'ulang') {
            garis?.restart();
        } else if (aksi === 'lewati-animasi') {
            garis?.progress(1);
        }
    });

    // ---------------------------------------------------------------- mulai

    const mulai = () => {
        pasangPendengar();

        // Sambutan tetap muncul di halaman survei bila peran ini baru pertama kali masuk: saat survei aktif,
        // halaman awal petugas bisa saja halaman survei.
        if (keadaan.aktif) {
            nilai();
        } else if (keadaan.sambutan !== true && sambutan) {
            bukaSambutan();
        }
    };

    // Skrip modul berjalan sebelum Livewire dan Alpine mulai; laci Misi demo (Alpine) harus siap menerima centang.
    if (window.Alpine?.version && document.querySelector('[data-misi-demo]')?._x_dataStack) {
        mulai();
    } else {
        document.addEventListener('livewire:initialized', mulai, { once: true });
    }
})();
