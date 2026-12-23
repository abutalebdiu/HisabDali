<?php

namespace App\Modules\LaundryTrips\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M43.04 One way to a customer: to fetch clothes or to bring them back.
 * Written by App\Modules\LaundryTrips\Support\Trips, the money by TripMoney.
 * Added by hand (batch 27).
 */
class LaundryTrip extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FETCH = 'fetch';

    public const BRING = 'bring';

    public const KINDS = [self::FETCH, self::BRING];

    public const ASKED = 'asked';

    public const ON_WAY = 'on_way';

    public const DONE = 'done';

    public const NOT_HOME = 'not_home';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::ASKED, self::ON_WAY, self::DONE, self::NOT_HOME, self::CANCELLED];

    /** Somebody still has to go. */
    public const OPEN = [self::ASKED, self::ON_WAY, self::NOT_HOME];

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ASKED, 'fee_paisa' => 0, 'taken_paisa' => 0, 'received_paisa' => 0, 'open_money' => false, 'misses' => 0, 'sort' => 0, 'fee_typed' => false];

    protected function casts(): array
    {
        return [
            'no' => 'integer', 'day' => 'date:Y-m-d', 'fee_paisa' => 'integer', 'fee_typed' => 'boolean', 'sort' => 'integer', 'misses' => 'integer', 'taken_paisa' => 'integer', 'received_paisa' => 'integer', 'open_money' => 'boolean',
            'cleared_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime', 'settled_at' => 'immutable_datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(LaundryArea::class, 'area_id')->withoutGlobalScope('business');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(LaundryTripReceipt::class, 'trip_id')->withoutGlobalScope('business')->orderBy('received_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "LV-১২" */
    public function number(): string
    {
        return 'LV-'.Display::digits((string) $this->no);
    }

    public function isFetch(): bool
    {
        return $this->kind === self::FETCH;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function dayText(): string
    {
        return $this->day->toDateString();
    }

    public function name(): string
    {
        return filled($this->customer_name) ? (string) $this->customer_name : $this->number();
    }

    /** Who goes, as the page of the day keeps people apart: "p:<party>", "m:<membership>" or "". */
    public function who(): string
    {
        return match (true) {
            $this->worker_id !== null => 'p:'.$this->worker_id, $this->membership_id !== null => 'm:'.$this->membership_id, default => '',
        };
    }

    /** "সকাল ১০:০০ থেকে দুপুর ১২:০০", or "" when no time was agreed. */
    public function timeText(): string
    {
        return match (true) {
            $this->from_time !== null && $this->to_time !== null => (string) __('laundry_trips.between', ['from' => LaundryWords::time($this->from_time), 'to' => LaundryWords::time($this->to_time)]),
            $this->from_time !== null => (string) __('laundry_trips.after', ['from' => LaundryWords::time($this->from_time)]),
            $this->to_time !== null => (string) __('laundry_trips.before', ['to' => LaundryWords::time($this->to_time)]),
            default => '',
        };
    }

    /** Still with the person: what was taken at the door less what the counter got; below 0 the counter got more than was noted. */
    public function inHand(): int
    {
        return $this->taken_paisa - $this->received_paisa;
    }

    public function auditType(): string
    {
        return 'laundry_trip';
    }

    public function auditLabel(): string
    {
        return 'LV-'.$this->no;
    }
}
