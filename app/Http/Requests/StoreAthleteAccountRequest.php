<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreAthleteAccountRequest extends FormRequest
{
    /**
     * CB-1. Otorisasi dilakukan di sini, bukan di controller, supaya peran yang
     * tidak berhak mendapat 403 dan tidak pernah sampai ke tahap validasi.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('createAccount', $this->route('athlete')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'required', 'string', 'email', 'max:255',
                'unique:users,email',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->route('athlete')->user()->exists()) {
                        $fail('Atlet ini sudah punya akun.');
                    }
                },
            ],
        ];
    }
}
