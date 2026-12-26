{{-- Unit yang belum bisa diperiksa karena kelengkapannya belum selesai. --}}
<div class="pikat-tertahan">
    <x-filament::icon icon="heroicon-o-puzzle-piece" class="pikat-ikon" />
    <div>
        <p>Belum bisa diperiksa. Selesaikan dulu lewat Kelengkapan.</p>
        <ul>
            @foreach ($tertahan as $satu)
                <li>{{ $satu }}</li>
            @endforeach
        </ul>
    </div>
</div>
