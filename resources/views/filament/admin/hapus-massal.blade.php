<div class="pikat-pinjaman">
    <p><strong>{{ count($deletable) }} bisa dihapus, {{ count($held) }} ditahan.</strong></p>

    @if ($deletable !== [])
        <p class="pikat-bahaya">Dihapus permanen dan tidak bisa dikembalikan.@if ($stok) Semua catatan stok awal, penambahan, dan koreksinya ikut terhapus.@endif</p>
        <div class="pikat-daftar-hapus">
            @foreach ($deletable as $nama)
                <span class="pikat-baris">{{ $nama }}</span>
            @endforeach
        </div>
    @endif

    @if ($held !== [])
        <p>Ditahan dan tidak dihapus:</p>
        <div class="pikat-daftar-hapus">
            @foreach ($held as $baris)
                <span class="pikat-baris">{{ $baris['name'] }} <span class="pikat-kecil">({{ $baris['reason'] }})</span></span>
            @endforeach
        </div>
    @endif
</div>
