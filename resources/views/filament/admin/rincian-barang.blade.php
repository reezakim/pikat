{{-- Barang di rincian Pengajuan, satu tabel per kelompok. Di HP tiap unit menjadi satu blok berlabel. --}}
<div class="pikat-rincian-barang">
    @foreach (\App\Filament\Support\RincianBarang::tabel($getRecord()) as $tabel)
        <section>
            <h3>
                {{ $tabel['judul'] }}
                @if ($tabel['jenis'])
                    <span class="pikat-bantu">{{ $tabel['jenis'] }}</span>
                @endif
                @if ($tabel['kurang'])
                    <span class="pikat-bantu">{{ $tabel['kurang'] }}</span>
                @endif
                @if ($tabel['batas'])
                    <x-filament::badge color="warning" icon="heroicon-m-clock">{{ $tabel['batas'] }}</x-filament::badge>
                @endif
            </h3>
            <table class="pikat-tabel">
                <thead>
                    <tr>
                        @foreach ($tabel['kolom'] as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tabel['baris'] as $baris)
                        <tr @class(['is-riwayat' => filled($baris['riwayat'] ?? null)])>
                            @foreach ($tabel['kolom'] as $kolom => $label)
                                <td data-label="{{ $label }}" @class(['is-kosong' => blank($baris[$kolom] ?? null)])>
                                    @if ($kolom === 'status')
                                        <x-filament::badge :color="$baris['status']->getColor()" :icon="$baris['status']->getIcon()">{{ $baris['status']->getLabel() }}</x-filament::badge>
                                    @elseif ($kolom === 'unit')
                                        <span @class(['pikat-nomor' => ! ($baris['tanpa'] ?? false)])>{{ $baris['unit'] }}</span>
                                        @if (! $tabel['jenis'] && filled($baris['nama'] ?? null))
                                            <span class="pikat-baris pikat-bantu">{{ $baris['nama'] }}</span>
                                        @endif
                                    @else
                                        {{ $baris[$kolom] ?? '' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        @if (filled($baris['riwayat'] ?? null))
                            <tr>
                                <td colspan="{{ count($tabel['kolom']) }}"><strong>Riwayat kerusakan:</strong> {{ $baris['riwayat'] }}</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </section>
    @endforeach
</div>
