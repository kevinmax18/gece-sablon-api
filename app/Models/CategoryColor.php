<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CategoryColor extends Model
{
    protected $fillable = ['category_id', 'nama', 'hex'];

    protected $hidden = ['category_id', 'created_at', 'updated_at'];

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function productColors()
    {
        return $this->hasMany(ProductColor::class, 'category_color_id');
    }

    public static function normalizeHex(string $hex): string
    {
        $clean = strtoupper(trim($hex));
        if ($clean !== '' && $clean[0] !== '#') {
            $clean = '#'.$clean;
        }

        return $clean;
    }
}
