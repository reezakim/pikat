// Pemindai QR khusus HP (/admin/scanner-hp): kamera kontinu dengan jeda 1,5 detik, senter opsional, dan input manual cadangan.
(() => {
    const DEBOUNCE_MS = 1500;
    const MAKS_RIWAYAT = 5;
    const POLA_KODE_SAH = /^[A-Z0-9][A-Z0-9._/-]{1,63}$/;

    const meta = document.querySelector('meta[name="pikat-scanner-hp-client"]');
    if (!meta) {
        return;
    }

    const endpointKirim = meta.dataset.kirimUrl || '';
    const csrfToken = meta.dataset.csrf || '';

    const pratinjau = document.querySelector('[data-hp-pratinjau]');
    const pesanKamera = document.querySelector('[data-hp-pesan]');
    const panduanHttp = document.querySelector('[data-hp-panduan-http]');
    const tombolCobaLagi = document.querySelector('[data-hp-coba-lagi]');
    const tombolSenter = document.querySelector('[data-hp-senter]');
    const labelSenter = document.querySelector('[data-hp-senter-label]');
    const formManual = document.querySelector('[data-hp-manual-form]');
    const inputManual = document.querySelector('[data-hp-manual]');
    const tombolKirim = document.querySelector('[data-hp-kirim-btn]');
    const umpanManual = document.querySelector('[data-hp-umpan]');
    const daftarRiwayat = document.querySelector('[data-hp-riwayat-daftar]');
    const teksKosong = document.querySelector('[data-hp-riwayat-kosong]');
    const pilStatus = document.querySelector('[data-hp-status-koneksi]');
    const teksStatus = document.querySelector('[data-hp-status-teks]');

    let modulKamera = null;
    let senterAktif = false;
    let sesiBerakhir = false;
    let sedangMengirim = false;
    let waktuScanTerakhir = 0;
    let kodeScanTerakhir = '';
    const riwayat = [];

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

    const kameraDidukung = () => Boolean(window.isSecureContext && navigator.mediaDevices?.getUserMedia);

    const setPesanKamera = (teks, nada = 'info', tampilCoba = false) => {
        if (pesanKamera) {
            pesanKamera.textContent = teks;
            pesanKamera.dataset.nada = nada;
            pesanKamera.hidden = teks === '';
        }

        if (tombolCobaLagi) {
            tombolCobaLagi.hidden = !tampilCoba;
        }
    };

    const setUmpan = (teks, nada = 'info') => {
        if (!umpanManual) {
            return;
        }

        umpanManual.textContent = teks;
        umpanManual.dataset.nada = nada;
        umpanManual.hidden = teks === '';
    };

    const formatJam = (tanggal) => {
        const dua = (n) => String(n).padStart(2, '0');
        return `${dua(tanggal.getHours())}.${dua(tanggal.getMinutes())}.${dua(tanggal.getSeconds())}`;
    };

    const renderRiwayat = () => {
        if (!daftarRiwayat || !teksKosong) {
            return;
        }

        if (riwayat.length === 0) {
            teksKosong.hidden = false;
            daftarRiwayat.hidden = true;
            daftarRiwayat.replaceChildren();
            return;
        }

        teksKosong.hidden = true;
        daftarRiwayat.hidden = false;
        daftarRiwayat.replaceChildren();

        for (const item of riwayat) {
            const li = document.createElement('li');
            li.className = 'hp-riwayat-item';

            const kiri = document.createElement('div');
            kiri.className = 'hp-riwayat-kiri';

            const kodeEl = document.createElement('span');
            kodeEl.className = 'hp-riwayat-kode';
            kodeEl.textContent = item.kode;

            const waktuEl = document.createElement('span');
            waktuEl.className = 'hp-riwayat-waktu';
            waktuEl.textContent = item.waktu;

            kiri.append(kodeEl, waktuEl);

            const lencana = document.createElement('span');
            lencana.className = `hp-lencana hp-lencana-${item.nada}`;
            lencana.textContent = item.status;

            li.append(kiri, lencana);
            daftarRiwayat.append(li);
        }
    };

    const catatRiwayat = (kode, status, nada) => {
        riwayat.unshift({ kode, waktu: formatJam(new Date()), status, nada });
        if (riwayat.length > MAKS_RIWAYAT) {
            riwayat.length = MAKS_RIWAYAT;
        }
        renderRiwayat();
    };

    const tandaiSesiBerakhir = async () => {
        sesiBerakhir = true;

        if (modulKamera?.hentikanKameraQr) {
            await modulKamera.hentikanKameraQr();
        }

        if (pilStatus) {
            pilStatus.dataset.keadaan = 'berakhir';
        }
        if (teksStatus) {
            teksStatus.textContent = 'Sesi berakhir';
        }
        if (tombolSenter) {
            tombolSenter.hidden = true;
        }
        if (tombolKirim) {
            tombolKirim.disabled = true;
        }
        if (inputManual) {
            inputManual.disabled = true;
        }

        const pesan = 'Sesi pemindai berakhir, pindai ulang QR dari PC Toolman.';
        setPesanKamera(pesan, 'err', false);
        setUmpan(pesan, 'err');
    };

    const kirimKode = async (mentah, dariKamera = false) => {
        if (sesiBerakhir || sedangMengirim) {
            return;
        }

        const kode = normalisasiKode(mentah);
        if (!kode) {
            setUmpan('Kode tidak valid. Masukkan nomor inventaris seperti PIKAT-PER-39.', 'warn');
            return;
        }

        sedangMengirim = true;
        if (tombolKirim) {
            tombolKirim.disabled = true;
        }
        setUmpan(`Mengirim ${kode} ke PC...`, 'info');

        try {
            const res = await fetch(endpointKirim, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ inventory_number: kode }),
            });

            if (res.status === 401) {
                catatRiwayat(kode, 'Sesi berakhir', 'err');
                await tandaiSesiBerakhir();
                return;
            }

            const data = await res.json().catch(() => null);

            if (!res.ok || !data?.ok) {
                const alasan = data?.message || 'Gagal mengirim kode ke PC.';
                catatRiwayat(kode, 'Gagal', 'err');
                setUmpan(alasan, 'err');
                return;
            }

            const kodeFinal = data.inventory_number || kode;
            const statusLabel = data.baru_ditandai
                ? 'Terkirim, label ditandai'
                : (data.ditemukan ? 'Terkirim ke PC' : 'Terkirim (kode baru)');

            catatRiwayat(kodeFinal, statusLabel, data.ditemukan ? 'ok' : 'warn');
            setUmpan(`Terkirim ke PC: ${kodeFinal}`, 'ok');

            if (dariKamera && navigator.vibrate) {
                navigator.vibrate(40);
            }
        } catch {
            catatRiwayat(kode, 'Gagal koneksi', 'err');
            setUmpan('Tidak dapat menjangkau server PIKAT. Periksa Wi-Fi atau kabel USB.', 'err');
        } finally {
            sedangMengirim = false;
            if (!sesiBerakhir && tombolKirim) {
                tombolKirim.disabled = false;
            }
        }
    };

    const petaGalatKamera = (galat) => {
        const nama = String(galat?.name || galat || '');
        if (/NotAllowedError|PermissionDenied/i.test(nama)) {
            return 'Izin kamera ditolak oleh browser. Aktifkan izin kamera pada pengaturan browser, atau gunakan input kode manual di bawah.';
        }
        if (/NotFoundError|DevicesNotFound/i.test(nama)) {
            return 'Kamera belakang tidak ditemukan pada perangkat ini. Gunakan input kode manual di bawah.';
        }
        if (/NotReadableError|TrackStartError/i.test(nama)) {
            return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi kamera lain lalu coba lagi.';
        }

        return 'Kamera tidak dapat dibuka saat ini. Anda tetap bisa mengirim kode lewat kolom manual di bawah.';
    };

    const perbaruiTombolSenter = (aktif) => {
        senterAktif = Boolean(aktif);
        if (!tombolSenter) {
            return;
        }
        tombolSenter.setAttribute('aria-pressed', senterAktif ? 'true' : 'false');
        if (labelSenter) {
            labelSenter.textContent = senterAktif ? 'Matikan senter' : 'Nyalakan senter';
        }
    };

    const mulaiKamera = async () => {
        if (!pratinjau || sesiBerakhir) {
            return;
        }

        if (tombolSenter) {
            tombolSenter.hidden = true;
            perbaruiTombolSenter(false);
        }

        if (!kameraDidukung()) {
            pratinjau.dataset.keadaan = 'non-https';
            setPesanKamera('', 'warn', false);
            if (panduanHttp) {
                panduanHttp.hidden = false;
            }
            return;
        }

        if (panduanHttp) {
            panduanHttp.hidden = true;
        }
        pratinjau.dataset.keadaan = 'memuat';
        setPesanKamera('Menyiapkan kamera belakang...', 'info', false);

        try {
            if (!modulKamera) {
                modulKamera = await import('./pikat-qr-scan.js');
            }
        } catch {
            pratinjau.dataset.keadaan = 'galat';
            setPesanKamera('Modul pemindai gagal dimuat. Muat ulang halaman atau pakai input manual di bawah.', 'err', true);
            return;
        }

        await modulKamera.mulaiKameraQr(pratinjau.id, {
            onReady: ({ dukunganSenter }) => {
                pratinjau.dataset.keadaan = 'aktif';
                setPesanKamera('Kamera siap. Arahkan ke stiker QR aset (jeda 1,5 detik antar scan).', 'ok', false);
                if (tombolSenter) {
                    tombolSenter.hidden = !dukunganSenter;
                }
            },
            onDecode: (teks) => {
                const sekarang = Date.now();
                const kode = normalisasiKode(teks);

                if (sedangMengirim || sesiBerakhir) {
                    return;
                }

                // Jeda 1,5 detik agar pemindaian beruntun nyaman tanpa kirim ganda.
                if (sekarang - waktuScanTerakhir < DEBOUNCE_MS) {
                    return;
                }

                waktuScanTerakhir = sekarang;
                kodeScanTerakhir = kode || '';

                if (!kode) {
                    setUmpan('QR yang terbaca bukan nomor inventaris PIKAT.', 'warn');
                    return;
                }

                kirimKode(kode, true);
            },
            onError: (galat) => {
                pratinjau.dataset.keadaan = 'galat';
                setPesanKamera(petaGalatKamera(galat), 'err', true);
            },
        });
    };

    tombolCobaLagi?.addEventListener('click', () => {
        mulaiKamera();
    });

    tombolSenter?.addEventListener('click', async () => {
        if (!modulKamera?.aturSenterQr || sesiBerakhir) {
            return;
        }

        try {
            const statusBaru = await modulKamera.aturSenterQr(!senterAktif);
            perbaruiTombolSenter(statusBaru);
        } catch {
            setUmpan('Senter tidak dapat diubah pada perangkat ini.', 'warn');
        }
    });

    formManual?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!inputManual) {
            return;
        }

        const nilai = inputManual.value;
        await kirimKode(nilai, false);

        if (!sesiBerakhir) {
            inputManual.value = '';
            inputManual.focus();
        }
    });

    window.addEventListener('pagehide', () => {
        modulKamera?.hentikanKameraQr?.();
    });

    mulaiKamera();
})();
