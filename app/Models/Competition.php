<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu hari pertandingan satu cabor. Turnamen beberapa hari dicatat per hari.
 */
#[Fillable(['sport', 'match_date', 'name'])]
class Competition extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['match_date' => 'date'];
    }
}
