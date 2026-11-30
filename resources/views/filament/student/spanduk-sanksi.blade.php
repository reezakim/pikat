@if ($sanksi !== null)
    <div class="pikat-spanduk is-{{ $sanksi->jenis }}" role="alert" wire:key="sanksi-{{ $sanksi->jenis }}-{{ $sanksi->sampai?->getTimestamp() }}">
        <x-filament::icon :icon="$sanksi->jenis === 'menunggu' ? 'heroicon-o-clock' : 'heroicon-o-exclamation-triangle'" class="pikat-ikon" />
        <div>
            <p>{{ $sanksi->pesan }}</p>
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
        </div>
    </div>
@endif
