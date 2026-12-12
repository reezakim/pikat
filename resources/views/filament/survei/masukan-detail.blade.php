{{-- Detail satu respons survei: semua jawaban dengan teks pertanyaannya. --}}
@php
    $jawaban = $respons->semuaJawaban();
    $bagian = \App\Support\Survei\BankSurvei::BAGIAN;
    $kelompok = collect(\App\Support\Survei\BankSurvei::kolomTally())->groupBy('bagian');
@endphp
<div class="pikat-masukan-detail">
    <dl class="pikat-masukan-meta">
        <div><dt>Tanggal</dt><dd>{{ \App\Support\Waktu::tampil($respons->created_at) }}</dd></div>
        <div><dt>Sumber</dt><dd>{{ \App\Models\SurveyResponse::SUMBER[$respons->sumber] ?? $respons->sumber }}</dd></div>
        <div><dt>Akun yang dipakai</dt><dd>{{ \App\Models\SurveyResponse::PERAN[$respons->peran_akun] ?? '-' }}</dd></div>
        <div><dt>Hasil uji coba</dt><dd>{{ \App\Models\SurveyResponse::HASIL[$respons->hasil_uji] ?? '-' }}</dd></div>
        @if ($respons->misi_total !== null)
            <div><dt>Misi demo</dt><dd>{{ $respons->misi_selesai ?? '-' }} dari {{ $respons->misi_total }} selesai</dd></div>
        @endif
        @if ($respons->tur_selesai !== null)
            <div><dt>Tur demo</dt><dd>{{ $respons->tur_selesai ? 'Selesai' : 'Tidak selesai' }}, bab terakhir: {{ \App\Filament\Support\TurDemo::judulBab($respons->tur_bab) }}</dd></div>
        @endif
        @if ($respons->versi_aplikasi)
            <div><dt>Versi aplikasi</dt><dd>{{ $respons->versi_aplikasi }}</dd></div>
        @endif
        @if ($respons->tally_submission_id)
            <div><dt>Submission ID Tally</dt><dd>{{ $respons->tally_submission_id }}</dd></div>
        @endif
    </dl>

    @foreach ($kelompok as $nomor => $daftar)
        <section>
            <h3 class="pikat-masukan-bagian">{{ $bagian[$nomor] }}</h3>
            <dl class="pikat-masukan-jawaban">
                @foreach ($daftar as $p)
                    @php
                        $nilai = $jawaban[$p['kunci']] ?? null;
                        $lainnya = $jawaban[$p['kunci'].'_lainnya'] ?? null;
                    @endphp
                    <div>
                        <dt>{{ $p['judul'] }}</dt>
                        <dd class="{{ $p['jenis'] === 'paragraf' ? 'pikat-masukan-paragraf' : '' }}">
                            @if ($nilai === null || $nilai === [])
                                <span class="pikat-masukan-kosong">Tidak dijawab</span>
                            @elseif (is_array($nilai))
                                <ul>@foreach ($nilai as $isi)<li>{{ $isi }}</li>@endforeach</ul>
                            @elseif ($p['jenis'] === 'skala')
                                {{ $nilai }} dari {{ $p['max'] }}
                            @else
                                {{ $nilai }}@if (filled($lainnya)): {{ $lainnya }}@endif
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach

    @if ($respons->kolomLain() !== [])
        <section>
            <h3 class="pikat-masukan-bagian">Kolom Tally lain</h3>
            <p class="pikat-masukan-ket">Kolom ekspor Tally yang tidak cocok dengan pertanyaan survei ini, disimpan apa adanya.</p>
            <dl class="pikat-masukan-jawaban">
                @foreach ($respons->kolomLain() as $judul => $isi)
                    <div><dt>{{ $judul }}</dt><dd class="pikat-masukan-paragraf">{{ $isi }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif
</div>
