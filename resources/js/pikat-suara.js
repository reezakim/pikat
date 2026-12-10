// Suara notifikasi PIKAT ("Piiiikat").
//
// Tidak ada polling baru. App\Filament\Support\LoncengPikat (lonceng Filament) mengirim event "pikat-lonceng"
// setiap kali dirender, termasuk saat polling lonceng yang sudah ada. Isinya jumlah belum dibaca dan notifikasi
// belum dibaca terbaru beserta jenis suaranya. Suara berbunyi bila:
// - saklar "Suara notifikasi" pengguna menyala;
// - jumlah belum dibaca bertambah dibanding pemeriksaan sebelumnya di komponen yang sama, jadi pemuatan
//   halaman pertama tidak pernah berbunyi;
// - ada notifikasi yang benar-benar baru dan belum dibunyikan tab lain (daftar di localStorage).
// Beberapa notifikasi sekaligus berbunyi satu kali, dengan jenis yang paling penting.
// Pemutaran yang ditolak browser (autoplay) gagal diam-diam. Lencana lonceng tetap tampil.
import urlPenting from '../sounds/pikat-penting.mp3';
import urlLembut from '../sounds/pikat-lembut.mp3';

(() => {
    if (window.PikatSuara) {
        return;
    }

    const SIMPANAN_MAKS = 100;

    // Saklar bisa diubah tanpa memuat ulang. Nilai server (meta) dipakai lagi setelah pindah halaman.
    let ubahan = null;
    let dasar = null;
    let pemutar = null;
    let terbuka = false;

    const meta = () => document.querySelector('meta[name="pikat-suara"]');
    const aktif = () => ubahan ?? meta()?.dataset.aktif === '1';
    const pengguna = () => meta()?.dataset.pengguna ?? '';

    const audio = () => {
        if (pemutar === null) {
            pemutar = { penting: new Audio(urlPenting), lembut: new Audio(urlLembut) };
            Object.values(pemutar).forEach((a) => {
                a.preload = 'auto';
            });
        }

        return pemutar;
    };

    const diam = (janji) => {
        if (janji && typeof janji.catch === 'function') {
            janji.catch(() => {});
        }

        return janji;
    };

    const putar = (jenis) => {
        try {
            const a = audio()[jenis] ?? audio().lembut;
            a.muted = false;
            a.currentTime = 0;
            diam(a.play());
        } catch {
            // Gagal diam-diam.
        }
    };

    // Browser baru mengizinkan suara setelah ada interaksi. Ketukan atau tombol pertama memutar kedua suara
    // tanpa bunyi lalu menghentikannya, supaya pemutaran berikutnya diizinkan.
    const bukaKunci = () => {
        if (terbuka) {
            return;
        }
        terbuka = true;

        try {
            Object.values(audio()).forEach((a) => {
                if (! a.paused) {
                    return;
                }
                a.muted = true;
                diam(a.play()?.then(() => {
                    // Bila suara sungguhan sudah diputar sementara itu (muted sudah false), biarkan berbunyi.
                    if (a.muted) {
                        a.pause();
                        a.currentTime = 0;
                        a.muted = false;
                    }
                }, () => {
                    a.muted = false;
                    terbuka = false;
                }));
            });
        } catch {
            terbuka = false;
        }
    };

    ['pointerdown', 'keydown', 'touchstart'].forEach((nama) => document.addEventListener(nama, bukaKunci, { capture: true, passive: true }));

    // Menandai notifikasi sebagai sudah dibunyikan. Mengembalikan yang belum dibunyikan tab mana pun.
    const klaim = (ids) => {
        const kunci = `pikat-suara-dibunyikan:${pengguna()}`;

        try {
            const lama = JSON.parse(localStorage.getItem(kunci) || '[]');
            const sisa = ids.filter((id) => ! lama.includes(id));
            if (sisa.length > 0) {
                localStorage.setItem(kunci, JSON.stringify([...lama, ...sisa].slice(-SIMPANAN_MAKS)));
            }

            return sisa;
        } catch {
            return ids;
        }
    };

    const bunyikan = (masuk) => {
        const sisa = klaim(masuk.map((n) => n.id));
        if (sisa.length === 0) {
            return;
        }

        putar(masuk.some((n) => sisa.includes(n.id) && n.suara === 'penting') ? 'penting' : 'lembut');
    };

    window.addEventListener('pikat-lonceng', (event) => {
        const { komponen, belum, terbaru } = event.detail ?? {};
        const daftar = Array.isArray(terbaru) ? terbaru : [];
        const sebelumnya = dasar;

        dasar = {
            komponen,
            belum: Number(belum) || 0,
            ids: new Set(daftar.map((n) => n.id)),
            waktu: Math.max(sebelumnya?.komponen === komponen ? sebelumnya.waktu : 0, ...daftar.map((n) => n.waktu)),
        };

        // Pemeriksaan pertama komponen ini (halaman baru dimuat atau pindah halaman) hanya menjadi patokan.
        if (! sebelumnya || sebelumnya.komponen !== komponen || dasar.belum <= sebelumnya.belum || ! aktif()) {
            return;
        }

        // Notifikasi lama yang ditandai belum dibaca lagi tidak dihitung baru.
        const masuk = daftar.filter((n) => ! sebelumnya.ids.has(n.id) && n.waktu >= sebelumnya.waktu);
        if (masuk.length === 0) {
            return;
        }

        if (navigator.locks?.request) {
            diam(navigator.locks.request('pikat-suara', () => bunyikan(masuk)));
        } else {
            bunyikan(masuk);
        }
    });

    window.addEventListener('pikat-suara-diubah', (event) => {
        ubahan = Boolean(event.detail?.aktif);
    });

    document.addEventListener('livewire:navigated', () => {
        ubahan = null;
    });

    window.PikatSuara = {
        putar,
        // Tombol "Coba suara": juga membuka kunci autoplay. Tidak berbunyi bila saklar mati.
        coba() {
            bukaKunci();
            if (aktif()) {
                putar(meta()?.dataset.coba === 'penting' ? 'penting' : 'lembut');
            }
        },
    };
})();
