<?php

namespace App\Modules\GearHires\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EventGears\Models\EventGear;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M68.05 One thing of a hire: how many, for what rent (as it stood that day), what went and what came back. Added by hand (batch 41). */
class GearHireLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Rent by the day, or once for the whole hire. */
    public const DAY = 'day';

    public const WHOLE = 'hire';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return array_fill_keys(['position', 'list_paisa', 'rate_paisa', 'worth_paisa', 'qty', 'out_qty', 'whole', 'broken', 'missing', 'paisa', 'damage_paisa'], 'integer');
    }

    public function hire(): BelongsTo
    {
        return $this->belongsTo(GearHire::class, 'hire_id')->withoutGlobalScope('business');
    }

    public function gear(): BelongsTo
    {
        return $this->belongsTo(EventGear::class, 'gear_id')->withoutGlobalScope('business');
    }

    /** What really went, or what was promised as long as it did not go. */
    public function count(): int
    {
        return $this->out_qty ?? $this->qty;
    }

    /** Still with the customer. */
    public function still(): int
    {
        return (int) $this->out_qty - $this->whole - $this->broken - $this->missing;
    }

    public function gone(): int
    {
        return $this->broken + $this->missing;
    }

    /** What broken and missing ones would cost by the price that was typed; null when none was. */
    public function worth(): ?int
    {
        return $this->worth_paisa === null ? null : $this->worth_paisa * $this->gone();
    }

    /** "২০০ পিস" */
    public function shown(int $n): string
    {
        return EventGear::number($n, (string) $this->unit);
    }
}
