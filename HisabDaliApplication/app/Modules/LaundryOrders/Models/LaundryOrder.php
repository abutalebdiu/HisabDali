<?php

namespace App\Modules\LaundryOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M43.01 Clothes taken in; its operation (LO-…) has the same key. Written by
 * App\Modules\LaundryOrders\Support\Orders; the state after intake by
 * App\Modules\LaundryWork\Support\Work, bill_id by LaundryBills. Added by
 * hand (batch 27).
 */
class LaundryOrder extends Model
{
    use BelongsToBusiness;

    /** Taken in, being worked on, ready, given back, called off. */
    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const READY = 'ready';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::READY, self::DELIVERED, self::CANCELLED];

    /** The clothes are still here. */
    public const OPEN = [self::PLANNED, self::ACTIVE, self::READY];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'serial' => 'integer', 'last_no' => 'integer', 'taken_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'taken_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
            // Written by LaundryWork (M43.03).
            'ready_at' => 'immutable_datetime', 'delivered_at' => 'immutable_datetime',
            'express' => 'boolean', 'express_paisa' => 'integer', 'goods_paisa' => 'integer', 'carry_paisa' => 'integer', 'discount_paisa' => 'integer', 'total_paisa' => 'integer',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LaundryLine::class, 'order_id')->withoutGlobalScope('business')->orderBy('position');
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(LaundryPiece::class, 'order_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(LaundryPhoto::class, 'order_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "১২৩": what people say and what the tags begin with. */
    public function number(): string
    {
        return Display::digits((string) $this->serial);
    }

    /** "LO-26-LND0-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    /** The customer's name, or "অর্ডার ১২৩" when none was given. */
    public function name(): string
    {
        return filled($this->customer_name) ? (string) $this->customer_name : (string) __('laundry_orders.no_name', ['n' => $this->number()]);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function isBilled(): bool
    {
        return $this->bill_id !== null;
    }

    /** The day (or the hour, where one was agreed) is over and it is not ready yet. */
    public function isLate(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE], true)
            && ($this->due_at !== null ? $this->due_at->lessThan(CarbonImmutable::now()) : $this->due_on->toDateString() < CarbonImmutable::now('Asia/Dhaka')->toDateString());
    }

    /** "২৫ ডিসেম্বর ২০২৬, সন্ধ্যা ৬:০০" */
    public function dueText(): string
    {
        return Display::date($this->due_on).($this->due_at === null ? '' : ', '.\App\Modules\LaundryPrices\Support\LaundryWords::time($this->due_at));
    }

    /** Audit log subject type; the same as the order's operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
