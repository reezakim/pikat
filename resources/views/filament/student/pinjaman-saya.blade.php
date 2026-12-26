@php
    use App\Support\LiniMasa;
    use App\Support\Waktu;
@endphp

<x-filament-panels::page>
    {{-- Status diperbarui lewat polling (App\Filament\Support\Polling). Berhenti selama ada modal terbuka. --}}
    <div hidden @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    @include('filament.student.spanduk-sanksi')

    @if ($pesanBaru > 0)
        <div class="pikat-spanduk is-menunggu" role="status">
            <x-filament::icon icon="heroicon-o-envelope" class="pikat-ikon" />
            <p>Ada {{ $pesanBaru }} pesan belum dibaca. <a href="{{ \App\Filament\Student\Pages\Pesan::getUrl() }}">Buka Pesan</a></p>
        </div>
    @endif

    @forelse ($pinjaman as $transaksi)
        <article class="pikat-pinjaman" id="pinjaman-{{ $transaksi->id }}" wire:key="pinjaman-{{ $transaksi->id }}">
            {{-- Tur demo menyorot pinjaman milik ceritanya, bukan yang terbaru. --}}
            <header @if ($penanda = \App\Filament\Support\TurDemo::tandaPinjaman('status-pinjaman', $transaksi->id)) data-tour="{{ $penanda['data-tour'] }}" @endif>
                <div>
                    <h2>{{ $transaksi->studentSummary() }}</h2>
                    <p class="pikat-nomor">{{ $transaksi->transaction_number }}</p>
                </div>
                <x-filament::badge :color="$transaksi->status->getColor()" :icon="$transaksi->status->getIcon()">{{ $transaksi->status->getLabel() }}</x-filament::badge>
            </header>

            <ol class="pikat-lini-masa">
                @foreach (LiniMasa::untuk($transaksi) as $langkah)
                    <li class="is-{{ $langkah['state'] }}" @if ($langkah['state'] === 'current') aria-current="step" @endif>
                        <x-filament::icon :icon="match ($langkah['state']) {
                            'done' => 'heroicon-m-check-circle',
                            'current' => 'heroicon-m-arrow-right-circle',
                            'stopped' => 'heroicon-m-x-circle',
                            default => 'heroicon-o-minus-circle',
                        }" class="pikat-ikon" />
                        <span>{{ $langkah['label'] }}</span>
                    </li>
                @endforeach
            </ol>

            <dl class="pikat-ringkasan">
                <div><dt>Tujuan</dt><dd>{{ $transaksi->purpose }}</dd></div>
                @if ($transaksi->isRequest())
                    <div>
                        <dt>Jumlah</dt>
                        <dd>
                            @foreach ($transaksi->items as $item)
                                <span class="pikat-baris">{{ $item->studentName() }}: {{ $item->quantityDetail() }}</span>
                            @endforeach
                        </dd>
                    </div>
                @else
                    <div>
                        <dt>{{ $transaksi->approved_due_at ? __('peminjaman.waktu_kembali') : __('peminjaman.waktu_kembali_diminta') }}</dt>
                        <dd>{{ Waktu::tampil($transaksi->dueAt()) }}</dd>
                    </div>
                @endif
                @if ($transaksi->isPastDue())
                    <div><dt>Perhatian</dt><dd class="pikat-bahaya">{{ __('peminjaman.perhatian_terlambat') }}</dd></div>
                @endif
                @if ($transaksi->rejection_reason)
                    <div><dt>Alasan ditolak</dt><dd>{{ $transaksi->rejection_reason }}</dd></div>
                @endif
                @if ($transaksi->shortages() !== [])
                    <div>
                        <dt>Jumlah</dt>
                        <dd>
                            @foreach ($transaksi->shortages() as $kurang)
                                <span class="pikat-baris">{{ $kurang }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endif
                @if ($transaksi->items->pluck('asset')->filter()->isNotEmpty())
                    <div>
                        <dt>Unit</dt>
                        <dd>
                            {{-- Unit dengan foto dan status yang sama digabung, nomornya diringkas. --}}
                            @foreach ($transaksi->items->whereNotNull('asset')->groupBy(fn ($item) => $item->asset->displayPhoto()?->id.'|'.$item->item_status->value) as $sama)
                                @php($nomor = \App\Support\Ringkas::nomor($sama->pluck('asset.inventory_number')))
                                <span class="pikat-baris"><img class="pikat-foto-unit" src="{{ \App\Filament\Support\FotoBarang::url($sama->first()->asset->displayPhoto()) }}" alt="Foto {{ $nomor }}" loading="lazy"> <span class="pikat-nomor">{{ $nomor }}</span> {{ $sama->first()->item_status->getLabel() }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endif
                @if ($transaksi->componentLines() !== [])
                    <div>
                        <dt>Kelengkapan</dt>
                        <dd>
                            @foreach ($transaksi->componentLines() as $nomor => $isi)
                                <span class="pikat-baris"><span class="pikat-nomor">{{ $nomor }}</span>: {{ $isi }}</span>
                            @endforeach
                            @if ($transaksi->items->contains(fn ($item) => $item->hasUnresolvedComponents()))
                                <span class="pikat-baris pikat-bahaya">Bawa kelengkapan yang kurang atau rusak ke Toolman.</span>
                            @endif
                        </dd>
                    </div>
                @endif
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
                @if ($transaksi->extensions->isNotEmpty())
                    <div>
                        <dt>Tambah waktu</dt>
                        <dd>
                            @foreach ($transaksi->extensions as $permintaan)
                                <span class="pikat-baris">{{ $permintaan->summary() }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endif
            </dl>

            @if ($transaksi->approved_due_at && $tambahWaktu->blockReason($transaksi) === null)
                <div>{{ ($this->tambahWaktuAction)(['pinjaman' => $transaksi->id]) }}</div>
            @endif
        </article>
    @empty
        <x-filament::empty-state icon="heroicon-o-clipboard-document-list" heading="Kamu belum pernah meminjam atau meminta" description="Buka Katalog, pilih barang, lalu ajukan." />
    @endforelse

    <x-filament::pagination :paginator="$pinjaman" />
</x-filament-panels::page>
