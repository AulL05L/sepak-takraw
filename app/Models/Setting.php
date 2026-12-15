<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Nilai konfigurasi yang boleh diubah pelatih tanpa deploy.
 *
 * Nilai disimpan sebagai JSON supaya tipe aslinya (int, float, bool, string)
 * kembali utuh saat dibaca. Ambang readiness yang jadi angka di naskah tesis
 * tidak boleh berubah tipe diam-diam karena lewat kolom string.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** @var array<string, mixed> */
    private static array $memo = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (! array_key_exists($key, self::$memo)) {
            $row = static::query()->where('key', $key)->first();
            self::$memo[$key] = $row?->value;
        }

        return self::$memo[$key] ?? $default;
    }

    /**
     * Memuat beberapa kunci sekaligus dalam satu query, supaya pembaca banyak
     * ambang tidak menambah satu query per kunci.
     *
     * @param  list<string>  $keys
     */
    public static function muat(array $keys): void
    {
        $belum = array_values(array_filter($keys, fn ($k) => ! array_key_exists($k, self::$memo)));
        if ($belum === []) {
            return;
        }
        $ada = static::query()->whereIn('key', $belum)->get()->keyBy('key');
        foreach ($belum as $k) {
            self::$memo[$k] = $ada->get($k)?->value;
        }
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by' => Auth::id()]
        );

        self::$memo[$key] = $value;
    }

    /**
     * Dipakai test dan perintah artisan yang mengubah setting lalu membacanya lagi.
     */
    public static function flushMemo(): void
    {
        self::$memo = [];
    }
}
