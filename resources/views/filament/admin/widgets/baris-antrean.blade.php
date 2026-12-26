{{--
    Satu baris antrean Meja Toolman, dipakai semua antrean. Isinya dari Antrean::baris().
    Tata letaknya mengikuti lebar kotak antrean (@container di pikat.css), bukan lebar layar.
--}}
@php
    $baris = $isi($getRecord());
    $barang = $baris['barang'] ?? [];
    $sisa = count($barang) - 3;
@endphp

<div class="pikat-antre">
    <img @class(['pikat-antre-foto', 'is-kotak' => $baris['kotak'] ?? false]) src="{{ $baris['foto'] }}" alt="" loading="lazy">

    <div class="pikat-antre-siapa">
        <strong>{{ $baris['judul'] }}</strong>
        @if (filled($baris['bawah'] ?? null))
            <span>{{ $baris['bawah'] }}</span>
        @endif
        @if (filled($baris['nomor'] ?? null))
            <span class="pikat-nomor">{{ $baris['nomor'] }}</span>
        @endif
    </div>

    <div class="pikat-antre-isi">
        @if ($barang !== [])
            <ul>
                @foreach (array_slice($barang, 0, 3) as $satu)
                    <li>
                        <span class="pikat-antre-nama">{{ trim(($satu['jumlah'] ?? '').' '.$satu['nama']) }}</span>
                        @if (filled($satu['nomor'] ?? ''))
                            <span class="pikat-nomor">{{ $satu['nomor'] }}</span>
                        @endif
                        @if (filled($satu['kurang'] ?? null))
                            <span class="pikat-antre-kurang">{{ $satu['kurang'] }}</span>
                        @endif
                    </li>
                @endforeach
                @if ($sisa > 0)
                    <li>+{{ $sisa }} barang lain</li>
                @endif
            </ul>
        @endif
        @if (filled($baris['catatan'] ?? null))
            <p>{{ $baris['catatan'] }}</p>
        @endif
    </div>

    <div class="pikat-antre-waktu">
        @if (filled($baris['waktu'] ?? null))
            <p @class(['pikat-bahaya' => $baris['terlambat'] ?? false])>
                <x-filament::icon :icon="($baris['terlambat'] ?? false) ? 'heroicon-m-exclamation-triangle' : 'heroicon-o-clock'" class="pikat-ikon" />
                {{ $baris['waktu'] }}
            </p>
        @endif
        @foreach ($baris['lencana'] ?? [] as $lencana)
            <x-filament::badge :color="$lencana['warna']" :icon="$lencana['ikon'] ?? null">{{ $lencana['teks'] }}</x-filament::badge>
        @endforeach
    </div>
</div>
