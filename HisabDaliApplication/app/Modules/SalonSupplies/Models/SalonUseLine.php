<?php

namespace App\Modules\SalonSupplies\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.05 One item used for a service, planned and taken. Written only by Support\Usage. Added by hand (batch 26). */
class SalonUseLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_use_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['planned_qty' => 'decimal:3', 'planned_base' => 'decimal:3', 'qty' => 'decimal:3', 'qty_base' => 'decimal:3', 'cost_paisa' => 'integer', 'line_no' => 'integer'];
    }

    public function useRow(): BelongsTo
    {
        return $this->belongsTo(SalonUse::class, 'use_id')->withoutGlobalScope('business');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
