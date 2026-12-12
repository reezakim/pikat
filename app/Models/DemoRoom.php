<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ruang demo satu pengunjung (P35): tiga akun dan semua transaksinya. Hanya App\Services\RuangDemo yang menulis,
 * kecuali kolom tur_* (P36) yang ditulis App\Services\TurRuang.
 */
class DemoRoom extends Model
{
    public $timestamps = false;

    protected $fillable = ['kode', 'created_at', 'last_active_at'];

    protected $attributes = ['tur_status' => 'baru'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'last_active_at' => 'datetime',
            'tur_pinjaman_id' => 'integer',
            'tur_permintaan_id' => 'integer',
            'tur_mulai_at' => 'datetime',
            'tur_selesai_at' => 'datetime',
        ];
    }
}
