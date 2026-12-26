<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Pengaman: tes menghapus isi database, jadi hanya boleh berjalan di database *_test.
     */
    public function createApplication(): Application
    {
        // Halaman survei didaftarkan saat panel dibangun, jadi gerbangnya harus diatur sebelum aplikasi dibuat.
        // Tes dengan grup "survei-aktif" berjalan dengan survei menyala, tes lain dengan survei mati.
        $survei = in_array('survei-aktif', $this->groups(), true) ? 'true' : 'false';
        $_ENV['PIKAT_SURVEI'] = $_SERVER['PIKAT_SURVEI'] = $survei;
        putenv("PIKAT_SURVEI={$survei}");

        // Ruang demo (P35): scope, rute, dan jadwalnya dipasang saat boot, jadi gerbangnya juga diatur di sini.
        $demo = in_array('ruang-demo', $this->groups(), true) ? 'true' : '';
        $_ENV['PIKAT_FITUR_DEMO'] = $_SERVER['PIKAT_FITUR_DEMO'] = $demo;
        putenv("PIKAT_FITUR_DEMO={$demo}");

        // Pengenalan siswa (P37): rute dan menunya dipasang saat boot. Grup "pengenalan-mati" berjalan dengan
        // PIKAT_PENGENALAN=false, tes lain dengan kunci kosong (bawaan: menyala).
        $pengenalan = in_array('pengenalan-mati', $this->groups(), true) ? 'false' : '';
        $_ENV['PIKAT_PENGENALAN'] = $_SERVER['PIKAT_PENGENALAN'] = $pengenalan;
        putenv("PIKAT_PENGENALAN={$pengenalan}");

        // Notifikasi real time (P43): rute dan pengaturannya dipasang saat boot. Mati di semua tes kecuali grup "realtime-aktif",
        // dan kuncinya selalu karangan, supaya tes tidak pernah memakai kunci atau container reverb dari .env.
        $realtime = [
            'PIKAT_REALTIME' => in_array('realtime-aktif', $this->groups(), true) ? 'true' : 'false',
            'REVERB_APP_ID' => 'id-tes', 'REVERB_APP_KEY' => 'kunci-publik-tes', 'REVERB_APP_SECRET' => 'rahasia-tes',
            'PIKAT_REALTIME_HOST' => '', 'PIKAT_REALTIME_PORT' => '', 'PIKAT_REALTIME_SKEMA' => '',
        ];
        foreach ($realtime as $kunci => $nilai) {
            $_ENV[$kunci] = $_SERVER[$kunci] = $nilai;
            putenv("{$kunci}={$nilai}");
        }

        $app = parent::createApplication();

        // Host tepercaya disimpan statis oleh PeriksaHost, jadi tes yang mengganti APP_ENV akan membocorkannya ke tes berikutnya.
        Request::setTrustedHosts([]);

        $database = $app['config']->get('database.connections.pgsql.database');

        if ($app['config']->get('database.default') !== 'pgsql' || ! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException("Tes dihentikan: database '{$database}' bukan database tes.");
        }

        return $app;
    }
}
