<?php

namespace App\Modules\PressStock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.04 One item of a PressUse, in its base unit; the spoilt ones are part of the quantity. Added by hand (batch 29). */
class PressUseLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'press_use_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty_base' => 'decimal:3', 'spoilt_base' => 'decimal:3', 'cost_paisa' => 'integer', 'line_no' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** Thousandths of the base unit. */
    public function milli(string $column = 'qty_base'): int
    {
        return Num::parse((string) $this->$column, Num::QTY);
    }
}
