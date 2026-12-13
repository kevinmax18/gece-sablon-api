<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'nama_produk',
        'user_id',
        'role',
        'aksi',
        'perubahan',
        'created_at',
    ];

    protected $casts = [
        'perubahan' => 'array',
        'created_at' => 'datetime',
    ];
}
