@php
    $detik = (int) ($konfirmasiAtm['auto_logout_detik'] ?? 0);
    $minta = ($konfirmasiAtm['jenis'] ?? 'pinjam') === 'minta';
@endphp

<section
    class="pikat-atm-wrap"
    aria-labelledby="pikat-atm-judul"
    x-data="{
        total: {{ $detik }},
        sisa: {{ $detik }},
        dijeda: false,
        selesai: false,
        keluarBerjalan: false,
        sisaMs: {{ $detik * 1000 }},
        terakhir: Date.now(),
        detak: null,
        umumkan: '',
        init() {
            this.$nextTick(() => this.$refs.judulAtm?.focus());
            if (this.total > 0) {
                this.mulai();
            }
        },
        mulai() {
            this.terakhir = Date.now();
            this.detak = setInterval(() => {
                if (this.dijeda || this.selesai) return;
                const kini = Date.now();
                this.sisaMs = Math.max(0, this.sisaMs - (kini - this.terakhir));
                this.terakhir = kini;
                const baru = Math.ceil(this.sisaMs / 1000);
                if (baru !== this.sisa) {
                    this.sisa = baru;
                    if ([10, 5, 3, 2, 1].includes(baru)) {
                        this.umumkan = 'Sisa ' + baru + ' detik sebelum keluar.';
                    }
                }
                if (this.sisaMs <= 0) {
                    this.keluar();
                }
            }, 150);
        },
        berhenti() {
            this.selesai = true;
            if (this.detak) {
                clearInterval(this.detak);
                this.detak = null;
            }
        },
        ubahJeda() {
            if (this.selesai) return;
            this.dijeda = ! this.dijeda;
            if (! this.dijeda) {
                this.terakhir = Date.now();
            }
        },
        keluar() {
            if (this.keluarBerjalan) return;
            this.keluarBerjalan = true;
            this.berhenti();
            $wire.keluarKiosk().catch(() => {
                this.$refs.formKeluarFallback?.submit();
            });
        },
        destroy() {
            this.berhenti();
        },
    }"
    @keydown.escape.window="berhenti(); $wire.tutupKonfirmasiAtm()"
>
    <div class="pikat-atm" role="region" aria-label="Konfirmasi pengajuan terkirim">
        <div class="pikat-atm-ringkasan">
            <div class="pikat-atm-kepala">
                <p class="pikat-atm-status">
                    <span class="pikat-atm-centang" aria-hidden="true">
                        <x-filament::icon icon="heroicon-m-check" class="pikat-ikon" />
                    </span>
                    <span>Pengajuan Terkirim</span>
                </p>
                <p class="pikat-nomor pikat-atm-kode" aria-label="Kode peminjaman {{ $konfirmasiAtm['kode'] }}">
                    {{ $konfirmasiAtm['kode'] }}
                </p>
            </div>

            <dl class="pikat-atm-detail">
                <div>
                    <dt>Ringkasan</dt>
                    <dd>{{ $konfirmasiAtm['ringkasan_jumlah'] }}</dd>
                </div>
                @if (! empty($konfirmasiAtm['waktu_kembali']))
                    <div>
                        <dt>{{ __('peminjaman.waktu_kembali') }}</dt>
                        <dd>{{ $konfirmasiAtm['waktu_kembali'] }}</dd>
                    </div>
                @endif
            </dl>

            @if (! empty($konfirmasiAtm['daftar_barang']))
                <ul class="pikat-atm-barang">
                    @foreach ($konfirmasiAtm['daftar_barang'] as $baris)
                        <li>
                            <span>{{ $baris['nama'] }}</span>
                            <span class="pikat-nomor">{{ $baris['jumlah'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <p class="pikat-atm-arahan">
                Silakan menuju meja Toolman. Konfirmasikan nama dan kode peminjaman Anda ke Toolman.
            </p>
        </div>

        <div class="pikat-atm-tanya">
            <h1 id="pikat-atm-judul" x-ref="judulAtm" tabindex="-1">
                {{ $minta ? 'Sudah selesai meminta bahan?' : 'Sudah selesai meminjam?' }}
            </h1>
            <p>Keluar dari akun jika sudah selesai menggunakan PC bersama agar akun tetap aman.</p>
        </div>

        <div class="pikat-atm-aksi">
            <button
                type="button"
                class="pikat-atm-btn-primer"
                @click="keluar()"
                :disabled="keluarBerjalan"
            >
                <x-filament::icon icon="heroicon-o-arrow-right-start-on-rectangle" class="pikat-ikon" />
                <span x-text="keluarBerjalan ? 'Mengeluarkan akun...' : 'Selesai & Keluar Akun'">Selesai &amp; Keluar Akun</span>
            </button>

            <button
                type="button"
                class="pikat-atm-btn-sekunder"
                @click="berhenti(); $wire.lanjutkanSesi()"
            >
                Masih ada keperluan lain
            </button>

            <button
                type="button"
                class="pikat-atm-btn-tautan"
                @click="berhenti(); $wire.tutupKonfirmasiAtm()"
            >
                Kembali ke Katalog
            </button>
        </div>

        @if ($detik > 0)
            <div class="pikat-atm-timer">
                <div class="pikat-atm-timer-atas">
                    <p id="pikat-atm-timer-label">
                        <x-filament::icon icon="heroicon-o-clock" class="pikat-ikon" />
                        <span>
                            Otomatis keluar dalam <strong class="pikat-nomor" x-text="sisa">{{ $detik }}</strong> detik untuk keamanan akun
                        </span>
                    </p>
                    <button
                        type="button"
                        class="pikat-atm-jeda"
                        @click="ubahJeda()"
                        :aria-pressed="dijeda ? 'true' : 'false'"
                        x-text="dijeda ? 'Lanjutkan' : 'Jeda'"
                    >
                        Jeda
                    </button>
                </div>
                <progress
                    class="pikat-atm-progress"
                    aria-labelledby="pikat-atm-timer-label"
                    :aria-valuetext="sisa + ' detik tersisa dari ' + total + ' detik'"
                    max="{{ $detik }}"
                    :value="sisa"
                    value="{{ $detik }}"
                ></progress>
                <span class="fi-sr-only" aria-live="polite" x-text="umumkan"></span>
            </div>
        @endif

        <form method="post" action="{{ filament()->getLogoutUrl() }}" x-ref="formKeluarFallback" hidden>
            @csrf
        </form>
    </div>
</section>
