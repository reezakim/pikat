{{-- Unit yang akan diserahkan, satu baris per jenis dengan nomor yang diringkas. --}}
@php($pinjaman = $getRecord())
<div class="pikat-daftar-unit">
    <p>Unit yang diserahkan</p>
    <ul>
        @foreach ($pinjaman->itemLines() as $baris)
            @continue($baris['unit'] === 0)
            <li><span>{{ $baris['jumlah'] }} {{ $baris['nama'] }}</span> <span class="pikat-nomor">{{ \App\Support\Ringkas::nomor($baris['items']->pluck('asset.inventory_number')) }}</span></li>
        @endforeach
    </ul>
</div>
