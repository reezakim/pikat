{{-- Unit tanpa daftar kelengkapan di Katalog, satu baris per jenis dengan nomor yang diringkas. $baris dari HandoverComponents. --}}
<div class="pikat-daftar-unit">
    <p>Unit yang diserahkan</p>
    <ul>
        @foreach ($baris as $satu)
            <li>
                <span>{{ $satu['jumlah'] }} {{ $satu['nama'] }}</span>
                <span class="pikat-nomor">{{ $satu['nomor'] }}</span>
                @if ($satu['belum_diisi'])
                    <x-filament::badge color="warning" icon="heroicon-m-exclamation-triangle">Kelengkapan jenis ini belum diisi</x-filament::badge>
                @else
                    <span class="pikat-kecil">Tanpa kelengkapan</span>
                @endif
            </li>
        @endforeach
    </ul>
</div>
