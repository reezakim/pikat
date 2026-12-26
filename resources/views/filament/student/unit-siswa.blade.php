@if ($unit !== [])
    <ul class="pikat-unit-siswa">
        @foreach ($unit as $satu)
            <li>
                @if ($satu['foto'])
                    <img class="pikat-foto-unit" src="{{ $satu['foto']->url() }}" alt="Foto {{ $satu['nama'] }}" loading="lazy">
                @endif
                <div>
                    <p>{{ $satu['nama'] }}</p>
                    <p class="pikat-nomor">{{ $satu['nomor'] }}</p>
                </div>
                @if ($satu['lencana'])
                    <x-filament::badge :color="$satu['lencana']['warna']" :icon="$satu['lencana']['ikon']">{{ $satu['lencana']['teks'] }}</x-filament::badge>
                @endif
            </li>
        @endforeach
    </ul>
@endif
