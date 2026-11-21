<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    /**
     * Temuan S-3: semua respons web harus membawa header keamanan dasar.
     */
    public function test_respons_web_membawa_header_keamanan(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');

        $this->assertStringContainsString(
            "frame-ancestors 'none'",
            $response->headers->get('Content-Security-Policy')
        );
    }

    /**
     * Temuan I-1: rute bawaan storage/{path} tidak boleh terdaftar lagi.
     */
    public function test_rute_storage_bawaan_tidak_terdaftar(): void
    {
        $this->assertFalse(
            app('router')->has('storage.local'),
            'Rute storage.local masih aktif; disk local seharusnya serve => false.'
        );

        $this->assertFalse(
            app('router')->has('storage.local.upload'),
            'Rute storage.local.upload masih aktif; disk local seharusnya serve => false.'
        );
    }
}
