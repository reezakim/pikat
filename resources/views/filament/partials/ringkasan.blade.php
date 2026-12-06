@php
    use App\Support\Waktu;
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
            @foreach ($items as $item)
                <span class="pikat-baris">{{ $item->catalogItem->name }}@if ($item->isRequest()), {{ $item->quantityDetail() }}@endif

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
    <div><dt>Tujuan</dt><dd>{{ $borrowing->purpose }}</dd></div>
    @unless ($borrowing->isRequest())
        <div><dt>{{ $borrowing->approved_due_at ? __('peminjaman.waktu_kembali') : __('peminjaman.waktu_kembali_diminta') }}</dt><dd>{{ Waktu::tampil($borrowing->dueAt()) }}</dd></div>
    @endunless
</dl>
