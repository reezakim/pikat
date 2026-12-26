{{-- Selalu di luar lipatan. --}}
@if ($transaksi->items->contains(fn ($item) => $item->followUp !== null))
    <dl class="pikat-ringkasan">
        @foreach ($transaksi->items->pluck('followUp')->filter() as $kasus)
            <div>
                <dt>Kerusakan</dt>
                <dd>
                    <span class="pikat-baris">{{ $kasus->studentLine() }}</span>
                    @foreach ($kasus->messages as $pesan)
                        <span class="pikat-baris pikat-isi-pesan">Pesan Kaprog: {{ $pesan->body }}</span>
                    @endforeach
                </dd>
            </div>
        @endforeach
    </dl>
@endif
