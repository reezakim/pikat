@php
    use App\Enums\BorrowingStatus;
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

    @if (\App\Support\Push::ajakan() && $pinjaman->contains('status', BorrowingStatus::PendingApproval))
        @include('filament.partials.ajakan-push', ['judul' => 'Mau dikabari saat disetujui?'])
    @endif

    <div class="pikat-pinjaman-daftar">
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
                @php
                    $langkah = LiniMasa::untuk($transaksi);
                    $sekarang = array_search('current', array_column($langkah, 'state'), true);
                    $tahapAktif = $sekarang !== false ? $langkah[$sekarang]['label'] : $status->judul;
                @endphp
                <article class="pikat-pinjaman is-berjalan" id="pinjaman-{{ $transaksi->id }}" wire:key="pinjaman-{{ $transaksi->id }}">
                    <header @if ($penanda) data-tour="{{ $penanda }}" @endif>
                        <div class="pikat-pinjaman-judul">
                            <div>
                                <p class="pikat-pinjaman-jenis">{{ $transaksi->isRequest() ? 'Permintaan bahan' : 'Pinjaman aktif' }}</p>
                                <h2>{{ $transaksi->studentTitle() }}</h2>
                            </div>
                            <div class="pikat-pinjaman-meta">
                                <span class="pikat-nomor pikat-pinjaman-kode">{{ $transaksi->transaction_number }}</span>
                                <span class="pikat-status-kecil is-{{ $status->nada }}">{{ $tahapAktif }}</span>
                            </div>
                        </div>

                        <div class="pikat-kemajuan">
                            <ol class="pikat-kemajuan-langkah" style="--langkah-total: {{ count($langkah) }}" aria-label="Tahapan pengajuan">
                                @foreach ($langkah as $indeks => $satu)
                                    <li class="is-{{ $satu['state'] }}" @if ($satu['state'] === 'current') aria-current="step" @endif>
                                        <span class="pikat-kemajuan-titik" aria-hidden="true">
                                            @if ($satu['state'] === 'done')
                                                <x-filament::icon icon="heroicon-m-check" class="pikat-kemajuan-centang" />
                                            @else
                                                {{ $indeks + 1 }}
                                            @endif
                                        </span>
                                        <span class="pikat-kemajuan-label" aria-hidden="true">{{ $satu['label'] }}</span>
                                        <span class="fi-sr-only">{{ $satu['label'] }}{{ ['done' => ', sudah', 'current' => ', sekarang', 'todo' => ', belum', 'stopped' => ', berhenti'][$satu['state']] }}</span>
                                    </li>
                                @endforeach
                            </ol>
                            <p class="pikat-kemajuan-ringkas" aria-hidden="true">
                                <strong>{{ $tahapAktif }}</strong>
                                <span>Langkah {{ ($sekarang !== false ? $sekarang : 0) + 1 }} dari {{ count($langkah) }}</span>
                            </p>
                            @if ($sebagian)
                                <p class="pikat-kecil">{{ $sebagian }}</p>
                            @endif
                        </div>

                        <div class="pikat-status is-{{ $status->nada }}">
                            <x-filament::icon :icon="$status->ikon" />
                            <div class="pikat-status-isi">
                                <p class="pikat-status-judul">{{ $status->judul }}</p>
                                @if ($transaksi->status === BorrowingStatus::Approved)
                                    <p class="pikat-status-aksi">
                                        Siap diambil di meja Toolman. Konfirmasikan nama dan kode peminjaman Anda ke Toolman.
                                        <span class="pikat-nomor pikat-status-kode">{{ $transaksi->transaction_number }}</span>
                                    </p>
                                @endif
                                @if ($status->keterangan)
                                    <p>{{ $status->keterangan }}</p>
                                @endif
                            </div>
                        </div>
                    </header>

                    @include('filament.student.unit-siswa')
                    @include('filament.student.kabar-kerusakan')

                    @php
                        $bisaTambahWaktu = $transaksi->approved_due_at && $tambahWaktu->blockReason($transaksi) === null;
                        $strukSiswaAktif = (bool) config('pikat.kiosk_struk_aktif', false);
                    @endphp
                    @if ($bisaTambahWaktu || $strukSiswaAktif)
                        <div class="pikat-pinjaman-aksi-baris">
                            @if ($bisaTambahWaktu)
                                <div>{{ ($this->tambahWaktuAction)(['pinjaman' => $transaksi->id]) }}</div>
                            @endif

                            @if ($strukSiswaAktif)
                                <a
                                    class="pikat-pinjaman-struk"
                                    href="{{ route('siswa.peminjaman.struk', $transaksi) }}"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <x-filament::icon icon="heroicon-o-printer" class="pikat-ikon" aria-hidden="true" />
                                    <span>Cetak struk</span>
                                </a>
                            @endif
                        </div>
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
    </div>

    <x-filament::pagination :paginator="$pinjaman" />
</x-filament-panels::page>
