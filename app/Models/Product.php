<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'name',
        'category_id',
        'material',
        'description',
        'base_price',
        'image_path',
        'is_active',
    ];

    protected $casts = ['base_price' => 'integer', 'is_active' => 'boolean'];

    protected $appends = ['category', 'category_name', 'catatan_ukuran'];

    /** Konversi nama kategori menjadi slug lama (mis. "Kaos Custom" -> "kaos_custom"). */
    public static function slugFromNama(string $nama): string
    {
        return strtolower(str_replace(' ', '_', trim($nama)));
    }

    public function kategori()  { return $this->belongsTo(Category::class, 'category_id'); }
    public function materials() { return $this->hasMany(ProductMaterial::class); }
    public function colors()    { return $this->hasMany(ProductColor::class); }
    public function sizes()     { return $this->hasMany(ProductSize::class); }

    public function getCategoryAttribute(): ?string
    {
        return $this->kategori ? self::slugFromNama($this->kategori->nama) : null;
    }

    public function getCategoryNameAttribute(): ?string
    {
        return $this->kategori?->nama;
    }

    public function getCatatanUkuranAttribute(): ?string
    {
        return $this->kategori?->catatan_ukuran;
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        if ($this->relationLoaded('sizes')) {
            $sorted = $this->sizes->sortBy(function (ProductSize $size) {
                $label = $size->relationLoaded('categorySize') && $size->categorySize
                    ? $size->categorySize->label
                    : (string) $size->label;

                return [CategorySize::sortRank($label), $size->category_size_id ?? $size->id];
            })->values();

            $array['sizes'] = $sorted->map(fn (ProductSize $s) => $s->toArray())->all();
        }

        return $array;
    }
}
