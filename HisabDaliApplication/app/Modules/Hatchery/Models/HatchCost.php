<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.05 What was used for a round or for a group of brood fish: out of the own stock (voucher hatch_use), bought (expense), or only in words. Written only by Support\HatchCosts. Added by hand (batch 47). */
class HatchCost extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Out of the own stock. */
    public const STOCK = 'stock';

    /** Bought and used at once, paid or owed. */
    public const BOUGHT = 'bought';

    /** Only what it was and where it came from. */
    public const WORDS = 'words';

    public const SOURCES = [self::STOCK, self::BOUGHT, self::WORDS];

    public const KINDS = ['hormone', 'medicine', 'feed', 'brood', 'oxygen', 'electricity', 'labour', 'carriage', 'other'];

    /** What a store can hold. */
    public const GOODS = ['hormone', 'medicine', 'feed', 'oxygen', 'other'];

    protected $table = 'hatch_costs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'cost_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(HatchRun::class, 'hatch_run_id')->withoutGlobalScope('business');
    }

    public function brood(): BelongsTo
    {
        return $this->belongsTo(HatchBrood::class, 'hatch_brood_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function auditType(): string
    {
        return 'hatch_cost';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
