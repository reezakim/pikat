{{-- $kartu, $jumlah, dan $batas (jumlah terbanyak yang bisa dipilih). Dipakai di kartu Katalog, keranjang sticky, dan jendela ajukan.
    Memakai aria-disabled, bukan disabled: tombol yang dimatikan kehilangan fokus papan ketik. Batasnya dijaga server. --}}
@php
    $varian = $varian ?? 'ringkas';
    $terblokir = (bool) ($terblokir ?? false);
    $sisaSlot = (int) ($sisaSlot ?? \App\Support\Keranjang::MAKS_BARANG);
    $penandaPinjam = $penandaPinjam ?? null;
@endphp
<div
    @class(['pikat-jumlah', 'is-kartu' => $varian === 'kartu', 'is-terisi' => $jumlah > 0])
    role="group"
    aria-label="Jumlah {{ $kartu->nama }}"
    data-server-qty="{{ $jumlah }}"
    data-server-batas="{{ $batas }}"
    data-server-sisa-slot="{{ $sisaSlot }}"
    data-server-blokir="{{ $terblokir ? '1' : '0' }}"
    x-data="{
        qty: {{ $jumlah }},
        batas: {{ $batas }},
        sisaSlot: {{ $sisaSlot }},
        blokir: {{ $terblokir ? 'true' : 'false' }},
        pending: 0,
        obs: null,
        init() {
            this.obs = new MutationObserver(() => this.sync());
            this.obs.observe(this.$root, {
                attributes: true,
                attributeFilter: ['data-server-qty', 'data-server-batas', 'data-server-sisa-slot', 'data-server-blokir'],
            });
        },
        destroy() {
            this.obs?.disconnect();
        },
        sync() {
            if (this.pending > 0) return;
            this.qty = Number(this.$root.dataset.serverQty ?? 0);
            this.batas = Number(this.$root.dataset.serverBatas ?? 0);
            this.sisaSlot = Number(this.$root.dataset.serverSisaSlot ?? 20);
            this.blokir = this.$root.dataset.serverBlokir === '1';
        },
        tambah() {
            if (this.qty >= this.batas) return;
            const serverQty = Number(this.$root.dataset.serverQty ?? 0);
            const penuh = (this.qty - serverQty) >= this.sisaSlot;
            if (! this.blokir && ! penuh) {
                this.qty++;
            }
            this.pending++;
            $wire.tambah({{ $kartu->id() }}).finally(() => {
                this.pending = Math.max(0, this.pending - 1);
                this.$nextTick(() => this.sync());
            });
        },
        kurang() {
            if (this.qty <= 0) return;
            this.qty--;
            this.pending++;
            $wire.kurang({{ $kartu->id() }}).finally(() => {
                this.pending = Math.max(0, this.pending - 1);
                this.$nextTick(() => this.sync());
            });
        },
    }"
    :class="{ 'is-terisi': qty > 0 }"
>
    <button
        type="button"
        @click="kurang()"
        :aria-disabled="qty <= 0 ? 'true' : 'false'"
        aria-disabled="{{ $jumlah <= 0 ? 'true' : 'false' }}"
        aria-label="Kurangi {{ $kartu->nama }}"
    >
        <x-filament::icon icon="heroicon-m-minus" class="pikat-ikon" />
    </button>
    <span aria-live="polite" class="pikat-nomor" x-text="{{ $varian === 'kartu' ? 'qty' : "qty + ' unit'" }}">{{ $varian === 'kartu' ? $jumlah : "{$jumlah} unit" }}</span>
    <button
        type="button"
        @click="tambah()"
        :aria-disabled="qty >= batas ? 'true' : 'false'"
        aria-disabled="{{ $jumlah >= $batas ? 'true' : 'false' }}" aria-label="Tambah {{ $kartu->nama }}"
        @if ($penandaPinjam) data-tour="{{ $penandaPinjam }}" @endif
    >
        <x-filament::icon icon="heroicon-m-plus" class="pikat-ikon" />
    </button>
</div>
