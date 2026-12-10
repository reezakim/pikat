<?php

namespace App\Notifications;

use App\Filament\Survei\Masukan;
use App\Models\SurveyResponse;
use App\Support\Survei\Sus;

/** Admin: ada respons survei evaluasi baru (P33). Tanpa nama responden: cukup peran dan skornya. */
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
        $sus = $this->respons->skor_sus === null ? '' : ', skor SUS '.Sus::tampil($this->respons->skor_sus);

        return "Survei evaluasi diisi dari akun {$peran}{$sus}.";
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
