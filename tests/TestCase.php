<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Pengaman: RefreshDatabase menghapus SEMUA tabel sebelum test.
     * Test hanya boleh jalan kalau nama database diakhiri "_test"
     * (mis. lucky_cake_house_test), supaya database development XAMPP tidak terhapus
     * walaupun .env salah atau config sedang di-cache.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Test dibatalkan: database \"{$database}\" bukan database test (harus diakhiri _test). ".
                'Jalankan "php artisan config:clear" dan cek DB_DATABASE di phpunit.xml.'
            );
        }

        return parent::setUpTraits();
    }
}
