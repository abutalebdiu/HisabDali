<?php

namespace App\Modules\Warranties\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Warranties\Support\Warranties;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M63.02 The warranty of one sold piece, or of a line whose goods have no
 * number, with the terms of the day of the sale. Written only by
 * Warranties\Support\Warranties. Added by hand (batch 38).
 */
class Warranty extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const VOID = 'void';

    protected $table = 'warranties';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ACTIVE];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'replace_until' => 'date', 'qty' => 'float', 'qty_back' => 'float'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SerialUnit::class, 'serial_unit_id')->withoutGlobalScope('business');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(ServiceCenter::class, 'service_center_id')->withoutGlobalScope('business');
    }

    /** runs, ended or void on a day (today when none is given). */
    public function standing(?string $on = null): string
    {
        return $this->state === self::VOID ? 'void' : ($this->ends_on->toDateString() >= ($on ?? Warranties::today()) ? 'runs' : 'ended');
    }

    public function auditType(): string
    {
        return 'warranty';
    }

    public function auditLabel(): string
    {
        return trim($this->item?->name.' '.$this->unit?->number);
    }
}
