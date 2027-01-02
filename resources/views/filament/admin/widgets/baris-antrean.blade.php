{{--
    Satu baris antrean Meja Toolman, dipakai semua antrean. Isinya dari Antrean::baris().
    Tata letaknya mengikuti lebar kotak antrean (@container di pikat.css), bukan lebar layar.
--}}
@php
    $baris = $isi($getRecord());
    $barang = $baris['barang'] ?? [];
    $sisa = count($barang) - 3;
    $thumbs = $baris['thumbs']['daftar'] ?? [];
    $sisaThumb = $baris['thumbs']['sisa'] ?? 0;
    $pakaiFoto = filled($baris['foto'] ?? null) && $thumbs === [];
@endphp

<div @class(['pikat-antre', 'has-foto' => $pakaiFoto])>
    @if ($pakaiFoto)
        <img @class(['pikat-antre-foto', 'is-kotak' => $baris['kotak'] ?? false]) src="{{ $baris['foto'] }}" alt="" width="36" height="36" loading="lazy">
    @endif

    @php
        $avatar = ! $pakaiFoto && filled($baris['avatar'] ?? null) ? $baris['avatar'] : null;
    @endphp
    <div @class(['pikat-antre-siapa', 'has-avatar' => $avatar !== null])>
        @if ($avatar !== null)
            <img class="pikat-antre-avatar" src="{{ $avatar }}" alt="" width="32" height="32" loading="lazy">
        @endif
        <div class="pikat-antre-siapa-teks">
            <div class="pikat-antre-siapa-atas">
                <strong>{{ $baris['judul'] }}</strong>
                @if (isset($baris['tag']))
                    <span class="pikat-tag-jenis {{ $baris['tag']['kelas'] }}">{{ $baris['tag']['teks'] }}</span>
                @endif
            </div>
            @if (filled($baris['bawah'] ?? null) || filled($baris['nomor'] ?? null))
                <div class="pikat-antre-siapa-meta">
                    @if (filled($baris['bawah'] ?? null))
                        <span>{{ $baris['bawah'] }}</span>
                    @endif
                    @if (filled($baris['nomor'] ?? null))
                        <span class="pikat-nomor">{{ $baris['nomor'] }}</span>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($thumbs !== [] || $barang !== [] || filled($baris['catatan'] ?? null))
        <div class="pikat-antre-isi">
            @if ($thumbs !== [])
                <div @class(['pikat-thumb-stack' => count($thumbs) > 1 || $sisaThumb > 0, 'pikat-thumb-single' => count($thumbs) === 1 && $sisaThumb === 0])>
                    @foreach ($thumbs as $thumb)
                        <img class="pikat-thumb" src="{{ $thumb['url'] }}" alt="{{ $thumb['alt'] }}" width="36" height="36" loading="lazy">
                    @endforeach
                    @if ($sisaThumb > 0)
                        <span class="pikat-thumb-sisa" title="{{ $sisaThumb }} jenis barang lainnya">+{{ $sisaThumb }}</span>
                    @endif
                </div>
            @endif

            <div class="pikat-antre-barang">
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
                            <li class="pikat-kecil">+{{ $sisa }} barang lain</li>
                        @endif
                    </ul>
                @endif
                @if (filled($baris['catatan'] ?? null))
                    <p>{{ $baris['catatan'] }}</p>
                @endif
            </div>
        </div>
    @endif

    @if (filled($baris['waktu'] ?? null) || ($baris['lencana'] ?? []) !== [])
        <div class="pikat-antre-waktu">
            @if (filled($baris['waktu'] ?? null))
                <p @class(['pikat-bahaya' => $baris['terlambat'] ?? false, 'pikat-antre-habis' => filled($baris['waktu_sub'] ?? null)])>
                    <x-filament::icon :icon="($baris['terlambat'] ?? false) ? 'heroicon-m-exclamation-triangle' : 'heroicon-o-clock'" class="pikat-ikon" aria-hidden="true" />
                    <span>{{ $baris['waktu'] }}</span>
                </p>
                @if (filled($baris['waktu_sub'] ?? null))
                    <span class="pikat-antre-waktu-sub">{{ $baris['waktu_sub'] }}</span>
                @endif
            @endif
            @foreach ($baris['lencana'] ?? [] as $lencana)
                <x-filament::badge :color="$lencana['warna']" :icon="$lencana['ikon'] ?? null">{{ $lencana['teks'] }}</x-filament::badge>
            @endforeach
        </div>
    @endif
</div>
