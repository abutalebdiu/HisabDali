<?php

namespace App\Modules\FuelLogs\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Document;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M40.02 One time a vehicle was filled or charged. Written only by App\Modules\FuelLogs\Support\Fills. Added by hand (batch 25). */
class FuelFill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Paid from an account of the business, now. */
    public const NOW = 'now';

    /** Owed to the pump. */
    public const CREDIT = 'credit';

    /** Out of the money the driver took along: a cost when that is settled. */
    public const ROAD = 'road';

    /** The driver's own money: no cost of the business. */
    public const DRIVER = 'driver';

    /** Out of the own stock. */
    public const STOCK = 'stock';

    /** The cost was written before, on another page. */
    public const WRITTEN = 'written';

    public const PAID = [self::NOW, self::CREDIT, self::ROAD, self::DRIVER, self::STOCK, self::WRITTEN];

    /** No voucher is made with these. */
    public const ELSEWHERE = [self::ROAD, self::DRIVER, self::WRITTEN];

    protected $table = 'fuel_fills';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['filled_on' => 'date:Y-m-d', 'filled_at' => 'immutable_datetime', 'qty' => 'float', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer', 'value' => 'float',
            'is_full' => 'boolean', 'missed_before' => 'boolean', 'meter_broken' => 'boolean', 'voucher_own' => 'boolean', 'voucher_whole' => 'boolean',
            'checked_at' => 'immutable_datetime', 'told_at' => 'immutable_datetime', 'undone_at' => 'immutable_datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function voucherLine(): BelongsTo
    {
        return $this->belongsTo(VoucherLine::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('fuel_fills.undone_at');
    }

    /** Fuel the business paid for whose cost is in no voucher that stands (road money not settled, an expense taken back). */
    public function scopeUnwritten(Builder $query): Builder
    {
        return $query->standing()->whereIn('fuel_fills.paid_by', [self::ROAD, self::WRITTEN])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vouchers as fv')->whereColumn('fv.id', 'fuel_fills.voucher_id')->where('fv.status', Voucher::POSTED));
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /** Its cost is in the books now. Needs voucher. */
    public function isInBooks(): bool
    {
        return ! $this->isUndone() && $this->voucher !== null && $this->voucher->status === Voucher::POSTED;
    }

    /** An expense written elsewhere can (again) be named for it. Needs voucher. */
    public function mayLink(): bool
    {
        return ! $this->isUndone() && ! $this->voucher_own && ! $this->isInBooks();
    }

    /** The pump, by its party or its name. */
    public function pump(): ?string
    {
        return $this->party?->name ?? $this->pump_name;
    }

    public function auditType(): string
    {
        return 'fuel_fill';
    }

    public function auditLabel(): string
    {
        return $this->kind.' '.$this->qty.' '.$this->filled_on?->toDateString();
    }
}
