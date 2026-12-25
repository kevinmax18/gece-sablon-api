<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintSize extends Model
{
    protected $fillable = [
        'nama',
        'keterangan',
        'urutan',
        'aktif',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'aktif'  => 'boolean',
    ];
}
