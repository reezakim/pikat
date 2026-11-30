<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Pages\ProfilSaya as BaseProfilSaya;
use UnitEnum;

class ProfilSaya extends BaseProfilSaya
{
    // Grup terakhir, supaya halaman kerja tetap menjadi halaman awal.
    protected static string|UnitEnum|null $navigationGroup = 'Akun';
}
