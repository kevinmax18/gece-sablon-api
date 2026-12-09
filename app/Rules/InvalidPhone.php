<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class InvalidPhone implements ValidationRule
{
    public static function normalize(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $cleaned = preg_replace('/[\s\-()]+/', '', trim($raw)) ?? '';

        if (str_starts_with($cleaned, '+62')) {
            $cleaned = '0'.substr($cleaned, 3);
        } elseif (str_starts_with($cleaned, '62')) {
            $cleaned = '0'.substr($cleaned, 2);
        }

        return $cleaned;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^08[1-9][0-9]{7,11}$/', $value) !== 1) {
            $fail('Format nomor HP tidak valid. Gunakan nomor HP Indonesia yang valid (diawali 08 atau +62/628, 10–14 digit).');
        }
    }
}
