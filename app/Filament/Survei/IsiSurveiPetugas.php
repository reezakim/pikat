<?php

namespace App\Filament\Survei;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** /admin/survei untuk Toolman dan Kaprog. Admin hanya membaca hasil di Masukan. Didaftarkan bila survei menyala. */
class IsiSurveiPetugas extends Page
{
    use MengisiSurvei;

    public const PERAN = ['toolman', 'kaprog'];

    protected static ?string $title = 'Survei evaluasi';

    protected static ?string $navigationLabel = 'Survei';

    protected static ?string $slug = 'survei';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.survei.isi';
}
