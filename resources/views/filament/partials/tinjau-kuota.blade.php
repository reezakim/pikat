{{-- Kepala kanan kartu barang di modal Tinjau pengajuan: 1 badge kuota ringkas (live 0ms via Alpine $get). --}}
@php
    $statusAwal = $dilewati ? 'dilewati' : ($dipilih >= $diminta ? 'lengkap' : 'kurang');
    $kurangAwal = max(0, $diminta - $dipilih);
    $teksStatusAwal = $dilewati ? 'Dilewati' : ($dipilih >= $diminta ? 'Lengkap' : "Kurang {$kurangAwal}");
@endphp

<div
    class="pikat-tinjau-kuota"
    x-data="{
        field: @js($field),
        skip: @js($skip),
        diminta: {{ (int) $diminta }},
        get dilewati() { return Boolean($get(this.skip)); },
        get dipilih() { return this.dilewati ? 0 : (($get(this.field) ?? []).length); },
        get kurang() { return this.dilewati ? 0 : Math.max(0, this.diminta - this.dipilih); },
        get status() { return this.dilewati ? 'dilewati' : (this.dipilih >= this.diminta ? 'lengkap' : 'kurang'); },
        get labelStatus() { return this.dilewati ? 'Dilewati' : (this.dipilih >= this.diminta ? 'Lengkap' : `Kurang ${this.kurang}`); },
    }"
    data-status="{{ $statusAwal }}"
    x-bind:data-status="status"
    aria-live="polite"
>
    {{-- Konteks pembaca layar agar status alokasi terbaca utuh tanpa bergantung pada visual saja. --}}
    <span class="fi-sr-only">Dipilih <span x-text="dipilih">{{ $dipilih }}</span> dari {{ $diminta }} yang diminta</span>

    <span
        @class([
            'pikat-tinjau-lencana',
            'is-lengkap' => $statusAwal === 'lengkap',
            'is-kurang' => $statusAwal === 'kurang',
            'is-dilewati' => $statusAwal === 'dilewati',
        ])
        x-bind:class="{
            'is-lengkap': status === 'lengkap',
            'is-kurang': status === 'kurang',
            'is-dilewati': status === 'dilewati',
        }"
    >
        <span class="pikat-tinjau-ikon-wrap" x-show="status === 'lengkap'" @if ($statusAwal !== 'lengkap') style="display: none;" @endif aria-hidden="true">
            <x-filament::icon icon="heroicon-m-check-circle" class="pikat-ikon" />
        </span>
        <span class="pikat-tinjau-ikon-wrap" x-show="status === 'kurang'" @if ($statusAwal !== 'kurang') style="display: none;" @endif aria-hidden="true">
            <x-filament::icon icon="heroicon-m-exclamation-circle" class="pikat-ikon" />
        </span>
        <span class="pikat-tinjau-ikon-wrap" x-show="status === 'dilewati'" @if ($statusAwal !== 'dilewati') style="display: none;" @endif aria-hidden="true">
            <x-filament::icon icon="heroicon-m-no-symbol" class="pikat-ikon" />
        </span>

        <strong
            class="pikat-tinjau-angka pikat-nomor"
            x-show="! dilewati"
            @if ($dilewati) style="display: none;" @endif
            x-text="`${dipilih} / ${diminta}`"
        >{{ $dipilih }} / {{ $diminta }}</strong>
        <span
            class="pikat-tinjau-pisah"
            aria-hidden="true"
            x-show="! dilewati"
            @if ($dilewati) style="display: none;" @endif
        >&middot;</span>
        <span class="pikat-tinjau-status-teks" x-text="labelStatus">{{ $teksStatusAwal }}</span>
    </span>
</div>
