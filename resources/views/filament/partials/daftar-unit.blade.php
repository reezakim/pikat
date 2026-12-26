{{-- Unit tanpa daftar kelengkapan di Katalog, satu baris per jenis dengan nomor yang diringkas. $baris dari HandoverComponents. --}}
<div class="pikat-daftar-unit">
    <p>Unit yang diserahkan</p>
    <ul>
        @foreach ($baris as $satu)
            <li>
                <span>{{ $satu['jumlah'] }} {{ $satu['nama'] }}</span>
                <span class="pikat-nomor">{{ $satu['nomor'] }}</span>
                <span class="pikat-kecil">{{ $satu['kelengkapan'] }}</span>
            </li>
        @endforeach
    </ul>
</div>
