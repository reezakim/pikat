/*
 * Panel "Misi demo" (resources/views/filament/partials/misi-demo.blade.php). Hanya dimuat di APP_ENV=demo.
 *
 * Centang dan keadaan laci disimpan di localStorage per peran, bukan di database: akun demo dipakai bersama.
 * Komponen Alpine dibuat ulang di setiap halaman (juga saat navigasi SPA), lalu membaca keadaan dari localStorage.
 */
window.pikatMisiDemo = function (konfigurasi) {
    const kunci = 'pikat-demo-misi:' + konfigurasi.peran;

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

        init() {
            const tersimpan = baca();
            const selesai = tersimpan !== null && Array.isArray(tersimpan.selesai) ? tersimpan.selesai : [];

            this.centang = Array.from({ length: this.total }, (_, i) => selesai.includes(i));
            // Pertama kali peran ini dibuka di browser ini: laci terbuka sendiri, sekali.
            this.buka = tersimpan === null ? true : tersimpan.terbuka === true;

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

            this.ubah(i, true);
        },

        /** Tur dimulai: laci ditutup tanpa memindahkan fokus, supaya tidak menutupi bagian yang disorot. */
        tutupDiam() {
            this.buka = false;
            this.simpan();
        },

        ulangiTur() {
            this.tutupDiam();
            window.dispatchEvent(new CustomEvent('pikat-tur-ulangi'));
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
