<?php

namespace App\Modules\DiagReagents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.04 What one test uses up on average. Written only by Support\TestSupplies. Added by hand (batch 45). */
class TestSupply extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'diag_test_supplies';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3'];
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
}
