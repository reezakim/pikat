<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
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

        $app = parent::createApplication();

        $database = $app['config']->get('database.connections.pgsql.database');

        if ($app['config']->get('database.default') !== 'pgsql' || ! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException("Tes dihentikan: database '{$database}' bukan database tes.");
        }

        return $app;
    }
}
