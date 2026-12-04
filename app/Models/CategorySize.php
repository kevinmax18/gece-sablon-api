<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CategorySize extends Model
{
    public const VALID_LABELS = [
        'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL', 'XXL', 'XXXL',
    ];

    public const LABEL_ORDER = [
        'S'    => 1,
        'M'    => 2,
        'L'    => 3,
        'XL'   => 4,
        '2XL'  => 5,
        'XXL'  => 5,
        '3XL'  => 6,
        'XXXL' => 6,
        '4XL'  => 7,
        '5XL'  => 8,
    ];

    protected $fillable = [
        'category_id',
        'label',
        'lebar_badan',
        'panjang_badan',
        'lengan_pendek',
        'lengan_panjang',
        'lebar_bawah',
    ];

    protected $hidden = ['category_id', 'created_at', 'updated_at'];

    protected $casts = [
        'lebar_badan'    => 'integer',
        'panjang_badan'  => 'integer',
        'lengan_pendek'  => 'integer',
        'lengan_panjang' => 'integer',
        'lebar_bawah'    => 'integer',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function productSizes()
    {
        return $this->hasMany(ProductSize::class, 'category_size_id');
    }

    public static function sortRank(string $label): int
    {
        return self::LABEL_ORDER[strtoupper(trim($label))] ?? 99;
    }

    public static function sortCollection(Collection $sizes): Collection
    {
        return $sizes->sortBy(fn ($s) => [self::sortRank((string) $s->label), $s->id])->values();
    }
}
