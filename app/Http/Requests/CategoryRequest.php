<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Rules\NoHtml;
use Illuminate\Foundation\Http\FormRequest;

class CategoryRequest extends FormRequest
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

        if ($this->exists('catatan_ukuran')) {
            $val = $this->input('catatan_ukuran');
            $trimmed = is_string($val) ? trim($val) : $val;
            $merge['catatan_ukuran'] = ($trimmed === '' || $trimmed === null) ? null : $trimmed;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $ignoreId = $this->route('category')?->id;

        return [
            'nama' => [
                'required',
                'string',
                'min:2',
                'max:40',
                NoHtml::strict(),
                function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
                    $q = Category::whereRaw('LOWER(nama) = ?', [mb_strtolower(trim((string) $value))]);
                    if ($ignoreId !== null) {
                        $q->where('id', '!=', $ignoreId);
                    }
                    if ($q->exists()) {
                        $fail('Nama kategori sudah digunakan.');
                    }
                },
            ],
            'catatan_ukuran' => ['nullable', 'string', 'max:120', NoHtml::longText()],
        ];
    }
}
