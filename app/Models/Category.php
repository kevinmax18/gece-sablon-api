<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = ['nama', 'catatan_ukuran'];

    public function products()
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    public function colors()
    {
        return $this->hasMany(CategoryColor::class, 'category_id')->orderBy('id');
    }

    public function sizes()
    {
        return $this->hasMany(CategorySize::class, 'category_id')->orderBy('id');
    }
}
