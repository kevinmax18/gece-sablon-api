<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoHtml implements ValidationRule
{
    public function __construct(
        private readonly bool $strict = true,
    ) {}

    public static function strict(): self
    {
        return new self(true);
    }

    public static function longText(): self
    {
        return new self(false);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if ($this->strict) {
            if (str_contains($value, '<') || str_contains($value, '>')) {
                $fail('Input tidak boleh mengandung karakter < atau >.');
            }

            return;
        }

        if (preg_match('/<(?:[a-zA-Z]|\/|!|\?)/', $value) === 1) {
            $fail('Input tidak boleh mengandung tag HTML.');
        }
    }
}
