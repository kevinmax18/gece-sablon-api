<?php

namespace App\Http\Requests;

use App\Models\CategoryColor;
use App\Rules\NoHtml;
use Illuminate\Foundation\Http\FormRequest;

class CategoryColorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('nama'))) {
            $merge['nama'] = trim($this->input('nama'));
        }

        if (is_string($this->input('hex'))) {
            $merge['hex'] = CategoryColor::normalizeHex($this->input('hex'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $categoryId    = $this->route('category')?->id;
        $ignoreColorId = $this->route('color')?->id;

        return [
            'nama' => [
                'required',
                'string',
                'min:2',
                'max:40',
                NoHtml::strict(),
                function (string $attribute, mixed $value, \Closure $fail) use ($categoryId, $ignoreColorId) {
                    $q = CategoryColor::where('category_id', $categoryId)
                        ->whereRaw('LOWER(nama) = ?', [mb_strtolower(trim((string) $value))]);
                    if ($ignoreColorId !== null) {
                        $q->where('id', '!=', $ignoreColorId);
                    }
                    if ($q->exists()) {
                        $fail('Nama warna sudah digunakan pada kategori ini.');
                    }
                },
            ],
            'hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
