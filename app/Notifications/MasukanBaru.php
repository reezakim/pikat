<?php

namespace App\Notifications;

use App\Filament\Survei\Masukan;
use App\Models\SurveyResponse;

/** Admin: ada respons survei evaluasi baru (P33). Tanpa nama responden: cukup peran dan hasil uji cobanya. */
class MasukanBaru extends PemberitahuanPikat
{
    public function __construct(public SurveyResponse $respons) {}

    public function judul(): string
    {
        return 'Masukan baru';
    }

    public function isi(): string
    {
        $peran = SurveyResponse::PERAN[$this->respons->peran_akun] ?? 'pengguna';
        $hasil = SurveyResponse::HASIL[$this->respons->hasil_uji] ?? null;

        return "Survei evaluasi diisi dari akun {$peran}".($hasil === null ? '.' : ', hasil uji coba: '.mb_strtolower($hasil).'.');
    }

    public function isiPush(): string
    {
        return 'Ada jawaban survei baru di menu Masukan.';
    }

    public function tautan(): string
    {
        return Masukan::getUrl(['tableAction' => 'lihat', 'tableActionRecord' => $this->respons->id], panel: 'admin');
    }

    protected function ikon(): string
    {
        return 'heroicon-o-chat-bubble-left-right';
    }

    protected function warna(): string
    {
        return 'info';
    }
}
