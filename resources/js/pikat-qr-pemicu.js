// Pemicu pemindai QR panel Admin: delegasi tombol Scan QR, USB Keyboard Wedge, dan modal kamera lazy-loaded.
(() => {
    if (window.PikatQrScan) {
        return;
    }

    const DEBOUNCE_MS = 1500;
    const POLA_KODE_SAH = /^[A-Z0-9][A-Z0-9._/-]{1,63}$/;
    const POLA_USB_INVENTARIS = /^[A-Z0-9]+-[A-Z0-9._/-]*\d[A-Z0-9._/-]*$/;

    let targetAktif = null;
    let pemicuSebelum = null;
    let modulKamera = null;
    let waktuScanTerakhir = 0;
    let kodeScanTerakhir = '';
    let sedangMemproses = false;

    const meta = () => document.querySelector('meta[name="pikat-qr-scan"]');
    const modal = () => document.querySelector('[data-pikat-qr-modal]');
    const dialog = () => modal()?.querySelector('[role="dialog"]');
    const elemenPratinjau = () => modal()?.querySelector('[data-pikat-qr-pratinjau]');
    const elemenPesan = () => modal()?.querySelector('[data-pikat-qr-pesan]');
    const elemenJudul = () => modal()?.querySelector('[data-pikat-qr-judul]');
    const elemenCobaLagi = () => modal()?.querySelector('[data-pikat-qr-coba-lagi]');
    const elemenInputManual = () => modal()?.querySelector('[data-pikat-qr-manual]');
    const elemenStatusModal = () => modal()?.querySelector('[data-pikat-qr-modal-status]');

    const normalisasiKode = (mentah) => {
        if (typeof mentah !== 'string') {
            return null;
        }

        const bersih = mentah.trim().toUpperCase();
        if (bersih === '' || !POLA_KODE_SAH.test(bersih)) {
            return null;
        }

        return bersih;
    };

    const tampakNomorInventaris = (mentah) => {
        const bersih = normalisasiKode(mentah);
        return bersih !== null && POLA_USB_INVENTARIS.test(bersih);
    };

    const kameraDidukung = () => Boolean(window.isSecureContext && navigator.mediaDevices?.getUserMedia);

    const cariLivewire = (elemen) => {
        const akar = elemen?.closest('[wire\\:id]');
        if (!akar || !window.Livewire?.find) {
            return null;
        }

        return window.Livewire.find(akar.getAttribute('wire:id')) ?? null;
    };

    const catatScanServer = (kode) => {
        if (/^(PJM|PMT)-/i.test(kode)) {
            return;
        }

        const config = meta();
        const url = config?.dataset.endpoint;
        const csrf = config?.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        if (!url || !csrf) {
            return;
        }

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ inventory_number: kode }),
        })
            .then((res) => res.json().catch(() => null))
            .catch(() => {
                // Pencatatan label otomatis bersifat best-effort agar tidak mengganggu kerja loket.
            });
    };

    const setUmpan = (elemen, teks, nada = 'info') => {
        if (!elemen) {
            return;
        }

        elemen.dataset.nada = nada;
        elemen.textContent = teks;
        elemen.hidden = teks === '';
    };

    const sinkronCariLivewire = (input, properti, nilai) => {
        if (!input) {
            return;
        }

        input.value = nilai;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));

        const komponen = cariLivewire(input);
        if (komponen && typeof komponen.set === 'function') {
            komponen.set(properti, nilai);
        }
    };

    const terapkanMejaToolman = (kode) => {
        const input = document.getElementById('cari-meja');
        if (!input) {
            return { ok: false, pesan: 'Kolom pencarian Meja Toolman tidak ditemukan.' };
        }

        const slotUmpan = document.querySelector('[data-pikat-qr-status="meja-toolman"]');
        input.value = kode;

        setUmpan(slotUmpan, `Memeriksa ${kode}...`, 'info');
        catatScanServer(kode);

        const komponen = cariLivewire(input);
        if (komponen && typeof komponen.call === 'function') {
            Promise.resolve(komponen.call('bukaKartuScan', kode))
                .then((hasil) => {
                    if (hasil && typeof hasil.pesan === 'string') {
                        setUmpan(slotUmpan, hasil.pesan, hasil.nada || 'ok');
                    } else {
                        setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
                    }
                })
                .catch(() => {
                    sinkronCariLivewire(input, 'cari', kode);
                    setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
                });
        } else {
            sinkronCariLivewire(input, 'cari', kode);
            setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
        }

        return { ok: true, pesan: `Terbaca: ${kode}` };
    };

    const terapkanManageAssets = (kode) => {
        const input = document.querySelector('.fi-resource-aset .fi-ta-search-field input[type="search"]')
            || document.querySelector('.fi-ta-search-field input[type="search"]');

        if (!input) {
            return { ok: false, pesan: 'Kolom pencarian daftar aset tidak ditemukan.' };
        }

        const slotUmpan = document.querySelector('[data-pikat-qr-status="manage-assets"]');
        input.value = kode;

        setUmpan(slotUmpan, `Mencari ${kode}...`, 'info');
        catatScanServer(kode);

        const komponen = cariLivewire(input);
        if (komponen && typeof komponen.call === 'function') {
            Promise.resolve(komponen.call('bukaDetailDariScan', kode))
                .then((hasil) => {
                    if (hasil && typeof hasil.pesan === 'string') {
                        setUmpan(slotUmpan, hasil.pesan, hasil.nada || 'ok');
                    } else {
                        setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
                    }
                })
                .catch(() => {
                    sinkronCariLivewire(input, 'tableSearch', kode);
                    setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
                });
        } else {
            sinkronCariLivewire(input, 'tableSearch', kode);
            setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
        }

        return { ok: true, pesan: `Terbaca: ${kode}` };
    };

    const bukaKartuJikaTerlipat = (kartu) => {
        if (!kartu.classList.contains('fi-collapsed')) {
            return;
        }

        const tombolLipat = kartu.querySelector('.fi-section-header');
        if (tombolLipat) {
            tombolLipat.click();
        }
    };

    const terapkanTinjauUnit = (kode) => {
        const jendela = document.querySelector('.fi-modal-open:has([data-pikat-tinjau-bar])')
            || document.querySelector('[data-pikat-tinjau-bar]')?.closest('.fi-modal-window, .fi-modal');

        if (!jendela) {
            return { ok: false, pesan: 'Jendela Tinjau pengajuan tidak ditemukan.' };
        }

        const kotakUmpan = jendela.querySelector('[data-pikat-tinjau-umpan]');
        const daftarKartu = Array.from(jendela.querySelectorAll('.pikat-tinjau-kartu[data-pikat-tinjau-field]'));

        let kartuCocok = null;
        let opsiCocok = null;
        let checkboxCocok = null;

        for (const kartu of daftarKartu) {
            const daftarOpsi = Array.from(kartu.querySelectorAll('.fi-fo-checkbox-list-option'));
            for (const opsi of daftarOpsi) {
                const label = opsi.querySelector('.fi-fo-checkbox-list-option-label');
                const teks = label?.textContent?.trim().toUpperCase() ?? '';
                if (teks === kode) {
                    kartuCocok = kartu;
                    opsiCocok = opsi;
                    checkboxCocok = opsi.querySelector('input.fi-checkbox-input[type="checkbox"]');
                    break;
                }
            }
            if (checkboxCocok) {
                break;
            }
        }

        catatScanServer(kode);

        if (!checkboxCocok || !kartuCocok) {
            const pesan = `${kode} tidak tersedia untuk pengajuan ini`;
            setUmpan(kotakUmpan, pesan, 'err');
            return { ok: false, nada: 'err', pesan };
        }

        if (checkboxCocok.checked) {
            const pesan = `Unit ${kode} sudah dipilih`;
            setUmpan(kotakUmpan, pesan, 'info');
            return { ok: true, nada: 'info', pesan };
        }

        const kuota = Number.parseInt(kartuCocok.dataset.pikatTinjauKuota || '0', 10);
        const terpilihSekarang = kartuCocok.querySelectorAll('input.fi-checkbox-input[type="checkbox"]:checked').length;

        if (kuota > 0 && terpilihSekarang >= kuota) {
            const pesan = 'Kuota barang ini sudah lengkap';
            setUmpan(kotakUmpan, pesan, 'warn');
            return { ok: false, nada: 'warn', pesan };
        }

        bukaKartuJikaTerlipat(kartuCocok);

        const skipField = kartuCocok.dataset.pikatTinjauSkip;
        if (skipField) {
            const skipInput = kartuCocok.querySelector(`input[type="checkbox"][wire\\:model$=".${skipField}"]`);
            if (skipInput?.checked) {
                skipInput.click();
            }
        }

        checkboxCocok.click();

        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            opsiCocok?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        const pesan = `Unit ${kode} dipilih`;
        setUmpan(kotakUmpan, pesan, 'ok');
        return { ok: true, nada: 'ok', pesan };
    };

    const terapkanHasil = (mentah, target = targetAktif) => {
        const kode = normalisasiKode(mentah);
        if (!kode) {
            return { ok: false, nada: 'err', pesan: 'Kode QR tidak valid. Pastikan memindai stiker nomor inventaris PIKAT.' };
        }

        if (target === 'meja-toolman') {
            return terapkanMejaToolman(kode);
        }

        if (target === 'tinjau-unit') {
            return terapkanTinjauUnit(kode);
        }

        if (target === 'manage-assets') {
            return terapkanManageAssets(kode);
        }

        return { ok: false, nada: 'err', pesan: 'Sasaran pemindaian tidak dikenali.' };
    };

    const setStatusKamera = (teks, nada = 'info', tampilkanCobaLagi = false) => {
        const pesan = elemenPesan();
        if (pesan) {
            pesan.textContent = teks;
            pesan.dataset.nada = nada;
            pesan.hidden = teks === '';
        }

        const cobaLagi = elemenCobaLagi();
        if (cobaLagi) {
            cobaLagi.hidden = !tampilkanCobaLagi;
        }
    };

    const petaGalatKamera = (galat) => {
        const nama = String(galat?.name || galat || '');
        if (/NotAllowedError|PermissionDenied/i.test(nama)) {
            return 'Izin kamera ditolak oleh browser. Aktifkan izin kamera pada pengaturan situs, atau gunakan kolom input manual di bawah.';
        }
        if (/NotFoundError|DevicesNotFound/i.test(nama)) {
            return 'Kamera tidak ditemukan pada perangkat ini. Gunakan USB barcode scanner atau ketik nomor inventaris di bawah.';
        }
        if (/NotReadableError|TrackStartError/i.test(nama)) {
            return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi kamera lain lalu coba lagi, atau ketik nomor inventaris di bawah.';
        }

        return 'Kamera tidak dapat dibuka saat ini. Anda tetap bisa memakai USB barcode scanner atau ketik nomor inventaris di bawah.';
    };

    const hentikanKamera = async () => {
        if (modulKamera?.hentikanKameraQr) {
            await modulKamera.hentikanKameraQr();
        }
    };

    const mulaiKamera = async () => {
        const pratinjau = elemenPratinjau();
        if (!pratinjau) {
            return;
        }

        if (!kameraDidukung()) {
            pratinjau.dataset.keadaan = 'non-https';
            setStatusKamera(
                'Kamera membutuhkan koneksi HTTPS (atau localhost). Untuk jaringan LAN HTTP, gunakan USB 2D Barcode Scanner atau ketik nomor inventaris langsung di kolom bawah.',
                'warn',
                false,
            );
            elemenInputManual()?.focus();
            return;
        }

        pratinjau.dataset.keadaan = 'memuat';
        setStatusKamera('Menyiapkan kamera belakang...', 'info', false);

        try {
            if (!modulKamera) {
                modulKamera = await import('./pikat-qr-scan.js');
            }
        } catch {
            pratinjau.dataset.keadaan = 'galat';
            setStatusKamera('Modul pemindai gagal dimuat. Muat ulang halaman atau gunakan kolom input manual di bawah.', 'err', true);
            return;
        }

        // Modal bisa saja sudah ditutup selama modul lazy selesai diunduh.
        if (modal()?.dataset.terbuka !== 'true') {
            return;
        }

        await modulKamera.mulaiKameraQr(pratinjau.id, {
            onDecode: async (teks) => {
                const sekarang = Date.now();
                const kode = normalisasiKode(teks);

                if (sedangMemproses) {
                    return;
                }

                if (sekarang - waktuScanTerakhir < DEBOUNCE_MS && (!kode || kode === kodeScanTerakhir)) {
                    return;
                }

                waktuScanTerakhir = sekarang;
                kodeScanTerakhir = kode || '';

                if (!kode) {
                    setUmpan(elemenStatusModal(), 'Kode QR tidak valid. Pastikan memindai stiker label inventaris PIKAT.', 'warn');
                    return;
                }

                sedangMemproses = true;
                const target = targetAktif;

                try {
                    await tutupModal(false);
                    terapkanHasil(kode, target);
                } finally {
                    sedangMemproses = false;
                }
            },
            onError: (galat) => {
                pratinjau.dataset.keadaan = 'galat';
                setStatusKamera(petaGalatKamera(galat), 'err', true);
            },
        });

        if (modal()?.dataset.terbuka === 'true' && pratinjau.dataset.keadaan === 'memuat') {
            pratinjau.dataset.keadaan = 'aktif';
            setStatusKamera('Arahkan kamera ke stiker QR aset. Pemindaian berhenti otomatis setelah terbaca.', 'info', false);
        }
    };

    const judulTarget = (target) => {
        if (target === 'tinjau-unit') {
            return 'Scan QR unit untuk alokasi';
        }
        if (target === 'manage-assets') {
            return 'Scan QR cari aset';
        }
        return 'Scan QR cari antrean';
    };

    const fokusDiDalamModal = (event) => {
        const kotak = dialog();
        if (!kotak) {
            return;
        }

        const fokusabel = Array.from(
            kotak.querySelectorAll('button:not([disabled]):not([hidden]), input:not([disabled]):not([hidden]), [tabindex]:not([tabindex="-1"])'),
        ).filter((el) => el.offsetParent !== null);

        if (fokusabel.length === 0) {
            return;
        }

        const pertama = fokusabel[0];
        const terakhir = fokusabel[fokusabel.length - 1];

        if (event.shiftKey && (document.activeElement === pertama || !kotak.contains(document.activeElement))) {
            event.preventDefault();
            terakhir.focus();
        } else if (!event.shiftKey && (document.activeElement === terakhir || !kotak.contains(document.activeElement))) {
            event.preventDefault();
            pertama.focus();
        }
    };

    // Capture phase agar Escape hanya menutup modal QR tanpa menutup modal Tinjau pengajuan di bawahnya.
    const tanganiTombolModal = (event) => {
        if (modal()?.dataset.terbuka !== 'true') {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            tutupModal(true);
            return;
        }

        if (event.key === 'Tab') {
            fokusDiDalamModal(event);
        }
    };

    const bukaModal = async (target, pemicu = null) => {
        const wadah = modal();
        if (!wadah) {
            return;
        }

        targetAktif = target || 'meja-toolman';
        pemicuSebelum = pemicu instanceof HTMLElement ? pemicu : document.activeElement;

        const judul = elemenJudul();
        if (judul) {
            judul.textContent = judulTarget(targetAktif);
        }

        const manual = elemenInputManual();
        if (manual) {
            manual.value = '';
        }
        setUmpan(elemenStatusModal(), '', 'info');

        wadah.hidden = false;
        wadah.dataset.terbuka = 'true';
        document.addEventListener('keydown', tanganiTombolModal, true);

        const kotak = dialog();
        kotak?.focus();

        await mulaiKamera();
    };

    const tutupModal = async (kembalikanFokus = true) => {
        const wadah = modal();
        if (!wadah || wadah.dataset.terbuka !== 'true') {
            return;
        }

        wadah.dataset.terbuka = 'false';
        wadah.hidden = true;
        document.removeEventListener('keydown', tanganiTombolModal, true);

        await hentikanKamera();

        const pratinjau = elemenPratinjau();
        if (pratinjau) {
            pratinjau.dataset.keadaan = 'siap';
        }

        if (kembalikanFokus && pemicuSebelum instanceof HTMLElement && pemicuSebelum.isConnected) {
            pemicuSebelum.focus();
        }
        pemicuSebelum = null;
    };

    // Delegasi klik tombol Scan QR dan kontrol di dalam modal scanner.
    document.addEventListener('click', (event) => {
        const pemicu = event.target.closest('[data-pikat-qr-trigger]');
        if (pemicu) {
            event.preventDefault();
            bukaModal(pemicu.dataset.pikatQrTrigger, pemicu);
            return;
        }

        if (event.target.closest('[data-pikat-qr-tutup]')) {
            event.preventDefault();
            tutupModal(true);
            return;
        }

        if (event.target.closest('[data-pikat-qr-coba-lagi]')) {
            event.preventDefault();
            mulaiKamera();
            return;
        }

        const wadah = modal();
        if (wadah && wadah.dataset.terbuka === 'true' && event.target === wadah) {
            tutupModal(true);
        }
    });

    // Pengiriman input manual / USB scanner di dalam modal kamera.
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-pikat-qr-manual-form]');
        if (!form) {
            return;
        }

        event.preventDefault();
        const input = elemenInputManual();
        const kode = normalisasiKode(input?.value ?? '');

        if (!kode) {
            setUmpan(elemenStatusModal(), 'Masukkan nomor inventaris yang valid, misalnya PIKAT-ALA-073.', 'warn');
            input?.focus();
            return;
        }

        const target = targetAktif;
        await tutupModal(false);
        terapkanHasil(kode, target);
    });

    // Dukungan USB 2D Barcode Scanner (Keyboard Wedge: mengetik kode + Enter).
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') {
            return;
        }

        const el = event.target;
        if (!(el instanceof HTMLInputElement)) {
            return;
        }

        // 1. Kotak pencarian Meja Toolman (#cari-meja)
        if (el.id === 'cari-meja') {
            if (!tampakNomorInventaris(el.value)) {
                return;
            }
            event.preventDefault();
            terapkanHasil(el.value, 'meja-toolman');
            return;
        }

        // 2. Input USB cepat pada bilah scanner modal Tinjau pengajuan
        if (el.matches('[data-pikat-tinjau-usb]')) {
            event.preventDefault();
            event.stopPropagation();
            const kode = normalisasiKode(el.value);
            if (!kode) {
                const umpan = el.closest('[data-pikat-tinjau-bar]')?.querySelector('[data-pikat-tinjau-umpan]');
                setUmpan(umpan, 'Masukkan atau pindai nomor inventaris yang valid.', 'warn');
                return;
            }
            terapkanHasil(kode, 'tinjau-unit');
            el.value = '';
            return;
        }

        // 3. Kotak pencarian bawaan CheckboxList pada kartu barang modal Tinjau pengajuan
        if (el.matches('.pikat-tinjau-kartu .fi-fo-checkbox-list-search-input-wrp input[type="search"]')) {
            event.preventDefault();
            event.stopPropagation();
            const kode = normalisasiKode(el.value);
            if (!kode) {
                return;
            }

            const jendela = el.closest('.fi-modal-window, .fi-modal');
            const cocokPersis = jendela
                ? Array.from(jendela.querySelectorAll('.pikat-tinjau-kartu .fi-fo-checkbox-list-option-label'))
                    .some((label) => label.textContent?.trim().toUpperCase() === kode)
                : false;

            if (!cocokPersis && !tampakNomorInventaris(el.value)) {
                return;
            }

            terapkanHasil(kode, 'tinjau-unit');
            el.value = '';
            el.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }

        // 4. Kotak pencarian daftar aset ManageAssets
        if (el.matches('.fi-resource-aset .fi-ta-search-field input[type="search"]')) {
            if (!tampakNomorInventaris(el.value)) {
                return;
            }
            event.preventDefault();
            terapkanHasil(el.value, 'manage-assets');
        }
    }, true);

    window.addEventListener('pikat-qr-buka', (event) => {
        bukaModal(event.detail?.target || 'meja-toolman');
    });

    // Pastikan kamera selalu dimatikan saat berpindah halaman SPA.
    document.addEventListener('livewire:navigated', () => {
        tutupModal(false);
    });

    // Sembunyikan umpan balik "Terbaca: ..." ketika kolom pencarian dikosongkan lagi.
    document.addEventListener('input', (event) => {
        const el = event.target;
        if (!(el instanceof HTMLInputElement) || el.value.trim() !== '') {
            return;
        }
        if (el.id === 'cari-meja') {
            setUmpan(document.querySelector('[data-pikat-qr-status="meja-toolman"]'), '', 'info');
        } else if (el.matches('.fi-resource-aset .fi-ta-search-field input[type="search"]')) {
            setUmpan(document.querySelector('[data-pikat-qr-status="manage-assets"]'), '', 'info');
        }
    });

    window.PikatQrScan = {
        buka: bukaModal,
        tutup: tutupModal,
        normalisasiKode,
        terapkanHasil,
        kameraDidukung,
    };
})();
