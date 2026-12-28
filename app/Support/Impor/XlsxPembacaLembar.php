<?php

namespace App\Support\Impor;

/** Isi satu lembar .xlsx, dibaca lewat alamat sel seperti "J4". */
class XlsxPembacaLembar
{
    /**
     * @param  array<string, float|string>  $nilai
     * @param  array<string, string>  $rumus
     */
    public function __construct(private array $nilai, private array $rumus) {}

    /** Nilai tersimpan: angka, teks, atau null bila sel kosong atau galat. */
    public function nilai(string $ref): float|string|null
    {
        return $this->nilai[$ref] ?? null;
    }

    /** Teks rumus tanpa tanda sama dengan, atau null bila sel bukan rumus. */
    public function rumus(string $ref): ?string
    {
        return $this->rumus[$ref] ?? null;
    }
}
