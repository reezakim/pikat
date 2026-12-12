/*
 * Panel "Misi demo" (resources/views/filament/partials/misi-demo.blade.php). Hanya dimuat di APP_ENV=demo.
 *
 * Centang dan keadaan laci disimpan di localStorage per peran dan per akun (P35), bukan di database: satu akun bisa
 * dipakai di beberapa perangkat, dan akun Toolman dan Kaprog dipakai bersama.
 * Komponen Alpine dibuat ulang di setiap halaman (juga saat navigasi SPA), lalu membaca keadaan dari localStorage.
 */
window.pikatMisiDemo = function (konfigurasi) {
    const kunci = 'pikat-demo-misi:' + konfigurasi.peran + ':' + konfigurasi.akun;

    const baca = function () {
        try {
            const isi = JSON.parse(window.localStorage.getItem(kunci) || 'null');

            return isi !== null && typeof isi === 'object' ? isi : null;
        } catch (galat) {
            return null;
        }
    };

    return {
        total: konfigurasi.total,
        centang: [],
        buka: false,
        /** Keadaan tur satu cerita (P36): { status, nomor, jumlah, judul, misi }. Null sampai skrip tur melapor. */
        tur: null,

        init() {
            const tersimpan = baca();
            const selesai = tersimpan !== null && Array.isArray(tersimpan.selesai) ? tersimpan.selesai : [];

            this.centang = Array.from({ length: this.total }, (_, i) => selesai.includes(i));
            // Pertama kali peran ini dibuka di browser ini: laci terbuka sendiri, sekali.
            // Di ruang demo tur yang menyambut, jadi lacinya tetap tertutup.
            this.buka = tersimpan === null ? !konfigurasi.tur : tersimpan.terbuka === true;

            // Di halaman survei laci tidak terbuka sendiri: di HP laci menutupi pertanyaan.
            if (document.querySelector('[data-survei], [data-survei-selesai]') !== null) {
                this.buka = false;
            }

            this.simpan();
        },

        get selesai() {
            return this.centang.filter(Boolean).length;
        },

        get semua() {
            return this.selesai === this.total;
        },

        simpan() {
            const selesai = this.centang.flatMap((nilai, i) => (nilai ? [i] : []));

            try {
                window.localStorage.setItem(kunci, JSON.stringify({ selesai: selesai, terbuka: this.buka }));
            } catch (galat) {
                // Penyimpanan diblokir (mode privat): panel tetap jalan, hanya tidak diingat.
            }
        },

        alih() {
            if (this.buka) {
                this.tutup();
            } else {
                this.bukaLaci();
            }
        },

        bukaLaci() {
            this.buka = true;
            this.simpan();
            this.$nextTick(() => this.$refs.laci.focus());
        },

        tutup() {
            if (!this.buka) {
                return;
            }

            this.buka = false;
            this.simpan();
            this.$nextTick(() => this.$refs.tombol.focus());
        },

        ubah(i, nilai) {
            this.centang[i] = nilai;

            if (this.semua) {
                this.buka = true;
            }

            this.simpan();
        },

        /** Langkah tur terpandu selesai (resources/js/pikat-tur.js): misinya ikut tercentang. */
        tandai(i) {
            if (!Number.isInteger(i) || i < 0 || i >= this.total || this.centang[i]) {
                return;
            }

            // Laci tidak ikut terbuka: tur masih berjalan.
            this.centang[i] = true;
            this.simpan();
        },

        /** Tur dimulai: laci ditutup tanpa memindahkan fokus, supaya tidak menutupi bagian yang disorot. */
        tutupDiam() {
            this.buka = false;
            this.simpan();
        },

        ikuti(keadaan) {
            this.tur = keadaan;
        },

        get turTeks() {
            if (this.tur === null) {
                return '';
            }

            return {
                baru: 'Tur belum dimulai.',
                jalan: this.tur.nomor > this.tur.jumlah ? 'Tur: penutup' : 'Tur, bab ' + this.tur.nomor + ' dari ' + this.tur.jumlah + ': ' + this.tur.judul,
                keluar: 'Kamu keluar dari tur. Silakan coba sendiri, atau lanjutkan kapan saja.',
                selesai: 'Tur selesai.',
            }[this.tur.status];
        },

        /** Misi ini dikerjakan di bab yang sedang berjalan. */
        diBab(i) {
            return this.tur?.status === 'jalan' && this.tur.misi.includes(i);
        },

        perintahTur(aksi) {
            this.tutupDiam();
            window.dispatchEvent(new CustomEvent('pikat-tur-perintah', { detail: { aksi: aksi } }));
        },

        /** Tautan survei menutup laci lebih dulu, supaya halaman survei terbuka tanpa laci di atasnya. */
        keSurvei() {
            this.buka = false;
            this.simpan();
        },

        tautan() {
            try {
                const url = new URL(konfigurasi.survei);
                url.searchParams.set('misi_selesai', String(this.selesai));

                return url.toString();
            } catch (galat) {
                return konfigurasi.survei;
            }
        },
    };
};
