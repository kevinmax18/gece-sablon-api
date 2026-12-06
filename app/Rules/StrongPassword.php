<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Kata sandi minimal 8 karakter dan mengandung huruf dan angka.');

            return;
        }

        if (mb_strlen($value) > 72) {
            $fail('Kata sandi maksimal 72 karakter.');

            return;
        }

        if (
            mb_strlen($value) < 8
            || preg_match('/[a-zA-Z]/', $value) !== 1
            || preg_match('/[0-9]/', $value) !== 1
        ) {
            $fail('Kata sandi minimal 8 karakter dan mengandung huruf dan angka.');
        }
    }
}
