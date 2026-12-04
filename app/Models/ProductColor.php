<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductColor extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function categoryColor()
    {
        return $this->belongsTo(CategoryColor::class, 'category_color_id');
    }

    public function toArray(): array
    {
        $cc = $this->relationLoaded('categoryColor') ? $this->categoryColor : null;

        return [
            'id'   => $cc ? $cc->id : $this->category_color_id,
            'nama' => $cc ? $cc->nama : $this->name,
            'hex'  => $cc ? $cc->hex : $this->hex,
        ];
    }
}
