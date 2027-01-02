{{-- Kepala kiri kartu barang di modal Tinjau pengajuan: thumbnail 36x36, nama barang tebal, dan 1 baris proyeksi sisa stok live. --}}
@php
    $sisaAwal = max(0, $siap - $dipilih);
    $nadaAwal = match (true) {
        $dipilih === 0 => 'netral',
        $sisaAwal === 0 => 'habis',
        $sisaAwal <= 2 => 'menipis',
        default => 'aman',
    };
    $teksAwal = $dipilih === 0
        ? "{$siap} unit siap"
        : "{$siap} siap → sisa {$sisaAwal} unit";
@endphp
<span class="pikat-tinjau-kepala">
    <img class="pikat-thumb" src="{{ $thumb }}" alt="" width="36" height="36" loading="lazy">
    <span class="pikat-tinjau-identitas">
        <span class="pikat-tinjau-nama">{{ $judul }}</span>
        <span class="pikat-tinjau-meta">
            <span
                @class([
                    'pikat-tinjau-proyeksi',
                    'is-menipis' => $nadaAwal === 'menipis',
                    'is-habis' => $nadaAwal === 'habis',
                    'is-aktif' => $dipilih > 0,
                ])
                x-data="{
                    field: @js($field),
                    skip: @js($skip),
                    siap: {{ (int) $siap }},
                    get dipilih() { return Boolean($get(this.skip)) ? 0 : (($get(this.field) ?? []).length); },
                    get sisa() { return Math.max(0, this.siap - this.dipilih); },
                    get teks() { return this.dipilih === 0 ? `${this.siap} unit siap` : `${this.siap} siap → sisa ${this.sisa} unit`; },
                }"
                x-bind:class="{
                    'is-aktif': dipilih > 0,
                    'is-menipis': dipilih > 0 && sisa > 0 && sisa <= 2,
                    'is-habis': dipilih > 0 && sisa === 0,
                }"
                x-text="teks"
            >{{ $teksAwal }}</span>
            @if ($batasJam !== null)
                <x-filament::badge color="warning" icon="heroicon-m-clock">{{ $batasJam }}</x-filament::badge>
            @endif
        </span>
    </span>
</span>
