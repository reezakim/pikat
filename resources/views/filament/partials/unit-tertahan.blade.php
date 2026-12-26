{{-- Unit satu kelompok yang tidak bisa dipinjamkan, dikelompokkan menurut alasannya. Hanya untuk dibaca. --}}
<details class="pikat-rincian" wire:ignore.self>
    <summary>Tidak bisa dipinjamkan ({{ $jumlah }})</summary>
    <ul>
        @foreach ($alasan as $sebab => $unit)
            <li><strong>{{ $sebab }} ({{ $unit['jumlah'] }})</strong>: <span class="pikat-nomor">{{ $unit['nomor'] }}</span></li>
        @endforeach
    </ul>
</details>
