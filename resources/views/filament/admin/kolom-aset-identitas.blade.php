@php
    $record = $getRecord();
    $nama = \App\Support\Ringkas::nama($record->catalogItem);
    $lengkap = \App\Support\Ringkas::lengkap($record->catalogItem);
    $foto = \App\Filament\Support\FotoBarang::url($record->displayPhoto(), $record->catalogItem);
@endphp

<div class="pikat-aset-identitas">
    <img class="pikat-thumb" src="{{ $foto }}" alt="" width="36" height="36" loading="lazy">
    <div class="pikat-aset-identitas-teks">
        <strong class="pikat-aset-nama" title="{{ $lengkap }}">{{ $nama }}</strong>
        <span class="pikat-nomor pikat-aset-kode">{{ $record->inventory_number }}</span>
    </div>
</div>
