<?php

namespace App\Http\Requests;

use App\Models\PrintSize;
use App\Rules\NoHtml;
use Illuminate\Foundation\Http\FormRequest;

class PrintSizeRequest extends FormRequest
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

        if ($this->exists('keterangan')) {
            $val = $this->input('keterangan');
            $trimmed = is_string($val) ? trim($val) : $val;
            $merge['keterangan'] = ($trimmed === '' || $trimmed === null) ? null : $trimmed;
        }

        if ($this->has('aktif') && is_string($this->input('aktif'))) {
            $parsed = filter_var($this->input('aktif'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $merge['aktif'] = $parsed;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $ignoreId = $this->route('printSize')?->id;

        return [
            'nama' => [
                'required',
                'string',
                'min:2',
                'max:30',
                NoHtml::strict(),
                function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
                    if (! is_string($value)) {
                        return;
                    }

                    $q = PrintSize::whereRaw('LOWER(nama) = ?', [mb_strtolower(trim($value))]);
                    if ($ignoreId !== null) {
                        $q->where('id', '!=', $ignoreId);
                    }
                    if ($q->exists()) {
                        $fail('Nama ukuran sablon sudah digunakan.');
                    }
                },
            ],
            'keterangan' => ['nullable', 'string', 'max:80', NoHtml::strict()],
            'aktif'      => ['sometimes', 'boolean'],
        ];
    }
}
