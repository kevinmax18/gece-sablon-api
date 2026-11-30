<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WelcomeSlide extends Model
{
    protected $table = 'welcome_slides';

    protected $fillable = ['image_path', 'judul', 'urutan', 'aktif'];

    protected $casts = [
        'urutan' => 'integer',
        'aktif'  => 'boolean',
    ];
}
