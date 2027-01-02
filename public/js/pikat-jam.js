/* Pengatur waktu kembali (App\Filament\Support\PilihJam). Semua angka adalah jam dinding WIB dalam milidetik. */
(() => {
    if (window.__pikatJamTerdaftar) {
        return;
    }
    window.__pikatJamTerdaftar = true;

    const daftar = () => {
        const MENIT = 60000;
        const HARI = 86400000;
        const HARI_SINGKAT = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
        const dua = (angka) => String(angka).padStart(2, '0');
        const naik = (waktu, menit) => Math.ceil(waktu / (menit * MENIT)) * menit * MENIT;
        const awalHari = (waktu) => Math.floor(waktu / HARI) * HARI;

        window.Alpine.data('pikatJam', ({ nilai, sekarang, dari: tenggat, lama }) => {
            // Tenggat tersimpan sampai detik, sedangkan isiannya sampai menit.
            const dari = tenggat === null ? null : Math.floor(tenggat / MENIT) * MENIT;

            return {
                nilai,
                lama,
                menitTerpilih: null,
                jamDipilih: null,
                kini: sekarang,

                init() {
                    const selisih = sekarang - Date.now();
                    const detak = setInterval(() => { this.kini = Date.now() + selisih; }, 15000);
                    this.berhenti = () => clearInterval(detak);
                },
                destroy() { this.berhenti?.(); },

                get waktu() {
                    const cocok = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d)/.exec(this.nilai ?? '');

                    return cocok ? Date.UTC(cocok[1], cocok[2] - 1, cocok[3], cocok[4], cocok[5]) : null;
                },
                get ada() { return this.waktu !== null; },
                /* Tambah waktu dihitung dari waktu kembali lama selama belum lewat. Sesudahnya dari sekarang, sama dengan pinjaman baru. */
                get menambah() { return dari !== null && dari >= this.kini; },
                get dasar() { return this.menambah ? dari : naik(this.kini, 5); },
                get lewat() { return this.ada && (this.waktu <= this.kini || (dari !== null && this.waktu < dari)); },

                /* Hari yang sama: mulai sekarang, 8 jam ke depan. Hari lain: 06.00 sampai 18.00. */
                get hariLain() { return this.ada && ! this.lewat && awalHari(this.waktu) > awalHari(this.dasar) && this.waktu > this.dasar + 8 * 60 * MENIT; },
                get awal() { return this.hariLain ? Math.min(awalHari(this.waktu) + 6 * 60 * MENIT, this.waktu) : this.dasar; },
                get akhir() { return Math.max(this.hariLain ? awalHari(this.waktu) + 18 * 60 * MENIT : this.dasar + 8 * 60 * MENIT, this.waktu ?? 0); },
                get persen() { return this.ada ? Math.min(100, Math.max(0, (this.waktu - this.awal) / (this.akhir - this.awal) * 100)) : 0; },

                get jam() { return this.ada ? this.format(this.waktu) : '--.--'; },
                get ujungAwal() { return this.hariLain ? this.format(this.awal) : (this.menambah ? `Semula ${this.format(dari)}` : `Sekarang ${this.format(this.kini)}`); },
                get tanggal() { return this.tulis(this.ada ? this.waktu : this.kini).slice(0, 10); },
                get hariIni() { return this.tulis(this.kini).slice(0, 10); },
                get keterangan() {
                    if (! this.ada) return 'pilih lama pinjam atau geser';
                    if (this.lewat) return `${this.hari(this.waktu)}, sudah lewat`;
                    if (this.waktu === dari) return 'belum ditambah';
                    const lama = this.durasi(this.waktu - this.dasar);

                    return `${this.hari(this.waktu)}, ${this.menambah ? `tambah ${lama}` : `${lama} lagi`}`;
                },

                format(waktu) { const d = new Date(waktu); return `${dua(d.getUTCHours())}.${dua(d.getUTCMinutes())}`; },
                tulis(waktu) { return `${new Date(waktu).toISOString().slice(0, 16).replace('T', ' ')}:00`; },
                hari(waktu) {
                    const beda = (awalHari(waktu) - awalHari(this.kini)) / HARI;
                    const d = new Date(waktu);

                    return { 0: 'hari ini', 1: 'besok' }[beda] ?? `${HARI_SINGKAT[d.getUTCDay()]}, ${d.getUTCDate()} ${BULAN[d.getUTCMonth()]}`;
                },
                durasi(selisih) {
                    const menit = Math.round(selisih / MENIT);
                    const bagian = [[Math.floor(menit / 1440), 'hari'], [Math.floor(menit % 1440 / 60), 'jam'], [menit % 60, 'menit']].filter(([n]) => n > 0);

                    return bagian.length ? bagian.map(([n, satuan]) => `${n} ${satuan}`).join(' ') : 'kurang dari 5 menit';
                },

                terpilih(menit) { return this.menitTerpilih === menit; },
                atur(waktu, menit = null) { this.nilai = this.tulis(waktu); this.menitTerpilih = menit; this.jamDipilih = null; },
                pilihLama(menit) { this.atur(this.dasar + menit * MENIT, menit); },
                geser(menit) {
                    const mulai = this.ada && ! this.lewat ? this.waktu : this.dasar;
                    const langkah = 15 * MENIT;
                    const tujuan = menit > 0 ? (Math.floor(mulai / langkah) + 1) * langkah : (Math.ceil(mulai / langkah) - 1) * langkah;
                    this.atur(Math.max(this.dasar, tujuan));
                },
                /* Dipanggil tiap angka diketik, jadi tanggal yang belum lengkap atau sudah lampau dilewati. Jam pilihannya disimpan
                   sendiri: tanggal yang hanya terlewati saat mengetik tidak boleh menggesernya. */
                pilihTanggal(tanggal) {
                    if (! /^\d{4}-\d\d-\d\d$/.test(tanggal) || tanggal < this.hariIni) return;
                    const mulai = this.ada && ! this.lewat ? this.waktu : this.dasar;
                    const jam = this.jamDipilih ?? mulai - awalHari(mulai);
                    this.atur(Math.max(this.dasar, Date.parse(`${tanggal}T00:00:00Z`) + jam));
                    this.jamDipilih = jam;
                },
            };
        });
    };

    if (window.Alpine?.data) {
        daftar();
    } else {
        document.addEventListener('alpine:init', daftar, { once: true });
    }
})();
