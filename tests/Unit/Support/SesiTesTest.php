<?php

namespace Tests\Unit\Support;

use App\Support\Tests\SesiTes;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class SesiTesTest extends TestCase
{
    public function test_tanda_perkiraan_dilepas_dari_nama_dan_tanggalnya_disembunyikan(): void
    {
        $r = SesiTes::rapikan((object) ['label' => 'Tes 1 (tanggal perkiraan)']);
        $s = ['label' => $r->label, 'tanggal' => Carbon::parse('2026-01-15'), 'perkiraan' => $r->perkiraan];

        $this->assertSame('Tes 1', $s['label']);
        $this->assertNull(SesiTes::tanggal($s));
        $this->assertSame('Tes 1', SesiTes::sebut($s));
        $this->assertSame('Tes 1', SesiTes::lengkap($s));
    }

    public function test_tanggal_asli_tetap_tampil(): void
    {
        $r = SesiTes::rapikan((object) ['label' => 'Tes 2']);
        $s = ['label' => $r->label, 'tanggal' => Carbon::parse('2026-04-15'), 'perkiraan' => $r->perkiraan];

        $this->assertSame('15 Apr 2026', SesiTes::tanggal($s));
        $this->assertSame('15 Apr 2026', SesiTes::sebut($s));
        $this->assertSame('Tes 2 · 15 Apr 2026', SesiTes::lengkap($s));
    }
}
