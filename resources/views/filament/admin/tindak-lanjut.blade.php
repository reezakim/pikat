@php
    use App\Filament\Support\FotoBarang;
    use App\Support\Waktu;
@endphp

<x-filament-panels::page>
    <article class="pikat-pinjaman">
        <header>
            <div>
                <h2>{{ \App\Support\Ringkas::nama($kasus->asset->catalogItem) }}</h2>
                <p class="pikat-nomor">{{ $kasus->asset->inventory_number }}</p>
            </div>
            <x-filament::badge :color="$kasus->status->getColor()" :icon="$kasus->status->getIcon()">{{ $kasus->status->getLabel() }}</x-filament::badge>
        </header>

        <div class="pikat-orang">
            <img class="pikat-foto" src="{{ filament()->getUserAvatarUrl($kasus->student) }}" alt="Foto {{ $kasus->student->name }}">
            <div>
                <strong>{{ $kasus->student->name }}</strong>
                <span class="pikat-baris pikat-bantu">{{ $kasus->student->keteranganPeminjam() }}</span>
            </div>
            <img class="pikat-foto-aset" src="{{ FotoBarang::url($kasus->asset->displayPhoto(), $kasus->asset->catalogItem) }}" alt="Foto {{ $kasus->asset->inventory_number }}">
        </div>

        <dl class="pikat-ringkasan" @if ($penanda = \App\Filament\Support\TurDemo::tandaPinjaman('kasus-ringkasan', $kasus->borrowingItem->borrowing_id)) data-tour="{{ $penanda['data-tour'] }}" @endif>
            <div><dt>Transaksi</dt><dd class="pikat-nomor">{{ $kasus->borrowingItem->borrowing->transaction_number }}</dd></div>
            <div><dt>Saat diserahkan</dt><dd>{{ $kasus->checkout_condition?->getLabel() ?? 'Tidak tercatat' }}</dd></div>
            <div><dt>Saat kembali</dt><dd>{{ $kasus->return_condition->getLabel() }}</dd></div>
            @if ($kasus->borrowingItem->damagedParts())
                <div><dt>Yang rusak</dt><dd>{{ $kasus->borrowingItem->damagedParts() }}</dd></div>
            @endif
            <div><dt>Catatan Toolman</dt><dd>{{ $kasus->damage_notes }}</dd></div>
            @if ($kasus->photos->isNotEmpty())
                <div>
                    <dt>Foto kerusakan</dt>
                    <dd>
                        <ul class="pikat-foto-kerusakan">
                            @foreach ($kasus->photos as $foto)
                                <li>
                                    <a href="{{ $foto->url() }}" target="_blank" rel="noopener">
                                        <img src="{{ $foto->url() }}" loading="lazy" alt="Foto kerusakan {{ $loop->iteration }} dari {{ $loop->count }}, buka ukuran penuh">
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </dd>
                </div>
            @endif
            {{-- Kaprog yang membuka kasusnya sendiri tidak melihat bagian internal petugas. --}}
            @if ($kasus->suspected_cause && $internal)
                <div><dt>Dugaan penyebab</dt><dd>{{ $kasus->suspected_cause->getLabel() }}</dd></div>
                <div><dt>Keterangan peminjam</dt><dd>{{ $kasus->student_statement ?? 'Tidak ada' }}</dd></div>
            @endif
            @if ($kasus->forward_note && $internal)
                <div><dt>Catatan tambahan</dt><dd>{{ $kasus->forward_note }}</dd></div>
            @endif
            <div><dt>Diteruskan</dt><dd>{{ Waktu::tampil($kasus->forwarded_at) }}@if ($kasus->forwarder) oleh {{ $kasus->forwarder->name }}@endif</dd></div>
            <div><dt>Riwayat</dt><dd>{{ $kasus->historyLine(auth()->user()) }}</dd></div>
        </dl>
    </article>

    <x-filament::section heading="Pesan ke peminjam">
        @forelse ($kasus->messages as $pesan)
            <div class="pikat-catatan" wire:key="pesan-{{ $pesan->id }}">
                <strong>{{ $pesan->sender?->name ?? 'petugas' }}</strong>, {{ Waktu::tampil($pesan->created_at) }}
                <p class="pikat-isi-pesan">{{ $pesan->body }}</p>
                <p class="pikat-kecil">{{ $pesan->read_at ? 'Dibaca '.Waktu::tampil($pesan->read_at) : 'Belum dibaca' }}</p>
            </div>
        @empty
            <p class="pikat-bantu">Belum ada pesan.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
