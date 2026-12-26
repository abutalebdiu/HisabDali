<?php

namespace App\Modules\TailorOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M62.02 An order of a tailor; its operation (TO-…) has the same key. Written
 * by App\Modules\TailorOrders\Support\Orders, its state by
 * App\Modules\TailorWork\Support\Work, its money by TailorOrders\Support\
 * OrderMoney. Added by hand (batch 37).
 */
class TailorOrder extends Model
{
    use BelongsToBusiness;

    /** Taken, being sewn, ready, given out, called off. */
    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const READY = 'ready';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::READY, self::DELIVERED, self::CANCELLED];

    public const OPEN = [self::PLANNED, self::ACTIVE, self::READY];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'serial' => 'integer', 'last_no' => 'integer', 'taken_on' => 'date:Y-m-d', 'trial_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'taken_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime', 'delivered_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
            'urgent' => 'boolean', 'urgent_paisa' => 'integer', 'sewing_paisa' => 'integer', 'discount_paisa' => 'integer', 'total_paisa' => 'integer',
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
        return $this->hasMany(TailorLine::class, 'order_id')->withoutGlobalScope('business')->orderBy('position');
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(TailorPiece::class, 'order_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(TailorBill::class, 'order_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function clothVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'cloth_voucher_id')->withoutGlobalScope('business');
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

    /** "TO-26-…-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    public function name(): string
    {
        return (string) $this->party?->name;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** The day is over and it is not ready yet. */
    public function isLate(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE], true) && $this->due_on->toDateString() < CarbonImmutable::now('Asia/Dhaka')->toDateString();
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
