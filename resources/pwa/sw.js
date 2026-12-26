// Service worker PIKAT (P48), disajikan rute /sw.js (App\Http\Controllers\PwaController).
//
// Hanya untuk notifikasi. Sengaja tanpa penangan fetch dan tanpa cache: halaman PIKAT berisi data siswa dan token CSRF.
const CADANGAN = { judul: 'PIKAT', isi: 'Ada kabar baru di PIKAT', alamat: '/', tag: 'pikat', gabung: false };

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

const teks = (nilai, cadangan) => (typeof nilai === 'string' && nilai.trim() !== '' ? nilai : cadangan);

// Payload rusak atau kosong tetap menghasilkan notifikasi.
const baca = (event) => {
    try {
        const data = event.data?.json() ?? {};

        return {
            judul: teks(data.judul, CADANGAN.judul),
            isi: teks(data.isi, CADANGAN.isi),
            alamat: teks(data.alamat, CADANGAN.alamat),
            tag: teks(data.tag, CADANGAN.tag),
            gabung: data.gabung === true,
        };
    } catch {
        return CADANGAN;
    }
};

// Hanya alamat di PIKAT sendiri. Selain itu beranda.
const tujuan = (alamat) => {
    try {
        const url = new URL(alamat, self.location.origin);

        return typeof alamat === 'string' && alamat.startsWith('/') && url.origin === self.location.origin ? url.href : `${self.location.origin}/`;
    } catch {
        return `${self.location.origin}/`;
    }
};

const jendela = () => self.clients.matchAll({ type: 'window', includeUncontrolled: true });

const tampilkan = async (event) => {
    const { judul, isi, alamat, tag, gabung } = baca(event);
    // Halaman yang sedang dilihat sudah membunyikan suara PIKAT sendiri.
    const terlihat = await jendela().then((semua) => semua.some((satu) => satu.visibilityState === 'visible'), () => false);

    // Selalu tampil, juga saat PIKAT terbuka: iPhone mencabut langganan yang menerima push tanpa menampilkan apa pun.
    await self.registration.showNotification(judul, {
        body: isi,
        icon: '/brand/pwa-192.png',
        badge: '/brand/badge-96.png',
        lang: 'id',
        tag,
        renotify: gabung,
        silent: terlihat,
        data: { alamat },
    });
};

self.addEventListener('push', (event) => event.waitUntil(tampilkan(event)));

const buka = async (alamat) => {
    const url = tujuan(alamat);
    const semua = await jendela();
    const satu = semua.find((s) => s.visibilityState === 'visible') ?? semua[0];

    if (satu) {
        try {
            await satu.focus();

            // Null bila jendelanya sudah tidak bisa dipindahkan.
            if (await satu.navigate(url)) {
                return;
            }
        } catch {
            // Jendela yang belum dikendalikan service worker ini tidak bisa dipindahkan. Buka yang baru.
        }
    }

    await self.clients.openWindow(url);
};

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(buka(event.notification.data?.alamat));
});
