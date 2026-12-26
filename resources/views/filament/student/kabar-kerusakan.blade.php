{{-- Selalu di luar lipatan. --}}
@if ($transaksi->items->contains(fn ($item) => $item->followUp !== null))
    <dl class="pikat-ringkasan">
        @foreach ($transaksi->items->filter(fn ($item) => $item->followUp !== null) as $item)
            <div>
                <dt>Kerusakan</dt>
                <dd>
                    <span class="pikat-baris">{{ $item->studentDamageLine() }}</span>
                    @foreach ($item->followUp->messages as $pesan)
                        <span class="pikat-baris pikat-isi-pesan">Pesan Kaprog: {{ $pesan->body }}</span>
                    @endforeach
                </dd>
            </div>
        @endforeach
    </dl>
@endif
