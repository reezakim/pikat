@php
    use App\Support\LiniMasa;
    use App\Support\StatusSiswa;
    use App\Support\UnitSiswa;
@endphp

<x-filament-panels::page>
    {{-- Status diperbarui lewat polling (App\Filament\Support\Polling). Berhenti selama ada modal terbuka. --}}
    <div hidden data-pikat-segar @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    @include('filament.student.spanduk-sanksi')

    @if ($pesanBaru > 0)
        <div class="pikat-spanduk is-menunggu" role="status">
            <x-filament::icon icon="heroicon-o-envelope" class="pikat-ikon" />
            <p>Ada {{ $pesanBaru }} pesan belum dibaca. <a href="{{ \App\Filament\Student\Pages\Pesan::getUrl() }}">Buka Pesan</a></p>
        </div>
    @endif

    @if (\App\Support\Push::ajakan() && $pinjaman->contains('status', \App\Enums\BorrowingStatus::PendingApproval))
        @include('filament.partials.ajakan-push', ['judul' => 'Mau dikabari saat disetujui?'])
    @endif

    @forelse ($pinjaman as $transaksi)
        @php
            $status = StatusSiswa::untuk($transaksi);
            $unit = UnitSiswa::untuk($transaksi);
            $sebagian = $transaksi->shortages() === [] ? null : LiniMasa::disetujui($transaksi).' ('.implode('; ', $transaksi->shortages()).')';
            // Tur demo menyorot pinjaman milik ceritanya, bukan yang terbaru.
            $penanda = \App\Filament\Support\TurDemo::tandaPinjaman('status-pinjaman', $transaksi->id)['data-tour'] ?? null;
        @endphp

        @if (StatusSiswa::sudahBerakhir($transaksi))
            <article class="pikat-pinjaman is-berakhir" id="pinjaman-{{ $transaksi->id }}" wire:key="pinjaman-{{ $transaksi->id }}-berakhir">
                {{-- wire:ignore.self: lipatan yang dibuka siswa tidak ditutup oleh polling. --}}
                <details class="pikat-lipat" wire:ignore.self>
                    <summary @if ($penanda) data-tour="{{ $penanda }}" @endif>
                        <span class="pikat-berakhir-isi">
                            <strong>{{ $transaksi->studentTitle() }}</strong>
                            <span class="pikat-nomor">{{ $transaksi->transaction_number }}</span>
                            @if ($sebagian)
                                <span class="pikat-kecil">{{ $sebagian }}</span>
                            @endif
                        </span>
                        <span class="pikat-status-kecil is-{{ $status->nada }}"><x-filament::icon :icon="$status->ikon" class="pikat-ikon" /> {{ $status->judul }}</span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="pikat-ikon pikat-panah" />
                    </summary>
                    @include('filament.student.unit-siswa')
                    @include('filament.student.rincian-pinjaman')
                </details>
                @if ($transaksi->rejection_reason)
                    <p class="pikat-alasan">{{ $status->keterangan }}</p>
                @endif
                @include('filament.student.kabar-kerusakan')
            </article>
        @else
            <article class="pikat-pinjaman is-berjalan" id="pinjaman-{{ $transaksi->id }}" wire:key="pinjaman-{{ $transaksi->id }}">
                <header @if ($penanda) data-tour="{{ $penanda }}" @endif>
                    <div>
                        <h2>{{ $transaksi->studentTitle() }}</h2>
                        <p class="pikat-nomor">{{ $transaksi->transaction_number }}</p>
                    </div>
                    <div class="pikat-status is-{{ $status->nada }}">
                        <x-filament::icon :icon="$status->ikon" />
                        <div>
                            <p class="pikat-status-judul">{{ $status->judul }}</p>
                            @if ($status->keterangan)
                                <p>{{ $status->keterangan }}</p>
                            @endif
                        </div>
                    </div>
                </header>

                @php
                    $langkah = LiniMasa::untuk($transaksi);
                    $sekarang = array_search('current', array_column($langkah, 'state'), true);
                @endphp
                <div class="pikat-kemajuan">
                    <ol>
                        @foreach ($langkah as $satu)
                            <li class="is-{{ $satu['state'] }}" @if ($satu['state'] === 'current') aria-current="step" @endif><span class="fi-sr-only">{{ $satu['label'] }}{{ ['done' => ', sudah', 'current' => ', sekarang', 'todo' => ', belum'][$satu['state']] }}</span></li>
                        @endforeach
                    </ol>
                    <p aria-hidden="true"><strong>{{ $langkah[$sekarang]['label'] }}</strong> <span>Langkah {{ $sekarang + 1 }} dari {{ count($langkah) }}</span></p>
                    @if ($sebagian)
                        <p class="pikat-kecil">{{ $sebagian }}</p>
                    @endif
                </div>

                @include('filament.student.unit-siswa')
                @include('filament.student.kabar-kerusakan')

                @if ($transaksi->approved_due_at && $tambahWaktu->blockReason($transaksi) === null)
                    <div>{{ ($this->tambahWaktuAction)(['pinjaman' => $transaksi->id]) }}</div>
                @endif

                <details class="pikat-lipat" wire:ignore.self>
                    <summary><x-filament::icon icon="heroicon-m-chevron-down" class="pikat-ikon pikat-panah" /> Lihat rincian</summary>
                    @include('filament.student.rincian-pinjaman')
                </details>
            </article>
        @endif
    @empty
        <x-filament::empty-state icon="heroicon-o-clipboard-document-list" heading="Belum pernah meminjam atau meminta" description="Buka Katalog, pilih barang, lalu ajukan." />
    @endforelse

    <x-filament::pagination :paginator="$pinjaman" />
</x-filament-panels::page>
