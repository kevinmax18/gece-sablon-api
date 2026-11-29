<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = [];

    protected $casts = ['base_price' => 'integer', 'is_active' => 'boolean'];

    protected $appends = ['category', 'category_name'];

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
}
