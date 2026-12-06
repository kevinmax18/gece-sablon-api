<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public function __construct(
        private readonly ?string $email = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Kata sandi harus 8–72 karakter serta mengandung huruf kecil, huruf besar, angka, dan simbol.');

            return;
        }

        if (mb_strlen($value) > 72) {
            $fail('Kata sandi maksimal 72 karakter.');

            return;
        }

        if (
            $this->email !== null
            && trim($this->email) !== ''
            && mb_strtolower(trim($value)) === mb_strtolower(trim($this->email))
        ) {
            $fail('Kata sandi tidak boleh sama dengan email.');

            return;
        }

        if (
            mb_strlen($value) < 8
            || preg_match('/[a-z]/', $value) !== 1
            || preg_match('/[A-Z]/', $value) !== 1
            || preg_match('/[0-9]/', $value) !== 1
            || preg_match('/[^a-zA-Z0-9\s]/', $value) !== 1
        ) {
            $fail('Kata sandi harus 8–72 karakter serta mengandung huruf kecil, huruf besar, angka, dan simbol.');
        }
    }
}
