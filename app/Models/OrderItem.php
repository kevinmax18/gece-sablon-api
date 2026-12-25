<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'material_name',
        'color_name',
        'size_label',
        'print_size_id',
        'ukuran_sablon',
        'quantity',
        'unit_price',
    ];
}
