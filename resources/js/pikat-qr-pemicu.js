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

    const terapkanMejaToolman = (kode, { dariHp = false } = {}) => {
        const input = document.getElementById('cari-meja');
        if (!input) {
            return { ok: false, pesan: 'Kolom pencarian Meja Toolman tidak ditemukan.' };
        }

        const slotUmpan = document.querySelector('[data-pikat-qr-status="meja-toolman"]');
        input.value = kode;

        setUmpan(slotUmpan, dariHp ? `Dari HP: memeriksa ${kode}...` : `Memeriksa ${kode}...`, 'info');
        if (!dariHp) {
            catatScanServer(kode);
        }

        const komponen = cariLivewire(input);
        if (komponen && typeof komponen.call === 'function') {
            Promise.resolve(komponen.call('bukaKartuScan', kode))
                .then((hasil) => {
                    if (dariHp) {
                        const pesanHp = hasil?.ditemukan === false && typeof hasil.pesan === 'string'
                            ? `Dari HP: ${hasil.pesan}`
                            : `Dari HP: ${kode}`;
                        setUmpan(slotUmpan, pesanHp, hasil?.nada || 'ok');
                    } else if (hasil && typeof hasil.pesan === 'string') {
                        setUmpan(slotUmpan, hasil.pesan, hasil.nada || 'ok');
                    } else {
                        setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
                    }
                })
                .catch(() => {
                    sinkronCariLivewire(input, 'cari', kode);
                    setUmpan(slotUmpan, dariHp ? `Dari HP: ${kode}` : `Terbaca: ${kode}`, 'ok');
                });
        } else {
            sinkronCariLivewire(input, 'cari', kode);
            setUmpan(slotUmpan, dariHp ? `Dari HP: ${kode}` : `Terbaca: ${kode}`, 'ok');
        }

        return { ok: true, pesan: dariHp ? `Dari HP: ${kode}` : `Terbaca: ${kode}` };
    };

    const terapkanManageAssets = (kode, { dariHp = false } = {}) => {
        const input = document.querySelector('.fi-resource-aset .fi-ta-search-field input[type="search"]')
            || document.querySelector('.fi-ta-search-field input[type="search"]');

        if (!input) {
            return { ok: false, pesan: 'Kolom pencarian daftar aset tidak ditemukan.' };
        }

        const slotUmpan = document.querySelector('[data-pikat-qr-status="manage-assets"]');
        input.value = kode;

        setUmpan(slotUmpan, dariHp ? `Dari HP: mencari ${kode}...` : `Mencari ${kode}...`, 'info');
        if (!dariHp) {
            catatScanServer(kode);
        }

        const komponen = cariLivewire(input);
        if (komponen && typeof komponen.call === 'function') {
            Promise.resolve(komponen.call('bukaDetailDariScan', kode))
                .then((hasil) => {
                    if (dariHp) {
                        const pesanHp = hasil?.ditemukan === false && typeof hasil.pesan === 'string'
                            ? `Dari HP: ${hasil.pesan}`
                            : `Dari HP: ${kode}`;
                        setUmpan(slotUmpan, pesanHp, hasil?.nada || 'ok');
                    } else if (hasil && typeof hasil.pesan === 'string') {
                        setUmpan(slotUmpan, hasil.pesan, hasil.nada || 'ok');
                    } else {
                        setUmpan(slotUmpan, `Terbaca: ${kode}`, 'ok');
                    }
                })
                .catch(() => {
                    sinkronCariLivewire(input, 'tableSearch', kode);
                    setUmpan(slotUmpan, dariHp ? `Dari HP: ${kode}` : `Terbaca: ${kode}`, 'ok');
                });
        } else {
            sinkronCariLivewire(input, 'tableSearch', kode);
            setUmpan(slotUmpan, dariHp ? `Dari HP: ${kode}` : `Terbaca: ${kode}`, 'ok');
        }

        return { ok: true, pesan: dariHp ? `Dari HP: ${kode}` : `Terbaca: ${kode}` };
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

    const terapkanTinjauUnit = (kode, { dariHp = false } = {}) => {
        const jendela = document.querySelector('.fi-modal-open:has([data-pikat-tinjau-bar])')
            || document.querySelector('[data-pikat-tinjau-bar]')?.closest('.fi-modal-window, .fi-modal');

        if (!jendela) {
            return { ok: false, pesan: 'Jendela Tinjau pengajuan tidak ditemukan.' };
        }

        const kotakUmpan = jendela.querySelector('[data-pikat-tinjau-umpan]');
        const daftarKartu = Array.from(jendela.querySelectorAll('.pikat-tinjau-kartu[data-pikat-tinjau-field]'));
        const bungkus = (pesan) => (dariHp ? `Dari HP: ${pesan}` : pesan);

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

        if (!dariHp) {
            catatScanServer(kode);
        }

        if (!checkboxCocok || !kartuCocok) {
            const pesan = bungkus(`${kode} tidak tersedia untuk pengajuan ini`);
            setUmpan(kotakUmpan, pesan, 'err');
            return { ok: false, nada: 'err', pesan };
        }

        if (checkboxCocok.checked) {
            const pesan = bungkus(`Unit ${kode} sudah dipilih`);
            setUmpan(kotakUmpan, pesan, 'info');
            return { ok: true, nada: 'info', pesan };
        }

        const kuota = Number.parseInt(kartuCocok.dataset.pikatTinjauKuota || '0', 10);
        const terpilihSekarang = kartuCocok.querySelectorAll('input.fi-checkbox-input[type="checkbox"]:checked').length;

        if (kuota > 0 && terpilihSekarang >= kuota) {
            const pesan = bungkus('Kuota barang ini sudah lengkap');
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

        const pesan = bungkus(`Unit ${kode} dipilih`);
        setUmpan(kotakUmpan, pesan, 'ok');
        return { ok: true, nada: 'ok', pesan };
    };

    const terapkanHasil = (mentah, target = targetAktif, opsi = {}) => {
        const kode = normalisasiKode(mentah);
        if (!kode) {
            return { ok: false, nada: 'err', pesan: 'Kode QR tidak valid. Pastikan memindai stiker nomor inventaris PIKAT.' };
        }

        if (target === 'tinjau-unit') {
            return terapkanTinjauUnit(kode, opsi);
        }

        if (target === 'meja-toolman') {
            return terapkanMejaToolman(kode, opsi);
        }

        if (target === 'manage-assets') {
            return terapkanManageAssets(kode, opsi);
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

    // Mode HP Remote Scanner (Laravel Reverb): pairing QR, status koneksi, dan perutean scan dari HP.
    const metaHp = () => document.querySelector('meta[name="pikat-scanner-hp"]');
    const modalHp = () => document.querySelector('[data-pikat-hp-modal]');
    const dialogHp = () => modalHp()?.querySelector('[role="dialog"]');
    const statusHp = () => modalHp()?.querySelector('[data-pikat-hp-status]');
    const qrSeksiHp = () => modalHp()?.querySelector('[data-pikat-hp-qr-seksi]');
    const qrBingkaiHp = () => modalHp()?.querySelector('[data-pikat-hp-qr-bingkai]');
    const terhubungInfoHp = () => modalHp()?.querySelector('[data-pikat-hp-terhubung-info]');
    const berlakuHp = () => modalHp()?.querySelector('[data-pikat-hp-berlaku]');
    const tombolBuatBaruHp = () => modalHp()?.querySelector('[data-pikat-hp-buat-baru]');
    const tombolPutuskanHp = () => modalHp()?.querySelector('[data-pikat-hp-putuskan]');
    const toastHp = () => document.querySelector('[data-pikat-hp-toast]');

    const JEDA_POLL_CADANGAN_MS = 1200;
    const TUNGGU_ECHO_MS = 1500;

    let pemicuHpSebelum = null;
    let channelHpAktif = '';
    let channelHpTerpasang = '';
    let hpTerhubung = false;
    let hpExpiresLabel = '';
    let hpSedangMemuat = false;
    let hpQrSvgTersimpan = '';
    let seqTerakhirDiproses = 0;
    let echoHpTersambung = false;
    let timerTungguEchoHp = null;
    let timerPollHp = null;
    let pollHpSedangJalan = false;
    let timerToastHp = null;
    let pendengarKoneksiEchoTerpasang = false;

    const tampilkanToastHp = (teks) => {
        const el = toastHp();
        if (!el) {
            return;
        }
        el.textContent = teks;
        el.hidden = false;
        clearTimeout(timerToastHp);
        timerToastHp = setTimeout(() => {
            el.hidden = true;
        }, 6000);
    };

    const setStatusModalHp = (teks, nada = 'info') => {
        const el = statusHp();
        if (!el) {
            return;
        }
        el.textContent = teks;
        el.dataset.nada = nada;
    };

    const sinkronIndikatorHp = () => {
        const aktif = Boolean(channelHpAktif && hpTerhubung);
        document.querySelectorAll('[data-pikat-hp-indikator]').forEach((el) => {
            el.hidden = !aktif;
        });

        const tombolPutus = tombolPutuskanHp();
        if (tombolPutus) {
            tombolPutus.hidden = !channelHpAktif;
        }

        const berlaku = berlakuHp();
        if (berlaku) {
            if (channelHpAktif && hpExpiresLabel) {
                berlaku.textContent = `Sesi berlaku sampai ${hpExpiresLabel}`;
                berlaku.hidden = false;
            } else {
                berlaku.textContent = '';
                berlaku.hidden = true;
            }
        }
    };

    const renderSvgQrHp = (svgTeks) => {
        const bingkai = qrBingkaiHp();
        if (!bingkai) {
            return;
        }

        const dok = new DOMParser().parseFromString(svgTeks, 'image/svg+xml');
        const svg = dok.documentElement;

        if (!svg || svg.tagName.toLowerCase() !== 'svg') {
            const fallback = document.createElement('span');
            fallback.className = 'pikat-hp-qr-muat';
            fallback.textContent = 'QR pairing gagal dirender.';
            bingkai.replaceChildren(fallback);
            return;
        }

        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', 'QR Pairing HP Remote Scanner');
        bingkai.replaceChildren(document.importNode(svg, true));
    };

    const tampilkanMuatQrHp = (teks = 'Menyiapkan QR pairing...') => {
        const bingkai = qrBingkaiHp();
        if (!bingkai) {
            return;
        }
        const span = document.createElement('span');
        span.className = 'pikat-hp-qr-muat';
        span.textContent = teks;
        bingkai.replaceChildren(span);
    };

    const perbaruiTampilanModalHp = () => {
        const seksiQr = qrSeksiHp();
        const infoTerhubung = terhubungInfoHp();

        if (hpTerhubung && channelHpAktif) {
            setStatusModalHp('HP terhubung. Siap menerima hasil scan QR.', 'ok');
            if (seksiQr) {
                seksiQr.hidden = hpQrSvgTersimpan === '';
            }
            if (infoTerhubung) {
                infoTerhubung.hidden = false;
            }
        } else if (channelHpAktif) {
            setStatusModalHp('Menunggu HP terhubung...', 'info');
            if (seksiQr) {
                seksiQr.hidden = false;
            }
            if (infoTerhubung) {
                infoTerhubung.hidden = true;
            }
        }

        sinkronIndikatorHp();
    };

    const deteksiSasaranAktifPc = () => {
        const barTinjau = document.querySelector('.fi-modal-open [data-pikat-tinjau-bar], [data-pikat-tinjau-bar]');
        if (barTinjau && barTinjau.offsetParent !== null) {
            return 'tinjau-unit';
        }

        if (document.getElementById('cari-meja')) {
            return 'meja-toolman';
        }

        if (document.querySelector('.fi-resource-aset .fi-ta-search-field input[type="search"]')) {
            return 'manage-assets';
        }

        return null;
    };

    const ruteScanDariHp = async (payload) => {
        const kode = normalisasiKode(payload?.inventory_number ?? '');
        if (!kode) {
            return;
        }

        const seq = Number.parseInt(String(payload?.seq ?? '0'), 10);
        if (seq > 0) {
            if (seq <= seqTerakhirDiproses) {
                return;
            }
            seqTerakhirDiproses = seq;
        }

        hpTerhubung = true;
        sinkronIndikatorHp();

        if (modalHp()?.dataset.terbuka === 'true') {
            tutupModalHp(false);
        }
        if (modal()?.dataset.terbuka === 'true') {
            await tutupModal(false);
        }

        const sasaran = deteksiSasaranAktifPc();
        if (sasaran) {
            terapkanHasil(kode, sasaran, { dariHp: true });
        } else {
            tampilkanToastHp(`Dari HP: ${kode}. Buka Meja Kerja atau Unit Aset untuk memproses otomatis.`);
        }
    };

    const hentikanPollCadanganHp = () => {
        clearTimeout(timerTungguEchoHp);
        timerTungguEchoHp = null;
        clearInterval(timerPollHp);
        timerPollHp = null;
    };

    const tanganiSesiTerputus = () => {
        lepasKanalHp();
        channelHpAktif = '';
        hpTerhubung = false;
        hpExpiresLabel = '';
        hpQrSvgTersimpan = '';
        seqTerakhirDiproses = 0;
        sinkronIndikatorHp();
        if (modalHp()?.dataset.terbuka === 'true') {
            setStatusModalHp('Koneksi HP terputus. Tekan Buat QR baru untuk menghubungkan lagi.', 'warn');
            if (qrSeksiHp()) {
                qrSeksiHp().hidden = true;
            }
            if (terhubungInfoHp()) {
                terhubungInfoHp().hidden = true;
            }
        }
    };

    const cekStatusCadanganHp = async () => {
        if (!channelHpAktif || echoHpTersambung || pollHpSedangJalan || document.hidden) {
            return;
        }

        const url = metaHp()?.dataset.statusUrl;
        if (!url) {
            return;
        }

        pollHpSedangJalan = true;
        try {
            const res = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });

            if (!res.ok) {
                return;
            }

            const data = await res.json().catch(() => null);
            if (!data) {
                return;
            }

            if (!data.aktif || (data.channel_key && data.channel_key !== channelHpAktif)) {
                tanganiSesiTerputus();
                return;
            }

            if (data.terhubung && !hpTerhubung) {
                hpTerhubung = true;
                perbaruiTampilanModalHp();
            }

            const seq = Number.parseInt(String(data.last_scan_seq ?? '0'), 10);
            if (seq > seqTerakhirDiproses && data.last_scan_code) {
                await ruteScanDariHp({ inventory_number: data.last_scan_code, seq });
            }
        } catch {
            // Galat jaringan sementara diabaikan sampai siklus cadangan berikutnya.
        } finally {
            pollHpSedangJalan = false;
        }
    };

    // Cadangan HTTP ringan hanya berjalan bila WebSocket Reverb tidak tersambung (mis. port 8090 tidak diteruskan).
    const mulaiPollCadanganHp = () => {
        if (!channelHpAktif || echoHpTersambung || timerPollHp !== null) {
            return;
        }

        cekStatusCadanganHp();
        timerPollHp = setInterval(cekStatusCadanganHp, JEDA_POLL_CADANGAN_MS);
    };

    const lepasKanalHp = () => {
        hentikanPollCadanganHp();
        echoHpTersambung = false;

        if (!channelHpTerpasang) {
            return;
        }

        try {
            window.Echo?.leave(`scanner.${channelHpTerpasang}`);
        } catch {
            // Koneksi WebSocket belum aktif atau sudah ditutup.
        }
        channelHpTerpasang = '';
    };

    const pantauKoneksiEcho = () => {
        if (pendengarKoneksiEchoTerpasang) {
            return;
        }

        const koneksi = window.Echo?.connector?.pusher?.connection;
        if (!koneksi || typeof koneksi.bind !== 'function') {
            return;
        }

        pendengarKoneksiEchoTerpasang = true;
        ['disconnected', 'unavailable', 'failed', 'error'].forEach((status) => {
            koneksi.bind(status, () => {
                echoHpTersambung = false;
                mulaiPollCadanganHp();
            });
        });
    };

    const pasangKanalHp = (channelKey) => {
        if (!channelKey) {
            return;
        }

        if (channelHpTerpasang === channelKey) {
            return;
        }

        lepasKanalHp();

        // Jika Reverb tidak berhasil berlangganan dalam 1,5 detik, aktifkan sinkronisasi cadangan otomatis.
        timerTungguEchoHp = setTimeout(() => {
            if (!echoHpTersambung && channelHpAktif === channelKey) {
                mulaiPollCadanganHp();
            }
        }, TUNGGU_ECHO_MS);

        const langgan = () => {
            if (!window.Echo || channelHpAktif !== channelKey || channelHpTerpasang === channelKey) {
                return;
            }

            pantauKoneksiEcho();
            channelHpTerpasang = channelKey;
            window.Echo.private(`scanner.${channelKey}`)
                .subscribed(() => {
                    echoHpTersambung = true;
                    hentikanPollCadanganHp();
                })
                .error(() => {
                    echoHpTersambung = false;
                    mulaiPollCadanganHp();
                })
                .listen('.scanner.status', (payload) => {
                    if (payload?.status === 'terhubung') {
                        hpTerhubung = true;
                        perbaruiTampilanModalHp();
                    } else if (payload?.status === 'terputus') {
                        tanganiSesiTerputus();
                    }
                })
                .listen('.scanner.diterima', ruteScanDariHp);
        };

        if (window.Echo) {
            langgan();
        } else {
            window.addEventListener('EchoLoaded', langgan, { once: true });
        }
    };

    const buatSesiHpBaru = async () => {
        const config = metaHp();
        const url = config?.dataset.buatUrl;
        const csrf = config?.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        if (!url || !csrf || hpSedangMemuat) {
            return;
        }

        hpSedangMemuat = true;
        if (tombolBuatBaruHp()) {
            tombolBuatBaruHp().disabled = true;
        }
        if (tombolPutuskanHp()) {
            tombolPutuskanHp().disabled = true;
        }
        if (qrSeksiHp()) {
            qrSeksiHp().hidden = false;
        }
        if (terhubungInfoHp()) {
            terhubungInfoHp().hidden = true;
        }

        setStatusModalHp('Menyiapkan QR pairing...', 'info');
        tampilkanMuatQrHp('Menyiapkan QR pairing...');

        try {
            const res = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
            });

            const data = await res.json().catch(() => null);
            if (!res.ok || !data?.channel_key || !data?.qr_svg) {
                setStatusModalHp('Gagal membuat QR pairing. Coba tekan Buat QR baru lagi.', 'err');
                tampilkanMuatQrHp('QR pairing belum tersedia.');
                return;
            }

            channelHpAktif = data.channel_key;
            hpTerhubung = false;
            hpExpiresLabel = data.expires_at_label || '';
            hpQrSvgTersimpan = data.qr_svg;
            seqTerakhirDiproses = Number.parseInt(String(data.last_scan_seq ?? '0'), 10);

            renderSvgQrHp(data.qr_svg);
            pasangKanalHp(channelHpAktif);
            perbaruiTampilanModalHp();
        } catch {
            setStatusModalHp('Tidak dapat menghubungi server untuk membuat sesi pairing.', 'err');
            tampilkanMuatQrHp('Koneksi ke server terputus.');
        } finally {
            hpSedangMemuat = false;
            if (tombolBuatBaruHp()) {
                tombolBuatBaruHp().disabled = false;
            }
            if (tombolPutuskanHp()) {
                tombolPutuskanHp().disabled = false;
            }
        }
    };

    const putuskanSesiHp = async () => {
        const config = metaHp();
        const url = config?.dataset.cabutUrl;
        const csrf = config?.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        if (!url || !csrf || hpSedangMemuat) {
            return;
        }

        hpSedangMemuat = true;
        if (tombolPutuskanHp()) {
            tombolPutuskanHp().disabled = true;
        }
        setStatusModalHp('Memutuskan koneksi HP...', 'info');

        try {
            await fetch(url, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
            });

            lepasKanalHp();
            channelHpAktif = '';
            hpTerhubung = false;
            hpExpiresLabel = '';
            hpQrSvgTersimpan = '';
            seqTerakhirDiproses = 0;

            if (qrSeksiHp()) {
                qrSeksiHp().hidden = true;
            }
            if (terhubungInfoHp()) {
                terhubungInfoHp().hidden = true;
            }
            setStatusModalHp('Koneksi HP diputus. Tekan Buat QR baru bila ingin menghubungkan lagi.', 'info');
            sinkronIndikatorHp();
        } catch {
            setStatusModalHp('Gagal memutus koneksi HP. Coba lagi.', 'err');
        } finally {
            hpSedangMemuat = false;
            if (tombolPutuskanHp()) {
                tombolPutuskanHp().disabled = false;
            }
        }
    };

    const fokusDiDalamModalHp = (event) => {
        const kotak = dialogHp();
        if (!kotak) {
            return;
        }

        const fokusabel = Array.from(
            kotak.querySelectorAll('button:not([disabled]):not([hidden]), [tabindex]:not([tabindex="-1"])'),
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

    const tanganiTombolModalHp = (event) => {
        if (modalHp()?.dataset.terbuka !== 'true') {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            tutupModalHp(true);
            return;
        }

        if (event.key === 'Tab') {
            fokusDiDalamModalHp(event);
        }
    };

    const bukaModalHp = async (pemicu = null) => {
        const wadah = modalHp();
        if (!wadah) {
            return;
        }

        pemicuHpSebelum = pemicu instanceof HTMLElement ? pemicu : document.activeElement;
        wadah.hidden = false;
        wadah.dataset.terbuka = 'true';
        document.addEventListener('keydown', tanganiTombolModalHp, true);
        dialogHp()?.focus();

        if (channelHpAktif && hpTerhubung) {
            pasangKanalHp(channelHpAktif);
            perbaruiTampilanModalHp();
            return;
        }

        if (channelHpAktif && hpQrSvgTersimpan !== '') {
            renderSvgQrHp(hpQrSvgTersimpan);
            pasangKanalHp(channelHpAktif);
            perbaruiTampilanModalHp();
            return;
        }

        await buatSesiHpBaru();
    };

    const tutupModalHp = (kembalikanFokus = true) => {
        const wadah = modalHp();
        if (!wadah || wadah.dataset.terbuka !== 'true') {
            return;
        }

        wadah.dataset.terbuka = 'false';
        wadah.hidden = true;
        document.removeEventListener('keydown', tanganiTombolModalHp, true);

        if (kembalikanFokus && pemicuHpSebelum instanceof HTMLElement && pemicuHpSebelum.isConnected) {
            pemicuHpSebelum.focus();
        }
        pemicuHpSebelum = null;
    };

    const pulihkanSesiHpAwal = () => {
        const config = metaHp();
        if (!config) {
            return;
        }

        const kunci = config.dataset.channelKey || '';
        if (kunci !== '') {
            channelHpAktif = kunci;
            hpTerhubung = config.dataset.terhubung === 'true';
            hpExpiresLabel = config.dataset.expiresLabel || '';
            seqTerakhirDiproses = Number.parseInt(String(config.dataset.lastScanSeq || '0'), 10);
            pasangKanalHp(channelHpAktif);
        }
        sinkronIndikatorHp();
    };

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && channelHpAktif && !echoHpTersambung) {
            cekStatusCadanganHp();
        }
    });

    // Delegasi klik tombol Scan QR, Hubungkan HP, dan kontrol di dalam kedua modal.
    document.addEventListener('click', (event) => {
        const pemicu = event.target.closest('[data-pikat-qr-trigger]');
        if (pemicu) {
            event.preventDefault();
            bukaModal(pemicu.dataset.pikatQrTrigger, pemicu);
            return;
        }

        const pemicuHp = event.target.closest('[data-pikat-hp-trigger]');
        if (pemicuHp) {
            event.preventDefault();
            bukaModalHp(pemicuHp);
            return;
        }

        if (event.target.closest('[data-pikat-hp-tutup]')) {
            event.preventDefault();
            tutupModalHp(true);
            return;
        }

        if (event.target.closest('[data-pikat-hp-buat-baru]')) {
            event.preventDefault();
            buatSesiHpBaru();
            return;
        }

        if (event.target.closest('[data-pikat-hp-putuskan]')) {
            event.preventDefault();
            putuskanSesiHp();
            return;
        }

        const wadahHp = modalHp();
        if (wadahHp && wadahHp.dataset.terbuka === 'true' && event.target === wadahHp) {
            tutupModalHp(true);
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

    // Pastikan kamera selalu dimatikan saat berpindah halaman SPA, sambil menjaga indikator sesi HP tetap sinkron.
    document.addEventListener('livewire:navigated', () => {
        tutupModal(false);
        tutupModalHp(false);
        sinkronIndikatorHp();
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

    pulihkanSesiHpAwal();

    window.PikatQrScan = {
        buka: bukaModal,
        tutup: tutupModal,
        normalisasiKode,
        terapkanHasil,
        kameraDidukung,
    };

    window.PikatHpScanner = {
        buka: bukaModalHp,
        tutup: tutupModalHp,
        buatBaru: buatSesiHpBaru,
        putuskan: putuskanSesiHp,
    };
})();
