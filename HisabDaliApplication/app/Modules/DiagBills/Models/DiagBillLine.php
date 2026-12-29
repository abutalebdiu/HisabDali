<?php

namespace App\Modules\DiagBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\DiagTests\Models\DiagTest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M77.02 One test of a bill, its name and price as they were. ready_at and
 * handed_at say where the papers are, never what is in them; they are written
 * by App\Modules\DiagReady (M77.05), all the rest by Support\Bills. A line of
 * a bill that is taken back is dropped too, so "on" always counts. Added by
 * hand (batch 45).
 */
class DiagBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ON = 'on';

    public const DROPPED = 'dropped';

    protected $table = 'diag_bill_lines';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ON, 'less_paisa' => 0];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'price_paisa' => 'integer', 'less_paisa' => 'integer', 'dropped_at' => 'datetime', 'ready_at' => 'datetime', 'handed_at' => 'datetime'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DiagBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(DiagTest::class, 'test_id')->withoutGlobalScope('business');
    }

    /** Tests that stand. */
    public function scopeOn(Builder $query): Builder
    {
        return $query->where('diag_bill_lines.state', self::ON);
    }

    public function isOn(): bool
    {
        return $this->state === self::ON;
    }

    /** Price without its share of the discount. */
    public function net(): int
    {
        return $this->price_paisa - $this->less_paisa;
    }
}
