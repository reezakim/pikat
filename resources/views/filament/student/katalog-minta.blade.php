<ul class="pikat-kartu-daftar">
    @foreach ($barang as $item)
        @php
            $tersedia = $item->availableStock();
            $dipilih = isset($keranjangMinta[$item->id]);
            $ambang = max(1, (int) ($item->low_stock_threshold ?? 5));
            $statusStok = match (true) {
                $tersedia === 0 => 'is-habis',
                $tersedia <= $ambang => 'is-menipis',
                default => 'is-aman',
            };
            $persen = match ($statusStok) {
                'is-habis' => 12,
                'is-menipis' => max(18, min(55, (int) round(($tersedia / max(1, $ambang * 2)) * 100))),
                default => 100,
            };
        @endphp
        <li @class(['pikat-kartu', 'is-habis' => $tersedia === 0, 'is-dipilih' => $dipilih]) wire:key="minta-{{ $item->id }}">
            <div class="pikat-kartu-media">
                <img
                    class="pikat-foto-kartu"
                    src="{{ \App\Filament\Support\FotoBarang::url($item->coverPhoto, $item) }}"
                    alt="{{ $item->name }}"
                    width="160" height="120"
                    loading="lazy"
                >
            </div>

            <div class="pikat-kartu-isi">
                <h2>{{ $item->name }}</h2>
                <p class="pikat-spek">{{ collect([$item->manufacturer?->name, $item->specification])->filter()->implode(', ') }}</p>

                <div class="pikat-stok">
                    @if ($tersedia > 0)
                        <p @class(['pikat-ada', $statusStok])>Tersedia {{ $item->stockBalance->label($tersedia) }}</p>
                    @else
                        <p class="pikat-ada is-habis">Habis ({{ $item->stockBalance->label(0) }})</p>
                    @endif
                    <div class="pikat-stok-bar" aria-hidden="true">
                        <span @class(['pikat-stok-isi', $statusStok]) style="width: {{ $persen }}%"></span>
                    </div>
                </div>
            </div>

            <div
                class="pikat-kartu-bawah"
                data-server-terpilih="{{ $dipilih ? '1' : '0' }}"
                data-server-blokir="{{ $sanksi !== null ? '1' : '0' }}"
                x-data="{
                    terpilih: {{ $dipilih ? 'true' : 'false' }},
                    blokir: {{ $sanksi !== null ? 'true' : 'false' }},
                    pending: 0,
                    obs: null,
                    init() {
                        this.obs = new MutationObserver(() => this.sync());
                        this.obs.observe(this.$root, { attributes: true, attributeFilter: ['data-server-terpilih', 'data-server-blokir'] });
                    },
                    destroy() { this.obs?.disconnect(); },
                    sync() {
                        if (this.pending > 0) return;
                        this.terpilih = this.$root.dataset.serverTerpilih === '1';
                        this.blokir = this.$root.dataset.serverBlokir === '1';
                    },
                    ubah() {
                        const aksi = this.terpilih ? 'hapusMinta' : 'tambahMinta';
                        if (aksi === 'hapusMinta' || ! this.blokir) {
                            this.terpilih = ! this.terpilih;
                        }
                        this.pending++;
                        $wire[aksi]({{ $item->id }}).finally(() => {
                            this.pending = Math.max(0, this.pending - 1);
                            this.$nextTick(() => this.sync());
                        });
                    },
                }"
            >
                @if ($tersedia > 0 || $dipilih)
                    <button
                        type="button"
                        @click="ubah()"
                        :class="terpilih ? 'pikat-minta-btn is-terpilih' : 'pikat-minta-btn'"
                        class="{{ $dipilih ? 'pikat-minta-btn is-terpilih' : 'pikat-minta-btn' }}"
                        :aria-pressed="terpilih ? 'true' : 'false'"
                        aria-pressed="{{ $dipilih ? 'true' : 'false' }}"
                        @if (! $dipilih && $tersedia > 0 && ($penandaMinta = \App\Filament\Support\TurDemo::nilai('aksi-minta'))) data-tour="{{ $penandaMinta }}" @endif
                    >
                        <span x-show="! terpilih">Minta</span>
                        <span x-show="terpilih" x-cloak>Batal minta</span>
                    </button>
                @else
                    <p class="pikat-kartu-status is-habis">Stok habis saat ini.</p>
                @endif
            </div>

            <details class="pikat-rincian" wire:ignore.self>
                <summary aria-label="Rincian {{ $item->name }}">Rincian</summary>
                <p>{{ $item->category->name }}</p>
                @if (filled($item->specification))
                    <p>{{ $item->specification }}</p>
                @endif
                @if ($item->max_per_request !== null)
                    <p>Maksimal {{ $item->stockBalance->label($item->max_per_request) }} per permintaan</p>
                @endif
            </details>
        </li>
    @endforeach
</ul>
