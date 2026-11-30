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
        $app = parent::createApplication();

        $database = $app['config']->get('database.connections.pgsql.database');

        if ($app['config']->get('database.default') !== 'pgsql' || ! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException("Tes dihentikan: database '{$database}' bukan database tes.");
        }

        return $app;
    }
}
