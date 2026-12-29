<?php

namespace App\Modules\DiagReagents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.04 One item used for a test, planned and taken. Written only by Support\Uses. Added by hand (batch 45). */
class ReagentUseLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'diag_reagent_use_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['planned_qty' => 'decimal:3', 'planned_base' => 'decimal:3', 'qty' => 'decimal:3', 'qty_base' => 'decimal:3', 'cost_paisa' => 'integer', 'line_no' => 'integer'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(DiagTest::class, 'test_id')->withoutGlobalScope('business');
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
