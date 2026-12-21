{{--
    Diagram alur peminjaman, dipakai sambutan dan penutup tur. $peran menandai simpul yang dikerjakan peran itu (null:
    tanpa tanda). data-tur-fakta: fakta TurRuang yang membuat simpul itu selesai di penutup.
    $ringkas (opsional, pengenalan siswa): tanpa simpul tindak lanjut Kaprog. $kartu (opsional): teks kartu barang.
--}}
@php
    $simpul = [
        ['teks' => 'Siswa mengajukan', 'peran' => ['siswa'], 'fakta' => 'diajukan'],
        ['teks' => 'Toolman menyetujui', 'peran' => ['toolman'], 'fakta' => 'disetujui'],
        ['teks' => 'Diserahkan', 'peran' => ['toolman'], 'fakta' => 'diserahkan'],
        ['teks' => 'Dikembalikan', 'peran' => ['siswa', 'toolman'], 'fakta' => 'diterima'],
        ['teks' => 'Diperiksa', 'peran' => ['toolman'], 'fakta' => 'diperiksa'],
        ['teks' => 'Kaprog menindaklanjuti bila rusak', 'peran' => ['kaprog'], 'fakta' => 'pesan-dikirim'],
    ];

    if ($ringkas ?? false) {
        array_pop($simpul);
    }
@endphp
<figure class="pikat-alur {{ $peran === null ? 'is-penutup' : '' }}" data-tur-alur>
    <figcaption class="pikat-tur-sr">{{ $keterangan }}</figcaption>
    <ol class="pikat-alur-simpul">
        @foreach ($simpul as $i => $satu)
            @php($milik = in_array($peran, $satu['peran'], true))
            <li @class(['pikat-alur-satu', 'is-peran' => $milik]) data-tur-simpul data-tur-fakta="{{ $satu['fakta'] }}">
                <span class="pikat-alur-nomor" aria-hidden="true">{{ $i + 1 }}</span>
                <span class="pikat-alur-teks">
                    {{ $satu['teks'] }}
                    @if ($milik)
                        <span class="pikat-alur-milik">Peranmu</span>
                    @endif
                    @if ($peran === null)
                        <span class="pikat-alur-milik" data-tur-selesai hidden>Selesai</span>
                    @endif
                </span>
            </li>
        @endforeach
    </ol>
    @if ($peran !== null)
        {{-- Kartu barang yang bergerak melewati simpul. Hiasan untuk mata saja: urutannya sudah dibacakan dari daftar di atas. --}}
        <div class="pikat-alur-kartu" data-tur-kartu aria-hidden="true">
            <x-filament::icon icon="heroicon-o-cube" class="pikat-alur-kartu-ikon" />
            <span data-tur-kartu-teks>{{ $kartu ?? 'Switch' }}</span>
        </div>
    @endif
</figure>
