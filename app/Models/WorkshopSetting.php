<?php

namespace App\Models;

use App\Rules\InvalidPhone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class WorkshopSetting extends Model
{
    protected $table = 'workshop_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public const CREATED_AT = null;

    protected $fillable = ['key', 'value'];

    /** Mengembalikan nomor WhatsApp workshop yang sudah dinormalisasi, atau null jika belum diset. */
    public static function normalizedWhatsapp(): ?string
    {
        if (! Schema::hasTable('workshop_settings')) {
            return null;
        }

        $raw = static::where('key', 'no_whatsapp')->value('value');
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $normalized = InvalidPhone::normalize($raw);

        return $normalized !== '' ? $normalized : null;
    }
}
