// Tur satu cerita demo PIKAT (P36): sambutan dengan animasi alur (GSAP), enam bab lewat tiga peran (driver.js), dan penutup.
//
// Hanya dimuat dari resources/views/filament/partials/tur-demo.blade.php, yang hanya dirender untuk akun ruang demo
// (App\Filament\Support\TurDemo). Bab dan langkah datang dari config/pikat-demo.php lewat <script id="pikat-tur-data">.
// Elemen sasaran ditandai data-tour="...". Di antrean, penanda itu hanya ada pada pengajuan milik tur ruang ini.
//
// Status tur (langkah, keluar, selesai) disimpan per ruang di database (App\Services\TurRuang), jadi berlanjut setelah
// pindah akun atau menutup tab. Langkah yang menunggu transaksi maju dari "fakta" yang dibaca server, bukan dari dugaan
// di browser. Tidak ada timer: penilaian ulang dipicu pesan Livewire yang selesai, modal dibuka atau ditutup, dan menu samping.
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
    const daftarBab = data.bab;
    const PENUTUP = daftarBab.length - 1;
    const kurangiGerak = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------------------------------------------------------------- status di server

    /** { status: baru|jalan|keluar|selesai, langkah: id, fakta: [...] } */
    let keadaan = data.keadaan;
    let langkahTersimpan = keadaan.langkah;
    let antrean = Promise.resolve();

    /** Dikirim berurutan, dan tetap sampai walau halaman berganti. Null bila gagal: tur jalan terus di halaman ini. */
    const kirim = (aksi, isi = {}) => {
        antrean = antrean.then(() => fetch(data.simpan, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': data.csrf },
            body: JSON.stringify({ aksi, ...isi }),
        })).then((jawaban) => (jawaban.ok ? jawaban.json() : null)).catch(() => null);

        return antrean;
    };

    const punya = (fakta) => keadaan.fakta.includes(fakta);

    /** Panel Misi demo mengikuti bab yang berjalan. */
    const siarkan = () => {
        const nomor = langkah[indeks()]?.bab ?? 0;
        const bab = daftarBab[nomor];

        window.dispatchEvent(new CustomEvent('pikat-tur-keadaan', {
            detail: { status: keadaan.status, nomor: nomor + 1, jumlah: PENUTUP, judul: bab.judul, misi: bab.peran === data.peran ? bab.misi : [] },
        }));
    };

    /** Perintah yang mengubah status: jawaban server menjadi keadaan baru. False bila gagal. */
    const perintah = async (aksi) => {
        const jawaban = await kirim(aksi);

        if (jawaban === null) {
            umumkan('Tur belum bisa diproses. Periksa koneksi, lalu coba lagi.');

            return false;
        }

        keadaan = jawaban;
        langkahTersimpan = keadaan.langkah;
        nilaiAwal = null;
        siarkan();

        return true;
    };

    // ---------------------------------------------------------------- bantuan DOM

    const escape = (teks) => String(teks).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const chip = (teks) => '<span class="pikat-misi-chip">' + escape(teks) + '</span>';
    const teksPolos = (html) => {
        const wadah = document.createElement('div');
        wadah.innerHTML = html;

        return wadah.textContent.replace(/\s+/g, ' ').trim();
    };

    /**
     * Tombol lonceng milik Filament tidak bisa diberi data-tour: getTrigger() dinyatakan tidak boleh ditimpa. Satu-satunya
     * sasaran yang dikenali dari kelas; TurDemoTest gagal bila kelasnya berubah saat Filament dinaikkan.
     */
    const PEMILIH_KHUSUS = { lonceng: '.fi-topbar-database-notifications-btn' };

    const semua = (nama) => Array.from(document.querySelectorAll(PEMILIH_KHUSUS[nama] ?? '[data-tour="' + CSS.escape(nama) + '"]'));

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

    let nilaiAwal = null;

    const terpenuhi = (syarat) => {
        if (!syarat || typeof syarat !== 'object') {
            return false;
        }

        if (syarat.fakta) {
            return punya(syarat.fakta);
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

        return false;
    };

    const indeks = () => langkah.findIndex((satu) => satu.id === keadaan.langkah);

    const keLangkah = (id) => {
        keadaan.langkah = id;
        nilaiAwal = null;
    };

    const keBab = (nomor) => keLangkah(langkah.find((satu) => satu.bab === nomor).id);

    /** Langkah selesai: centang misinya, lalu pindah ke langkah berikutnya. Setelah langkah terakhir selalu ada penutup. */
    const selesaikan = (satu) => {
        if (Number.isInteger(satu.misi) && daftarBab[satu.bab].peran === data.peran) {
            window.dispatchEvent(new CustomEvent('pikat-misi-centang', { detail: { indeks: satu.misi } }));
        }

        keLangkah(langkah[langkah.indexOf(satu) + 1].id);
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
        .some((el) => !el.closest('.pikat-tur-sambutan') && !(sasaran && el.contains(sasaran)) && Array.from(el.children).some(terlihat));

    const sembunyikan = () => {
        tampil = null;
        lepasJendela();

        if (pemandu?.isActive()) {
            pemandu.destroy();
        }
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
        // Esc keluar dari tur.
        onDestroyStarted: () => keluar(),
    });

    /**
     * Menyorot satu elemen (atau popover di tengah bila el null).
     * mode: 'lanjut' (tombol Lanjut), 'tunggu' (menunggu aksi), 'kosong' (sasaran tidak ada).
     */
    const sorot = ({ kunci, el, judul, teks, mode, satu }) => {
        // Pengunjung membuka jendela lain: popover disembunyikan supaya tidak menutupi tombol jendela itu, dan muncul
        // lagi setelah jendelanya ditutup.
        if (jendelaTerbuka(el)) {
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

        const lanjut = satu.maju === 'lanjut' && mode !== 'tunggu';
        const langkahBab = langkah.filter((lain) => lain.bab === satu.bab);
        let isi = '<p>' + teks + '</p>';

        if (mode === 'tunggu') {
            isi += '<p class="pikat-tur-petunjuk">Tur lanjut sendiri setelah kamu melakukannya.</p>';
        }

        isi += '<p class="pikat-tur-progres">Bab ' + (satu.bab + 1) + ' dari ' + PENUTUP + ', langkah ' + (langkahBab.indexOf(satu) + 1) + ' dari ' + langkahBab.length + '</p>';

        pemandu.highlight({
            element: el ?? undefined,
            focus: 'popover',
            // Sasaran belum ada: halaman tetap bisa dipakai, misalnya mengosongkan pencarian.
            allowPageInteraction: mode === 'kosong',
            popover: {
                title: escape(judul),
                description: isi,
                // Sasaran belum ada: popover ke sudut bawah supaya isi halaman tetap bisa dipakai.
                popoverClass: mode === 'kosong' ? 'pikat-tur-popover pikat-tur-sudut' : 'pikat-tur-popover',
                showButtons: lanjut ? ['next'] : [],
                nextBtnText: 'Lanjut',
                onNextClick: () => {
                    if (lanjut) {
                        selesaikan(satu);
                        nilai();
                    }
                },
                onPopoverRender: (popover) => {
                    const wadah = document.createElement('div');
                    wadah.className = 'pikat-tur-kendali-tur';
                    wadah.append(tombol('Lewati bab ini', 'pikat-tur-tautan', lewati), tombol('Keluar dari tur', 'pikat-tur-tautan', keluar));
                    popover.footer.after(wadah);
                },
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

    // ---------------------------------------------------------------- jalannya tur

    /** Satu putaran penilaian: maju bila aksinya sudah terjadi, mundur bila syaratnya hilang, lalu sorot. */
    const putar = () => {
        // Batas putaran menjaga dari rantai "kembali" yang berputar.
        for (let putaran = 0; putaran <= langkah.length * 2; putaran++) {
            const i = indeks();

            if (i < 0) {
                keBab(0);
                continue;
            }

            const satu = langkah[i];
            const bab = daftarBab[satu.bab];

            if (satu.bab === PENUTUP) {
                sembunyikan();
                bukaPenutup();

                return;
            }

            // Fakta transaksi berlaku dari peran mana pun.
            if ((satu.lewat ?? []).some(punya) || (satu.maju?.fakta && terpenuhi(satu.maju))) {
                selesaikan(satu);
                continue;
            }

            const buntu = (bab.buntu ?? []).find((sebab) => punya(sebab.fakta));

            if (buntu) {
                bukaAntarbab(satu.bab, bab.judul, buntu.teks, 'Ulangi tur dari awal', () => jalankan('mulai'));

                return;
            }

            if (bab.butuh && !punya(bab.butuh.fakta)) {
                const asal = daftarBab.findIndex((lain) => lain.id === bab.butuh.kembali);

                bukaAntarbab(satu.bab, bab.judul, bab.butuh.teks, 'Kembali ke bab ' + (asal + 1), () => {
                    keBab(asal);
                    nilai();
                });

                return;
            }

            if (bab.peran !== data.peran) {
                const pertama = langkah.find((lain) => lain.bab === satu.bab) === satu;
                const peran = data.label[bab.peran];

                bukaAntarbab(
                    satu.bab,
                    pertama ? bab.kartu.judul : 'Tur berlanjut sebagai ' + peran,
                    pertama ? bab.kartu.teks : 'Kamu sedang melihat sebagai ' + escape(data.label[data.peran]) + '. Bab ini dikerjakan ' + escape(peran) + '.',
                    'Pindah ke ' + peran,
                    () => pindah(bab.peran),
                );

                return;
            }

            if (satu.maju?.isi && nilaiAwal === null) {
                nilaiAwal = nilaiIsian(satu.maju.isi);
            }

            if (terpenuhi(satu.maju)) {
                selesaikan(satu);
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
                    teks: satu.kosong ?? 'Bagian ini belum ada di layar.',
                    mode: 'kosong',
                    satu,
                });

                return;
            }

            if (satu.jendela) {
                tampilkanJendela(satu, el);

                return;
            }

            sorot({ kunci: satu.id, el, judul: satu.judul, teks: satu.teks, mode: satu.maju === 'lanjut' ? 'lanjut' : 'tunggu', satu });

            return;
        }
    };

    const nilai = () => {
        if (keadaan.status !== 'jalan' || pergi || jedaDiSurvei || dialog !== null) {
            return;
        }

        putar();

        // Satu kiriman per putaran: hanya langkah tempat tur berhenti yang disimpan.
        if (keadaan.langkah !== langkahTersimpan) {
            langkahTersimpan = keadaan.langkah;
            kirim('langkah', { langkah: keadaan.langkah });
            siarkan();
        }
    };

    /** Peserta di halaman lain: tunjuk menu halaman tujuan. Langkahnya sendiri tidak berubah. */
    const tunjukMenu = (satu, tujuan) => {
        const nav = tujuan.nav ? cari(tujuan.nav) : null;
        const teks = 'Tur berlanjut di ' + chip(tujuan.label) + '. Buka ' + chip(tujuan.label) + ' dari menu.';

        if (nav !== null) {
            sorot({ kunci: satu.id + ':menu', el: nav, judul: tujuan.label, teks, mode: 'tunggu', satu });

            return;
        }

        if (tunjukPembukaMenu(satu, tujuan.label)) {
            return;
        }

        sorot({ kunci: satu.id + ':menu', el: null, judul: tujuan.label, teks, mode: 'tunggu', satu });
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
            satu,
        });

        return true;
    };

    /** Mulai, lanjutkan, atau lewati: server menentukan langkahnya, lalu dinilai dari sana. */
    const jalankan = async (aksi) => {
        // Jendela Filament yang masih terbuka mengunci fokus; halaman dimuat ulang supaya bab berikutnya mulai bersih.
        const muatUlang = jendelaTerbuka(null);

        if (!(await perintah(aksi))) {
            return;
        }

        tutupDialog();
        sembunyikan();

        if (muatUlang) {
            pergi = true;
            window.location.reload();

            return;
        }

        jedaDiSurvei = false;
        // Laci Misi demo ditutup supaya tidak menutupi bagian yang disorot (terutama di HP).
        window.dispatchEvent(new CustomEvent('pikat-misi-tutup'));
        nilai();
    };

    const lewati = () => jalankan('lewati');

    const keluar = () => {
        keadaan.status = 'keluar';
        tutupDialog();
        sembunyikan();
        kirim('keluar');
        siarkan();
        umumkan('Kamu keluar dari tur. Tur bisa dilanjutkan dari panel Misi demo.');
    };

    const pindah = async (peran) => {
        // Langkah bab baru harus sudah tersimpan sebelum akunnya berganti.
        await antrean;
        pergi = true;
        const formulir = document.getElementById('pikat-tur-pindah');
        formulir.action = data.pindah[peran];
        formulir.submit();
    };

    // Penilaian ulang dikumpulkan per frame, dan ditunda selama masih ada permintaan yang berjalan, supaya jendela yang
    // tertutup karena aksinya berhasil tidak dibaca sebagai "dibatalkan".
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

    /** Pesan Livewire selesai. Bila langkah ini menunggu transaksi, faktanya dibaca dulu dari server. */
    const setelahPesan = () => {
        if (sibuk > 0) {
            return;
        }

        if (keadaan.status !== 'jalan' || pergi || !langkah[indeks()]?.maju?.fakta) {
            jadwalkan();

            return;
        }

        sibuk++;
        kirim('baca').then((jawaban) => {
            if (jawaban !== null) {
                keadaan.fakta = jawaban.fakta;
            }

            sibuk = Math.max(0, sibuk - 1);
            jadwalkan();
        });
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
                setelahPesan();
            });
        });

        document.addEventListener('x-modal-opened', jadwalkanSetelahTampil);
        window.addEventListener('modal-closed', jadwalkanSetelahTampil);
        // Jendela Filament selesai beranimasi: dinilai ulang, posisi sorotan ikut disesuaikan.
        document.addEventListener('transitionend', (event) => {
            if (keadaan.status === 'jalan' && event.target instanceof Element && event.target.closest('[data-tour^="jendela-"]')) {
                jadwalkan();
            }
        });
        // Tombol di petunjuk jendela dan kartu antarbab.
        document.addEventListener('click', (event) => {
            const tindakan = event.target instanceof Element ? event.target.closest('[data-tur-tindakan]')?.dataset.turTindakan : null;

            if (tindakan === 'lewati') {
                lewati();
            } else if (tindakan === 'keluar') {
                keluar();
            }
        });
        // Panel Misi demo: mulai, ulangi, atau lanjutkan.
        window.addEventListener('pikat-tur-perintah', (event) => jalankan(event.detail.aksi));

        const alpine = window.Alpine;

        if (alpine?.store && alpine.store('sidebar') !== undefined) {
            alpine.effect(() => {
                // Dibaca supaya efek ini berjalan lagi saat menu samping dibuka atau ditutup.
                void alpine.store('sidebar').isOpen;
                jadwalkan();
            });
        }
    };

    // ---------------------------------------------------------------- jendela tur: sambutan, antarbab, penutup

    const sambutan = document.querySelector('[data-tur-sambutan]');
    const antarbab = document.querySelector('[data-tur-antarbab]');
    const penutup = document.querySelector('[data-tur-penutup]');
    const alur = sambutan.querySelector('[data-tur-alur]');
    const kendali = sambutan.querySelector('[data-tur-kendali]');
    /** Yang sedang terbuka: { el, esc }. Hanya satu. */
    let dialog = null;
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
        if (dialog === null) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            dialog.esc();

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const kotak = dialog.el.querySelector('[role="dialog"]');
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

    const bukaDialog = (el, esc) => {
        sembunyikan();
        fokusSebelum = document.activeElement;
        dialog = { el, esc };
        el.hidden = false;
        document.documentElement.classList.add('pikat-tur-terkunci');
        document.addEventListener('keydown', kunciFokus, true);
        // Laci Misi demo yang terbuka ada di belakang jendela ini; ditutup supaya tidak bertumpuk.
        window.dispatchEvent(new CustomEvent('pikat-misi-tutup'));
        el.querySelector('[role="dialog"]').focus();
    };

    function tutupDialog() {
        if (dialog === null) {
            return;
        }

        media?.revert();
        media = null;
        garis = null;
        dialog.el.hidden = true;
        dialog = null;
        document.documentElement.classList.remove('pikat-tur-terkunci');
        document.removeEventListener('keydown', kunciFokus, true);
        window.removeEventListener('resize', ukurUlangAlur);

        if (fokusSebelum instanceof HTMLElement && fokusSebelum.isConnected) {
            fokusSebelum.focus();
        }
    }

    const bukaSambutan = () => {
        bukaDialog(sambutan, keluar);
        window.addEventListener('resize', ukurUlangAlur);
        mulaiAlur();
    };

    /** Kartu besar di antara dua bab. Tombol utamanya berganti sesuai keperluan. */
    function bukaAntarbab(nomor, judul, teks, label, aksi) {
        antarbab.querySelector('[data-tur-antarbab-nomor]').textContent = 'Bab ' + (nomor + 1) + ' dari ' + PENUTUP;
        antarbab.querySelector('h2').textContent = judul;
        antarbab.querySelector('#pikat-tur-antarbab-isi').innerHTML = teks;
        const utama = antarbab.querySelector('[data-tur-antarbab-utama]');
        utama.textContent = label;
        utama.onclick = () => {
            tutupDialog();
            aksi();
        };
        bukaDialog(antarbab, keluar);
    }

    /** Ringkasan perjalanan: simpul yang benar-benar terjadi menyala satu per satu. */
    function bukaPenutup() {
        const simpul = Array.from(penutup.querySelectorAll('[data-tur-simpul]'));
        const selesai = simpul.filter((el) => punya(el.dataset.turFakta));

        penutup.querySelector('#pikat-tur-penutup-isi').textContent = selesai.length === simpul.length
            ? 'Kamu sudah menjalankan satu pinjaman dari pengajuan sampai tindak lanjut, sebagai Siswa, Toolman, dan Kaprog.'
            : selesai.length + ' dari ' + simpul.length + ' bagian alur kamu jalankan. Bagian lain bisa dicoba sendiri atau lewat Ulangi tur di panel Misi demo.';
        bukaDialog(penutup, tutupPenutup);

        const nyalakan = (el) => {
            el.classList.add('is-lewat');
            el.querySelector('[data-tur-selesai]').hidden = false;
        };

        if (kurangiGerak()) {
            selesai.forEach(nyalakan);

            return;
        }

        const tl = gsap.timeline({ delay: 0.3 });
        selesai.forEach((el) => {
            tl.call(nyalakan, [el]);
            tl.fromTo(el.querySelector('.pikat-alur-nomor'), { scale: 0.8 }, { scale: 1, duration: 0.3, ease: 'power2.out' });
        });
    }

    const tutupPenutup = () => {
        keadaan.status = 'selesai';
        tutupDialog();
        siarkan();

        return kirim('tutup');
    };

    sambutan.addEventListener('click', (event) => {
        const aksi = event.target.closest('[data-tur-aksi]')?.dataset.turAksi;

        if (aksi === 'mulai') {
            jalankan('mulai');
        } else if (aksi === 'lewati') {
            keluar();
        } else if (aksi === 'ulang') {
            garis?.restart();
        } else if (aksi === 'lewati-animasi') {
            garis?.progress(1);
        }
    });

    penutup.addEventListener('click', (event) => {
        const el = event.target.closest('[data-tur-aksi]');

        if (el === null) {
            return;
        }

        if (el.dataset.turAksi === 'survei') {
            event.preventDefault();
            const tujuan = new URL(el.href);

            try {
                const misi = JSON.parse(window.localStorage.getItem('pikat-demo-misi:' + data.peran + ':' + data.akun) || 'null');
                tujuan.searchParams.set('misi_selesai', String(misi?.selesai?.length ?? 0));
            } catch (galat) {
                // Penyimpanan diblokir: jumlah misi tetap 0.
            }

            tutupPenutup().then(() => window.location.assign(tujuan.toString()));
        } else {
            tutupPenutup();
        }
    });

    // ---------------------------------------------------------------- mulai

    const mulai = () => {
        pasangPendengar();
        siarkan();

        // Sambutan tetap muncul di halaman survei bila ruangnya baru: saat survei aktif, halaman awal petugas bisa saja
        // halaman survei.
        if (keadaan.status === 'jalan') {
            nilai();
        } else if (keadaan.status === 'baru') {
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
