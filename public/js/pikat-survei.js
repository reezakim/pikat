/*
 * Survei evaluasi (resources/views/filament/survei/isi.blade.php). Hanya dimuat di halaman survei.
 *
 * Navigasi antarpertanyaan dan aturan cabang berjalan di sini; server memvalidasi ulang semua jawaban saat dikirim.
 * Jawaban disimpan sementara di localStorage supaya tidak hilang saat pindah halaman, dan dihapus setelah terkirim.
 */
window.pikatSurvei = function (konfigurasi) {
    const jenisPerKunci = Object.fromEntries(konfigurasi.pertanyaan.map((p) => [p.kunci, p]));

    const kosong = function (nilai) {
        return nilai === undefined || nilai === null || (typeof nilai === 'string' && nilai.trim() === '') || (Array.isArray(nilai) && nilai.length === 0);
    };

    return {
        jawaban: {},
        sekarang: konfigurasi.persetujuan,
        galat: {},
        mengirim: false,
        ditolak: false,
        // Lanjut otomatis hanya setelah ketukan atau klik. Panah keyboard di grup radio juga mengubah pilihan.
        lewatPenunjuk: false,

        init() {
            // Kotak centang butuh larik supaya x-model mengumpulkan beberapa nilai.
            konfigurasi.pertanyaan.filter((p) => p.jenis === 'banyak').forEach((p) => (this.jawaban[p.kunci] = []));

            try {
                const tersimpan = JSON.parse(window.localStorage.getItem(konfigurasi.kunci) || 'null');

                if (tersimpan !== null && typeof tersimpan.jawaban === 'object' && tersimpan.jawaban !== null) {
                    Object.entries(tersimpan.jawaban).forEach(([kunci, nilai]) => {
                        const dasar = kunci.replace(/_lainnya$/, '');

                        if (jenisPerKunci[dasar] !== undefined) {
                            this.jawaban[kunci] = jenisPerKunci[kunci]?.jenis === 'banyak' && !Array.isArray(nilai) ? [] : nilai;
                        }
                    });

                    if (this.urutan.includes(tersimpan.sekarang)) {
                        this.sekarang = tersimpan.sekarang;
                    }
                }
            } catch (galat) {
                // Simpanan rusak atau diblokir: mulai dari awal.
            }

            this.$watch('jawaban', () => this.simpan());
            this.$watch('sekarang', () => this.simpan());
        },

        /** Kunci pertanyaan yang tampil untuk jawaban saat ini, dalam urutan (sama dengan BankSurvei::terlihat). */
        get urutan() {
            return konfigurasi.pertanyaan
                .filter((p) => p.bila === null || this.jawaban[p.bila[0]] === p.bila[1])
                .map((p) => p.kunci);
        },

        get indeks() {
            return Math.max(0, this.urutan.indexOf(this.sekarang));
        },

        get terakhir() {
            return this.indeks === this.urutan.length - 1;
        },

        get namaBagian() {
            return konfigurasi.bagian[jenisPerKunci[this.sekarang].bagian];
        },

        simpan() {
            try {
                window.localStorage.setItem(konfigurasi.kunci, JSON.stringify({ jawaban: this.jawaban, sekarang: this.sekarang }));
            } catch (galat) {
                // Penyimpanan diblokir (mode privat): survei tetap jalan, hanya tidak diingat.
            }
        },

        hapusSimpanan() {
            try {
                window.localStorage.removeItem(konfigurasi.kunci);
            } catch (galat) {
                // Diabaikan.
            }
        },

        /** Pemeriksaan cepat di browser. Pesannya sama dengan server; server tetap memeriksa ulang. */
        periksa(kunci) {
            const p = jenisPerKunci[kunci];
            const nilai = this.jawaban[kunci];

            if (p.wajib && kosong(nilai)) {
                return p.jenis === 'banyak' ? 'Pilih minimal satu jawaban.' : ['teks', 'paragraf'].includes(p.jenis) ? 'Pertanyaan ini wajib dijawab.' : 'Pilih salah satu jawaban.';
            }

            if (p.lainnya !== null && nilai === p.lainnya && kosong(this.jawaban[kunci + '_lainnya'])) {
                return 'Tuliskan jawaban lainnya.';
            }

            return null;
        },

        pindah(kunci) {
            this.sekarang = kunci;
            this.$nextTick(() => document.getElementById('survei-' + kunci + '-judul')?.focus({ preventScroll: false }));
        },

        lanjut() {
            const pesan = this.periksa(this.sekarang);
            this.galat = { ...this.galat, [this.sekarang]: pesan, _: null };

            if (pesan !== null) {
                return;
            }

            if (this.sekarang === konfigurasi.persetujuan && this.jawaban[this.sekarang] === konfigurasi.tidakBersedia) {
                this.ditolak = true;
                this.hapusSimpanan();
                this.$nextTick(() => this.$refs.ditolak.focus());

                return;
            }

            if (this.terakhir) {
                this.kirim();

                return;
            }

            this.pindah(this.urutan[this.indeks + 1]);
        },

        kembali() {
            if (this.indeks > 0) {
                this.pindah(this.urutan[this.indeks - 1]);
            }
        },

        /** Pilihan tunggal dan skala langsung lanjut, kecuali pilihan yang membuka isian "Lainnya". */
        pilih(kunci) {
            const p = jenisPerKunci[kunci];

            if (!this.lewatPenunjuk) {
                return;
            }

            if (p.lainnya !== null && this.jawaban[kunci] === p.lainnya) {
                this.$nextTick(() => document.getElementById('survei-' + kunci + '-lainnya')?.focus());

                return;
            }

            window.setTimeout(() => {
                if (this.sekarang === kunci && !this.mengirim) {
                    this.lanjut();
                }
            }, 200);
        },

        /** Enter = lanjut. Di kotak paragraf, Enter membuat baris baru dan Ctrl/Cmd + Enter lanjut. */
        enter(event) {
            const target = event.target;

            if (target.tagName === 'BUTTON' || target.tagName === 'A') {
                return;
            }

            if (target.tagName === 'TEXTAREA' && !(event.ctrlKey || event.metaKey)) {
                return;
            }

            event.preventDefault();
            this.lanjut();
        },

        ubahPersetujuan() {
            this.ditolak = false;
            this.pindah(konfigurasi.persetujuan);
        },

        async kirim() {
            if (this.mengirim) {
                return;
            }

            this.mengirim = true;
            const tampil = {};
            this.urutan.forEach((kunci) => {
                tampil[kunci] = this.jawaban[kunci] ?? null;

                if (this.jawaban[kunci + '_lainnya'] !== undefined) {
                    tampil[kunci + '_lainnya'] = this.jawaban[kunci + '_lainnya'];
                }
            });

            try {
                const hasil = await this.$wire.kirim(tampil, this.$refs.situs.value);

                if (hasil && hasil.ok) {
                    // Livewire merender ulang halaman menjadi halaman terima kasih.
                    this.hapusSimpanan();

                    return;
                }

                this.galat = (hasil && hasil.galat) || { _: 'Jawaban belum terkirim. Coba lagi.' };
                const pertama = this.urutan.find((kunci) => this.galat[kunci]);

                if (pertama !== undefined) {
                    this.pindah(pertama);
                }
            } catch (galat) {
                this.galat = { _: 'Jawaban belum terkirim. Periksa koneksi, lalu tekan Kirim jawaban lagi.' };
            } finally {
                this.mengirim = false;
            }
        },
    };
};
