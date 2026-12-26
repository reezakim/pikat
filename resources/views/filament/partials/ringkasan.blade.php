@php
    use App\Support\Waktu;

    // Yang ditolak saat disetujui sebagian tidak ikut diserahkan, jadi hanya disebut sebagai selisih.
    $items = $items->whereIn('id', $borrowing->grantedItems()->pluck('id'));
@endphp

<div class="pikat-orang">
    <img class="pikat-foto" src="{{ filament()->getUserAvatarUrl($borrowing->user) }}" alt="Foto {{ $borrowing->user->name }}">
    <div>
        <strong>{{ $borrowing->user->name }}</strong>
        <span class="pikat-baris pikat-bantu">{{ $borrowing->user->class_name ?? 'Kelas belum diisi' }}</span>
    </div>
</div>

<dl class="pikat-ringkasan">
    <div>
        <dt>Barang</dt>
        <dd>
            {{-- Selama belum ada unit, satu baris per kelompok dengan jumlahnya. --}}
            @foreach ($items->groupBy(fn ($item) => $item->asset_id === null ? $item->groupKey() : "unit:{$item->id}") as $sama)
                @php($item = $sama->first())
                <span class="pikat-baris">{{ $sama->count() > 1 ? $sama->count().' x ' : '' }}{{ $item->staffName() }}@if ($item->isRequest()), {{ $item->quantityDetail() }}@endif

                    @if ($item->asset)
                        <span class="pikat-nomor">{{ $item->asset->inventory_number }}</span>
                    @endif
                    @if ($item->cutoffLabel())
                        <x-filament::badge color="warning" icon="heroicon-m-clock">{{ $item->cutoffLabel() }}</x-filament::badge>
                    @endif
                </span>
            @endforeach
        </dd>
    </div>
    @if ($borrowing->shortages() !== [])
        <div><dt>Jumlah</dt><dd>{{ implode('; ', $borrowing->shortages()) }}</dd></div>
    @endif
    <div><dt>Tujuan</dt><dd>{{ $borrowing->purpose }}</dd></div>
    @unless ($borrowing->isRequest())
        <div><dt>{{ $borrowing->approved_due_at ? __('peminjaman.waktu_kembali') : __('peminjaman.waktu_kembali_diminta') }}</dt><dd>{{ Waktu::tampil($borrowing->dueAt()) }}</dd></div>
    @endunless
</dl>
