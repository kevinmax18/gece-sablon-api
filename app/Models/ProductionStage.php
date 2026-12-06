<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionStage extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'stage', 'seq', 'is_done', 'done_at', 'updated_by'];
}
