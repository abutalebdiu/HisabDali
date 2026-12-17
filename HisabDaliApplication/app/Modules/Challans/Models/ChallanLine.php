<?php

namespace App\Modules\Challans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M12.09 One line of a delivery challan (no price). Added by hand.
 */
class ChallanLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'challan_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty' => 'decimal:3',
        ];
    }

    public function challan(): BelongsTo
    {
        return $this->belongsTo(Challan::class, 'challan_id')->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function qtyMilli(): int
    {
        return Num::parse((string) $this->qty, Num::QTY);
    }

    public function unitLabel(?string $lang = null): string
    {
        $unit = $this->unit;

        if (! $unit) {
            return '';
        }

        return (string) (($lang ?? app()->getLocale()) === 'en' ? ($unit->symbol_en ?: $unit->name_en) : ($unit->symbol_bn ?: $unit->name_bn));
    }
}
