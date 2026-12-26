// Notifikasi HP (P48): saklar di menu pengguna dan kartu ajakan. Hanya dimuat bila PIKAT_PUSH menyala dan akunnya berhak.
//
// Statusnya dari server lewat cookie perangkat (data-aktif), lalu dicocokkan dengan izin dan langganan di browser.
// Izin browser hanya diminta setelah saklarnya ditekan, tidak pernah saat halaman dibuka.
(() => {
    if (window.pikatPush) {
        return;
    }
    window.pikatPush = true;

    const { kunci, aktif, sidik, csrf, pengguna } = document.currentScript.dataset;
    const KUNCI_AJAKAN = `pikat-push-ajakan:${pengguna}`;

    const iphone = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);
    const terpasang = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

    const KALIMAT = {
        'bukan-https': 'Notifikasi HP hanya bisa dinyalakan bila PIKAT dibuka lewat alamat https.',
        iphone: 'Di iPhone, pasang PIKAT dulu: tekan Bagikan, lalu Tambah ke Layar Utama. Buka PIKAT dari ikonnya, masuk, lalu nyalakan di sini.',
        'tidak-didukung': 'Browser ini tidak mendukung notifikasi. Coba Chrome, Edge, atau Firefox terbaru.',
        diblokir: iphone
            ? 'Notifikasi PIKAT diblokir. Buka Pengaturan iPhone, pilih Notifikasi, pilih PIKAT, lalu izinkan.'
            : 'Notifikasi PIKAT diblokir di browser ini. Tekan ikon di sebelah alamat situs, buka Izin, izinkan Notifikasi, lalu muat ulang halaman.',
        mati: 'Dapat kabar walau PIKAT ditutup. Nyalakan hanya di HP sendiri.',
        menyala: 'Kabar dikirim ke perangkat ini walau PIKAT ditutup. Nyalakan hanya di HP sendiri.',
    };

    const byte = (teks) => Uint8Array.from(atob(teks.replace(/-/g, '+').replace(/_/g, '/')), (huruf) => huruf.charCodeAt(0));
    const kunciServer = byte(kunci);

    const sama = (buffer) => {
        const isi = buffer ? new Uint8Array(buffer) : null;

        return isi !== null && isi.length === kunciServer.length && isi.every((nilai, i) => nilai === kunciServer[i]);
    };

    const sidikDari = async (teks) => [...new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(teks)))]
        .map((nilai) => nilai.toString(16).padStart(2, '0')).join('');

    const minta = async (metode, alamat, isi) => {
        const jawaban = await fetch(alamat, {
            method: metode,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
            body: isi ? JSON.stringify(isi) : undefined,
        });

        if (jawaban.ok) {
            return;
        }

        if ([401, 419].includes(jawaban.status)) {
            throw new Error('Sesi sudah habis. Muat ulang halaman, lalu masuk lagi.');
        }

        if (jawaban.status === 429) {
            throw new Error('Terlalu sering dicoba. Tunggu 1 menit.');
        }

        const pesan = await jawaban.json().then((data) => data.message, () => null);
        throw new Error([409, 422].includes(jawaban.status) && pesan ? pesan : 'Belum berhasil. Coba lagi sebentar.');
    };

    const daftarkan = (langganan) => {
        const { endpoint, keys } = langganan.toJSON();

        return minta('POST', '/push/langganan', { endpoint, p256dh: keys.p256dh, auth: keys.auth });
    };

    // Langganan yang sesuai dengan kunci server sekarang. Yang memakai kunci lama diganti.
    const berlangganan = async () => {
        await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
        const pendaftaran = await navigator.serviceWorker.ready;
        const lama = await pendaftaran.pushManager.getSubscription();

        if (lama && sama(lama.options.applicationServerKey)) {
            return lama;
        }

        await lama?.unsubscribe();

        return pendaftaran.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: kunciServer });
    };

    const lepas = async () => {
        const pendaftaran = await navigator.serviceWorker.getRegistration('/');
        await (await pendaftaran?.pushManager.getSubscription())?.unsubscribe();
    };

    const ajakanDitutup = () => {
        try {
            return localStorage.getItem(KUNCI_AJAKAN) !== null;
        } catch {
            return false;
        }
    };

    const keadaanBrowser = () => {
        if (! window.isSecureContext) {
            return 'bukan-https';
        }

        // Safari di iPhone baru menyediakan push setelah PIKAT dipasang.
        if (iphone && ! terpasang()) {
            return 'iphone';
        }

        if (! ('serviceWorker' in navigator) || ! ('PushManager' in window) || ! ('Notification' in window)) {
            return 'tidak-didukung';
        }

        return Notification.permission === 'denied' ? 'diblokir' : 'mati';
    };

    const toko = {
        keadaan: 'mati',
        sibuk: false,
        galat: '',
        info: '',
        ditutup: ajakanDitutup(),
        dicoba: false,

        get menyala() {
            return this.keadaan === 'menyala';
        },

        get bisaDiubah() {
            return ['mati', 'menyala'].includes(this.keadaan) && ! this.sibuk;
        },

        get kalimat() {
            return this.galat || this.info || KALIMAT[this.keadaan];
        },

        get ajakan() {
            return ! this.ditutup && (['mati', 'iphone'].includes(this.keadaan) || (this.keadaan === 'diblokir' && this.dicoba));
        },

        async init() {
            this.keadaan = keadaanBrowser();

            if (aktif !== '1') {
                return;
            }

            if (this.keadaan !== 'mati' || Notification.permission !== 'granted') {
                // Izinnya dicabut di browser, jadi server tidak perlu mengirim lagi.
                await minta('DELETE', '/push/langganan').catch(() => {});

                return;
            }

            this.keadaan = 'menyala';

            try {
                const langganan = await berlangganan();

                // Browser mengganti alamatnya sendiri. Kirim ulang tanpa mengganggu pengguna.
                if (await sidikDari(langganan.endpoint) !== sidik) {
                    await daftarkan(langganan);
                }
            } catch {
                // Dicoba lagi saat halaman berikutnya dibuka.
            }
        },

        async kerjakan(kerja) {
            if (this.sibuk) {
                return;
            }

            Object.assign(this, { sibuk: true, galat: '', info: '' });

            try {
                await kerja();
            } catch (galat) {
                this.galat = galat instanceof DOMException
                    ? 'Browser belum bisa menyambung ke layanan notifikasinya. Periksa internet, lalu coba lagi.'
                    : (galat.message || 'Belum berhasil. Coba lagi sebentar.');
            } finally {
                this.sibuk = false;
            }
        },

        ubah() {
            return this.menyala ? this.matikan() : this.nyalakan();
        },

        nyalakan() {
            this.dicoba = true;

            return this.kerjakan(async () => {
                // Harus menjadi panggilan pertama: Safari hanya mengizinkannya langsung dari ketukan.
                const izin = await Notification.requestPermission();
                this.keadaan = keadaanBrowser();

                if (izin !== 'granted') {
                    return;
                }

                const langganan = await berlangganan();

                try {
                    await daftarkan(langganan);
                } catch (galat) {
                    await langganan.unsubscribe().catch(() => {});
                    throw galat;
                }

                this.keadaan = 'menyala';
                this.tutupAjakan();
                new window.FilamentNotification().title('Notifikasi di perangkat ini menyala').success().send();
            });
        },

        matikan() {
            return this.kerjakan(async () => {
                await minta('DELETE', '/push/langganan');
                this.keadaan = keadaanBrowser();
                await lepas().catch(() => {});
            });
        },

        coba() {
            return this.kerjakan(async () => {
                await minta('POST', '/push/coba');
                this.info = 'Percobaan dikirim. Biasanya tampil dalam beberapa detik.';
            });
        },

        tutupAjakan() {
            this.ditutup = true;

            try {
                localStorage.setItem(KUNCI_AJAKAN, '1');
            } catch {
                // Penyimpanan browser dimatikan: kartunya tampil lagi di halaman berikutnya.
            }
        },
    };

    document.addEventListener('alpine:init', () => window.Alpine.store('pikatPush', toko));
})();
