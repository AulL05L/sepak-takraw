<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak bergantung pada hasil `npm run build`. Tanpa ini, setiap
        // test yang merender layout gagal hanya karena manifest Vite belum ada.
        $this->withoutVite();
    }
}
