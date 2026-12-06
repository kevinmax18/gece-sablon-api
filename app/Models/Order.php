<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const PRODUCTION_STAGES = [
        'DESAIN_MOCKUP',
        'PENGADAAN_BAJU',
        'CETAK_DTF_MATERIAL',
        'PENYABLONAN',
        'PEMERIKSAAN_QC',
    ];

    public const ACTIVE_PRODUCTION_STATUSES = [
        'DITERIMA',
        'SEDANG_DIPROSES',
        'CETAK_DTF',
        'PRESSING',
        'SIAP_DIAMBIL',
    ];

    protected $fillable = [
        'code',
        'user_id',
        'created_via',
        'created_by',
        'customer_name',
        'customer_phone',
        'status',
        'total_price',
        'notes',
        'design_path',
        'shirt_arrived',
        'dtf_arrived',
        'ready_to_press',
        'production_updated_at',
        'production_updated_by',
    ];

    protected $casts = [
        'total_price'    => 'integer',
        'shirt_arrived'  => 'boolean',
        'dtf_arrived'    => 'boolean',
        'ready_to_press' => 'boolean',
    ];

    public function items()  { return $this->hasMany(OrderItem::class); }
    public function stages() { return $this->hasMany(ProductionStage::class)->orderBy('seq'); }
    public function logs()   { return $this->hasMany(ActivityLog::class)->orderByDesc('created_at'); }

    /**
     * Turunkan status pesanan dari data tahapan segar di database.
     * Tahapan aktif = tahapan pertama (berurutan seq) yang belum selesai.
     */
    public function deriveProductionStatus(): string
    {
        if (! in_array($this->status, self::ACTIVE_PRODUCTION_STATUSES, true)) {
            return $this->status;
        }

        $stages = $this->stages()->orderBy('seq')->get(['stage', 'seq', 'is_done']);
        if ($stages->isEmpty()) {
            return $this->status;
        }

        $activeStage = $stages->first(fn ($stage) => ! (bool) $stage->is_done);
        if ($activeStage === null) {
            return 'SIAP_DIAMBIL';
        }

        $hasDoneStage = $stages->contains(fn ($stage) => (bool) $stage->is_done);
        if (! $hasDoneStage && $this->status === 'DITERIMA') {
            return 'DITERIMA';
        }

        return match ($activeStage->stage) {
            'DESAIN_MOCKUP', 'PENGADAAN_BAJU' => 'SEDANG_DIPROSES',
            'CETAK_DTF_MATERIAL'              => 'CETAK_DTF',
            'PENYABLONAN', 'PEMERIKSAAN_QC'   => 'PRESSING',
            default                           => $this->status,
        };
    }
}
