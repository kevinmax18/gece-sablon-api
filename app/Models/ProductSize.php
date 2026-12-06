<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductSize extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'category_size_id', 'label', 'extra_price'];

    protected $casts = [
        'extra_price' => 'integer',
    ];

    public function categorySize()
    {
        return $this->belongsTo(CategorySize::class, 'category_size_id');
    }

    public function toArray(): array
    {
        $cs = $this->relationLoaded('categorySize') ? $this->categorySize : null;

        return [
            'id'             => $cs ? $cs->id : $this->category_size_id,
            'label'          => $cs ? $cs->label : $this->label,
            'extra_price'    => (int) $this->extra_price,
            'lebar_badan'    => $cs?->lebar_badan,
            'panjang_badan'  => $cs?->panjang_badan,
            'lengan_pendek'  => $cs?->lengan_pendek,
            'lengan_panjang' => $cs?->lengan_panjang,
            'lebar_bawah'    => $cs?->lebar_bawah,
        ];
    }
}
