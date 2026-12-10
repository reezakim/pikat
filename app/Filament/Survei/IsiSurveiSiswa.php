<?php

namespace App\Filament\Survei;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** /siswa/survei. Didaftarkan di panel siswa hanya bila survei menyala (StudentPanelProvider). */
class IsiSurveiSiswa extends Page
{
    use MengisiSurvei;

    public const PERAN = ['siswa'];

    protected static ?string $title = 'Survei evaluasi';

    protected static ?string $navigationLabel = 'Survei';

    protected static ?string $slug = 'survei';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.survei.isi';
}
