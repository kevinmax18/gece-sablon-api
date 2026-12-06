<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'order_id',
        'source',
        'type',
        'category',
        'amount',
        'description',
        'trx_date',
        'created_by',
    ];

    protected $casts = ['amount' => 'integer'];
}
