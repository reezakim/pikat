@php
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;

    // 8 warna standar urutan kabel jaringan TIA/EIA-568B sebagai identitas bengkel TKJ.
    $kabelT568B = [
        'putih-oranye',
        'oranye',
        'putih-hijau',
        'biru',
        'putih-biru',
        'hijau',
        'putih-cokelat',
        'cokelat',
    ];
@endphp

<div class="pikat-login-shell">
    {{ FilamentView::renderHook(PanelsRenderHook::SIMPLE_PAGE_START, scopes: $this->getRenderHookScopes()) }}

    <div class="pikat-login-split">
        <section class="pikat-login-kiri" aria-label="Ringkasan alur peminjaman PIKAT">
            <div class="pikat-login-kiri-isi">
                <div class="pikat-login-brand">
                    @include('filament.partials.merek', ['gelap' => true])
                </div>

                <div class="pikat-login-hero">
                    <h1 class="pikat-login-judul">Peminjaman Alat<br>Bengkel TKJ</h1>
                    <p class="pikat-login-sub">Pilih alat praktik, ajukan pinjaman, lalu ambil alat di meja Toolman.</p>
                </div>

                <figure class="pikat-login-sim" aria-label="Simulasi tiga tahap status peminjaman PIKAT">
                    <div class="pikat-login-sim-card">
                        <div class="pikat-t568b-strip" aria-hidden="true">
                            @foreach ($kabelT568B as $urat)
                                <span class="pikat-t568b-wire is-{{ $urat }}"></span>
                            @endforeach
                            <span class="pikat-t568b-pulse"></span>
                        </div>

                        <div class="pikat-login-sim-card-body">
                            <ol class="pikat-login-sim-phases">
                                <li class="pikat-login-sim-phase is-phase-1">
                                    <div class="pikat-login-sim-phase-top">
                                        <x-filament::badge color="warning" icon="heroicon-m-clock">Diajukan</x-filament::badge>
                                        <span class="pikat-login-sim-step pikat-nomor" aria-hidden="true">01 / 03</span>
                                    </div>
                                    <p class="pikat-login-sim-detail">
                                        <strong>MikroTik hEX</strong>
                                        <span class="pikat-login-sim-dot" aria-hidden="true">&middot;</span>
                                        <span class="pikat-nomor">1 unit</span>
                                        <span class="pikat-login-sim-dot" aria-hidden="true">&middot;</span>
                                        <span>Menunggu persetujuan Toolman</span>
                                    </p>
                                </li>

                                <li class="pikat-login-sim-phase is-phase-2">
                                    <div class="pikat-login-sim-phase-top">
                                        <x-filament::badge color="success" icon="heroicon-m-check-circle">Disetujui</x-filament::badge>
                                        <span class="pikat-login-sim-step pikat-nomor" aria-hidden="true">02 / 03</span>
                                    </div>
                                    <p class="pikat-login-sim-detail">
                                        Unit <code class="pikat-login-sim-code pikat-nomor">TKJ-RTR-003</code> dialokasikan
                                        <span class="pikat-login-sim-dot" aria-hidden="true">&middot;</span>
                                        <span>Siap diambil di meja Toolman</span>
                                    </p>
                                </li>

                                <li class="pikat-login-sim-phase is-phase-3">
                                    <div class="pikat-login-sim-phase-top">
                                        <x-filament::badge color="info" icon="heroicon-m-shield-check">Selesai &amp; Keluar</x-filament::badge>
                                        <span class="pikat-login-sim-step pikat-nomor" aria-hidden="true">03 / 03</span>
                                    </div>
                                    <p class="pikat-login-sim-detail">
                                        <strong>Sesi PC meja Toolman otomatis aman</strong> untuk siswa berikutnya
                                    </p>
                                </li>
                            </ol>
                        </div>
                    </div>

                    <div class="pikat-login-sim-progress" aria-hidden="true">
                        <span class="pikat-login-sim-pill is-pill-1"><span class="pikat-login-sim-pill-fill"></span></span>
                        <span class="pikat-login-sim-pill is-pill-2"><span class="pikat-login-sim-pill-fill"></span></span>
                        <span class="pikat-login-sim-pill is-pill-3"><span class="pikat-login-sim-pill-fill"></span></span>
                    </div>
                </figure>
            </div>
        </section>

        <section class="pikat-login-kanan" aria-labelledby="pikat-login-heading">
            <div class="pikat-login-panel">
                <div class="pikat-login-panel-logo">
                    @include('filament.partials.merek', ['gelap' => false])
                </div>

                <header class="pikat-login-form-header">
                    <h2 id="pikat-login-heading" class="pikat-login-form-judul">{{ $this->getHeading() }}</h2>
                    @if ($subheading = $this->getSubheading())
                        <p class="pikat-login-form-sub">{{ $subheading }}</p>
                    @endif
                </header>

                <div class="pikat-login-form-wrap">
                    {{ $this->content }}
                </div>
            </div>
        </section>
    </div>

    <x-filament-actions::modals />

    {{ FilamentView::renderHook(PanelsRenderHook::SIMPLE_PAGE_END, scopes: $this->getRenderHookScopes()) }}
</div>
