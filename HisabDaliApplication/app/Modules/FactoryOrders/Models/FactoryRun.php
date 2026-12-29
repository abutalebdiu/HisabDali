<?php

namespace App\Modules\FactoryOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * M70.02 What was made for an order at one go: good and spoilt pieces. What
 * went into it stands on the lines of its voucher (factory_run), or on papers
 * of waste when nothing good came out. Written only by Support\FactoryRuns.
 * Added by hand (batch 41).
 */
class FactoryRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DONE = 'done';

    public const UNDONE = 'undone';

    /** Why pieces were spoilt. */
    public const REASONS = ['size', 'burnt', 'broken', 'material', 'other'];

    protected $table = 'factory_runs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(FactoryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Papers of waste of a run without a good piece. */
    public function wastes(): BelongsToMany
    {
        return $this->belongsToMany(StockEntry::class, 'factory_run_wastes', 'run_id', 'stock_entry_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }

    public function goodMilli(): int
    {
        return Num::parse((string) $this->good, Num::QTY);
    }

    public function spoiltMilli(): int
    {
        return Num::parse((string) $this->spoilt, Num::QTY);
    }

    public function auditType(): string
    {
        return 'factory_run';
    }

    public function auditLabel(): string
    {
        return (string) $this->order?->operation?->code;
    }
}
