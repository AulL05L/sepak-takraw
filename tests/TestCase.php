<?php

namespace Tests;

use App\Models\Setting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak bergantung pada hasil `npm run build`. Tanpa ini, setiap
        // test yang merender layout gagal hanya karena manifest Vite belum ada.
        $this->withoutVite();

        // Setting memakai memo per proses. RefreshDatabase mengosongkan tabel,
        // jadi memonya harus ikut dikosongkan supaya tidak bocor antar test.
        Setting::flushMemo();
    }
}
