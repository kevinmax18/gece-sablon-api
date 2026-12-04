<?php

namespace App\Http\Requests;

use App\Models\CategorySize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategorySizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('label'))) {
            $this->merge([
                'label' => strtoupper(trim($this->input('label'))),
            ]);
        }
    }

    public function rules(): array
    {
        $categoryId   = $this->route('category')?->id;
        $ignoreSizeId = $this->route('size')?->id;

        return [
            'label' => [
                'required',
                'string',
                Rule::in(CategorySize::VALID_LABELS),
                function (string $attribute, mixed $value, \Closure $fail) use ($categoryId, $ignoreSizeId) {
                    $q = CategorySize::where('category_id', $categoryId)
                        ->whereRaw('UPPER(label) = ?', [strtoupper(trim((string) $value))]);
                    if ($ignoreSizeId !== null) {
                        $q->where('id', '!=', $ignoreSizeId);
                    }
                    if ($q->exists()) {
                        $fail('Label ukuran sudah digunakan pada kategori ini.');
                    }
                },
            ],
            'lebar_badan'    => ['required', 'integer', 'min:10', 'max:200'],
            'panjang_badan'  => ['required', 'integer', 'min:10', 'max:200'],
            'lengan_pendek'  => ['nullable', 'integer', 'min:10', 'max:200'],
            'lengan_panjang' => ['nullable', 'integer', 'min:10', 'max:200'],
            'lebar_bawah'    => ['nullable', 'integer', 'min:10', 'max:200'],
        ];
    }
}
