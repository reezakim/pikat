@php
    $detik = (int) ($konfirmasiAtm['auto_logout_detik'] ?? 0);
    $minta = ($konfirmasiAtm['jenis'] ?? 'pinjam') === 'minta';
    $strukAktif = (bool) config('pikat.kiosk_struk_aktif', false);
    $urlStruk = $strukAktif ? (string) ($konfirmasiAtm['url_struk'] ?? '') : '';
    $autoPrint = $strukAktif && $urlStruk !== '' && (bool) ($konfirmasiAtm['auto_print'] ?? false);
@endphp

<section
    class="pikat-atm-wrap"
    aria-labelledby="pikat-atm-judul"
    x-data="{
        total: {{ $detik }},
        sisa: {{ $detik }},
        dijeda: false,
        sedangCetak: false,
        autoPrint: @js($autoPrint),
        autoSudahDicetak: false,
        urlStruk: @js($urlStruk),
        selesai: false,
        keluarBerjalan: false,
        sisaMs: {{ $detik * 1000 }},
        terakhir: Date.now(),
        detak: null,
        pengamanCetak: null,
        penanganPesan: null,
        penanganSebelumCetak: null,
        penanganSesudahCetak: null,
        umumkan: '',
        init() {
            this.$nextTick(() => this.$refs.judulAtm?.focus());
            this.penanganSebelumCetak = () => this.mulaiCetak();
            this.penanganSesudahCetak = () => this.selesaiCetak();
            this.penanganPesan = (event) => {
                if (event.origin !== window.location.origin) return;
                if (event.data?.type === 'pikat-struk-cetak-mulai') this.mulaiCetak();
                if (event.data?.type === 'pikat-struk-cetak-selesai') this.selesaiCetak();
            };
            window.addEventListener('beforeprint', this.penanganSebelumCetak);
            window.addEventListener('afterprint', this.penanganSesudahCetak);
            window.addEventListener('message', this.penanganPesan);

            if (this.total > 0) {
                this.mulai();
            }

            if (this.autoPrint && this.urlStruk && ! this.autoSudahDicetak) {
                this.autoSudahDicetak = true;
                this.$nextTick(() => this.cetakStruk());
            }
        },
        mulai() {
            this.terakhir = Date.now();
            this.detak = setInterval(() => {
                if (this.dijeda || this.sedangCetak || this.selesai) return;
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
        mulaiCetak() {
            if (this.selesai) return;
            this.sedangCetak = true;
            this.umumkan = 'Menyiapkan cetak struk. Hitung mundur dijeda sementara.';
            if (this.pengamanCetak) clearTimeout(this.pengamanCetak);
            this.pengamanCetak = setTimeout(() => this.selesaiCetak(), 20000);
        },
        selesaiCetak() {
            if (this.pengamanCetak) {
                clearTimeout(this.pengamanCetak);
                this.pengamanCetak = null;
            }
            if (! this.sedangCetak) return;
            this.sedangCetak = false;
            this.terakhir = Date.now();
        },
        cetakStruk() {
            if (! this.urlStruk || this.keluarBerjalan) return;
            this.mulaiCetak();
            const frame = this.$refs.frameCetakStruk;
            if (! frame) {
                window.open(this.urlStruk, '_blank', 'noopener');
                this.selesaiCetak();
                return;
            }
            const pemisah = this.urlStruk.includes('?') ? '&' : '?';
            frame.src = this.urlStruk + pemisah + 't=' + Date.now();
        },
        berhenti() {
            this.selesai = true;
            if (this.detak) {
                clearInterval(this.detak);
                this.detak = null;
            }
            if (this.pengamanCetak) {
                clearTimeout(this.pengamanCetak);
                this.pengamanCetak = null;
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
            if (this.penanganSebelumCetak) window.removeEventListener('beforeprint', this.penanganSebelumCetak);
            if (this.penanganSesudahCetak) window.removeEventListener('afterprint', this.penanganSesudahCetak);
            if (this.penanganPesan) window.removeEventListener('message', this.penanganPesan);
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
                @if ($urlStruk !== '')
                    Silakan menuju meja Toolman. Konfirmasikan nama dan kode peminjaman Anda ke Toolman, atau serahkan struk antrean untuk dipindai.
                @else
                    Silakan menuju meja Toolman. Konfirmasikan nama dan kode peminjaman Anda ke Toolman.
                @endif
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

            @if ($urlStruk !== '')
                <button
                    type="button"
                    class="pikat-atm-btn-cetak"
                    data-atm-cetak-struk
                    @click="cetakStruk()"
                    :disabled="keluarBerjalan"
                >
                    <x-filament::icon icon="heroicon-o-printer" class="pikat-ikon" aria-hidden="true" />
                    <span x-text="sedangCetak ? 'Menyiapkan cetak struk...' : 'Cetak struk'">Cetak struk</span>
                </button>
            @endif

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
                        <span x-show="! sedangCetak">
                            Otomatis keluar dalam <strong class="pikat-nomor" x-text="sisa">{{ $detik }}</strong> detik untuk keamanan akun
                        </span>
                        <span x-show="sedangCetak" x-cloak>
                            Hitung mundur dijeda selama proses cetak struk
                        </span>
                    </p>
                    <button
                        type="button"
                        class="pikat-atm-jeda"
                        @click="ubahJeda()"
                        :disabled="sedangCetak"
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

        @if ($urlStruk !== '')
            <iframe
                x-ref="frameCetakStruk"
                class="pikat-atm-iframe-cetak"
                title="Cetak struk antrean"
                aria-hidden="true"
                tabindex="-1"
            ></iframe>
        @endif

        <form method="post" action="{{ filament()->getLogoutUrl() }}" x-ref="formKeluarFallback" hidden>
            @csrf
        </form>
    </div>
</section>
