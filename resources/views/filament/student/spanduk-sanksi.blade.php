@if ($sanksi !== null)
    <section class="pikat-spanduk pikat-penahanan is-{{ $sanksi->jenis }}" role="alert" wire:key="sanksi-{{ $sanksi->jenis }}-{{ $sanksi->sampai?->getTimestamp() }}">
        <h2>
            <x-filament::icon :icon="$sanksi->jenis === 'menunggu' ? 'heroicon-o-clock' : 'heroicon-o-exclamation-triangle'" />
            <span>{{ $sanksi->judul }}</span>
        </h2>
        @if ($sanksi->kelengkapan !== [])
            @php([$tampil, $sisanya] = [array_slice($sanksi->kelengkapan, 0, 4), array_slice($sanksi->kelengkapan, 4)])
            @include('filament.student.bawa-ini', ['daftar' => $tampil])
            @if ($sisanya !== [])
                {{-- wire:ignore.self: lipatan yang dibuka siswa tidak ditutup oleh polling. --}}
                <details class="pikat-lipat" wire:key="bawa-lainnya" wire:ignore.self>
                    <summary><x-filament::icon icon="heroicon-m-chevron-down" class="pikat-ikon pikat-panah" /> Lihat {{ count($sisanya) }} lainnya</summary>
                    @include('filament.student.bawa-ini', ['daftar' => $sisanya])
                </details>
            @endif
        @endif
        <p @class(['pikat-kunci' => $sanksi->kelengkapan !== []])>
            @if ($sanksi->kelengkapan !== [])
                <x-filament::icon icon="heroicon-m-lock-closed" class="pikat-ikon" />
            @endif
            <span>{{ $sanksi->penjelasan }}</span>
        </p>
        @if ($sanksi->sampai !== null)
            {{-- Hanya tampilan. Mulai dari sisa detik server, jadi jam browser yang salah tidak berpengaruh. --}}
            <p
                x-data="{
                    sisa: {{ $sanksi->sisaDetik() }},
                    awal: Date.now(),
                    kini: Date.now(),
                    pewaktu: null,
                    init() {
                        this.pewaktu = setInterval(() => {
                            this.kini = Date.now()
                            if (this.detik() === 0) {
                                clearInterval(this.pewaktu)
                                $wire.$refresh()
                            }
                        }, 1000)
                    },
                    destroy() { clearInterval(this.pewaktu) },
                    detik() { return Math.max(0, this.sisa - Math.floor((this.kini - this.awal) / 1000)) },
                    teks() {
                        const d = this.detik()
                        return [Math.floor(d / 3600), Math.floor((d % 3600) / 60), d % 60].map((n) => String(n).padStart(2, '0')).join(':')
                    },
                }"
            >
                Sisa waktu <strong class="pikat-nomor" role="timer" x-text="teks()">{{ \App\Support\Waktu::hitungMundur($sanksi->sampai) }}</strong>
            </p>
        @endif
    </section>
@endif
