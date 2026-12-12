<?php

namespace App\Filament\Survei;

use App\Filament\Support\MisiDemo;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Services\PenerimaSurvei;
use App\Support\Survei\BankSurvei;
use App\Support\Survei\GerbangSurvei;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Halaman isi survei evaluasi (P33), dipakai panel siswa dan panel petugas.
 *
 * Navigasi antarpertanyaan berjalan di browser (public/js/pikat-survei.js), jadi berpindah pertanyaan tidak
 * mengirim permintaan. Server hanya menerima kiriman akhir dan memvalidasi ulang semuanya.
 */
trait MengisiSurvei
{
    /** Id respons yang sudah dikirim dari sesi ini. Sesi baru (setelah keluar) boleh mengisi lagi. */
    public const SESI = 'pikat.survei.terkirim';

    /** Kiriman per sesi per 10 menit, termasuk yang ditolak validasi. */
    public const BATAS_KIRIM = 10;

    #[Locked]
    public ?int $misiSelesai = null;

    #[Locked]
    public ?int $misiTotal = null;

    #[Locked]
    public bool $terkirim = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return GerbangSurvei::aktif() && $user instanceof User && in_array(GerbangSurvei::peranPengisi($user), static::PERAN, true);
    }

    public function mount(): void
    {
        // Jumlah misi dari panel Misi demo. Totalnya dari config, bukan dari URL; yang selesai dibatasi totalnya.
        $peran = MisiDemo::peran();

        if ($peran !== null) {
            $this->misiTotal = count(config("pikat-demo.misi.{$peran}.langkah", [])) ?: null;
            $selesai = request()->query('misi_selesai');

            if ($this->misiTotal !== null && is_string($selesai) && preg_match('/\A\d{1,3}\z/', $selesai) === 1) {
                $this->misiSelesai = min((int) $selesai, $this->misiTotal);
            }
        }

        $id = session(self::SESI);

        if ($id !== null || static::ruangSudahMengisi()) {
            $this->terkirim = true;
        }
    }

    /**
     * Ruang demo milik satu orang (P35): satu respons per ruang, dari peran atau perangkat mana pun. Pindah peran
     * mengganti sesi, jadi batas per sesi saja tidak cukup.
     */
    protected static function ruangSudahMengisi(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->demo_room_id !== null
            && SurveyResponse::query()->whereRelation('user', 'demo_room_id', $user->demo_room_id)->exists();
    }

    /**
     * Dipanggil dari browser dengan semua jawaban. Hasilnya {ok: true} atau {galat: {kunci: pesan}}.
     *
     * @return array{ok?: true, galat?: array<string, string>}
     */
    public function kirim(mixed $jawaban = [], mixed $situs = ''): array
    {
        abort_unless(static::canAccess(), 403);
        $sesi = session()->getId();

        if (session()->has(self::SESI)) {
            return $this->tolak(['_' => 'Survei dari sesi ini sudah terkirim. Keluar lalu masuk lagi untuk mengisi survei baru.']);
        }

        if (static::ruangSudahMengisi()) {
            return $this->tolak(['_' => 'Survei dari ruang demo ini sudah terkirim. Terima kasih.']);
        }

        if (RateLimiter::tooManyAttempts("survei:{$sesi}", self::BATAS_KIRIM)) {
            $menit = (int) ceil(RateLimiter::availableIn("survei:{$sesi}") / 60);

            return $this->tolak(['_' => "Terlalu sering mengirim. Coba lagi dalam {$menit} menit."]);
        }

        RateLimiter::hit("survei:{$sesi}", 600);

        // Honeypot: kolom tersembunyi yang hanya diisi bot. Tampak berhasil, tetapi tidak disimpan.
        if (filled($situs)) {
            $this->terkirim = true;

            return ['ok' => true];
        }

        // Klik ganda atau dua tab: hanya satu kiriman per sesi yang diproses. Ruang demo: per ruang.
        $kunci = Cache::lock(auth()->user()->demo_room_id !== null ? 'survei:ruang:'.auth()->user()->demo_room_id : "survei:{$sesi}", 15);

        if (! $kunci->get()) {
            return $this->tolak(['_' => 'Jawaban sedang dikirim. Tunggu sebentar.']);
        }

        try {
            $layanan = app(PenerimaSurvei::class);
            $bersih = $layanan->bersihkan(is_array($jawaban) ? $jawaban : []);

            if (session()->has(self::SESI) || static::ruangSudahMengisi()) {
                return $this->tolak(['_' => 'Survei dari sesi ini sudah terkirim.']);
            }

            $respons = $layanan->simpan(auth()->user(), $bersih, $this->misiSelesai, $this->misiTotal);
        } catch (ValidationException $galat) {
            $pesan = [];

            foreach ($galat->errors() as $kunciGalat => $daftar) {
                // pencatatan.0 menjadi pencatatan, jenjang_lainnya tetap di pertanyaan jenjang.
                $dasar = preg_replace('/_lainnya\z/', '', explode('.', $kunciGalat)[0]);
                $pesan[$dasar] ??= $daftar[0];
            }

            return $this->tolak($pesan);
        } finally {
            $kunci->release();
        }

        session()->put(self::SESI, $respons->id);
        $this->terkirim = true;

        return ['ok' => true];
    }

    /** @return array<string, mixed> data untuk komponen Alpine */
    public function konfigurasiSurvei(): array
    {
        $pertanyaan = array_map(fn (array $p): array => [
            'kunci' => $p['kunci'],
            'bagian' => $p['bagian'],
            'jenis' => $p['jenis'],
            'wajib' => $p['wajib'],
            'bila' => $p['bila'],
            'lainnya' => $p['lainnya'],
        ], BankSurvei::pertanyaan());

        return [
            // Berganti bila daftar pertanyaan berubah, supaya simpanan lama di browser tidak dipulihkan.
            'kunci' => 'pikat-survei:'.auth()->id().':'.substr(md5((string) json_encode($pertanyaan)), 0, 8),
            'pertanyaan' => $pertanyaan,
            'bagian' => BankSurvei::BAGIAN,
            'persetujuan' => BankSurvei::PERSETUJUAN,
            'tidakBersedia' => BankSurvei::TIDAK_BERSEDIA,
        ];
    }

    /** Ajakan mencoba peran lain di halaman terima kasih: hanya di demo, karena akun demo tersedia untuk tiap peran. */
    public function peranLain(): array
    {
        if (GerbangSurvei::sumber() !== 'demo') {
            return [];
        }

        $peran = GerbangSurvei::peranPengisi(auth()->user());

        return array_values(array_diff_key(SurveyResponse::PERAN, [$peran => true]));
    }

    /** @param  array<string, string>  $galat */
    private function tolak(array $galat): array
    {
        $this->skipRender();

        return ['galat' => $galat];
    }
}
