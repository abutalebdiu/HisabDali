<?php

namespace App\Modules\RestOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\RestWaiters\Models\RestWaiter;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M82.02 An order: at a table, a parcel or a delivery. Written by App\Modules\RestOrders\Support\Orders only. Added by hand (batch 46). */
class RestOrder extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const TABLE = 'table';

    public const PARCEL = 'parcel';

    public const DELIVERY = 'delivery';

    public const KINDS = [self::TABLE, self::PARCEL, self::DELIVERY];

    public const OPEN = 'open';

    public const BILLED = 'billed';

    public const CANCELLED = 'cancelled';

    protected $table = 'rest_orders';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'token' => 'integer', 'number' => 'integer', 'guests' => 'integer', 'opened_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestOrderLine::class, 'order_id')->withoutGlobalScope('business')->orderBy('position')->orderBy('id');
    }

    /** Named restTable: "table" is the name of the table in the database. */
    public function restTable(): BelongsTo
    {
        return $this->belongsTo(RestTable::class, 'table_id')->withoutGlobalScope('business');
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(RestWaiter::class, 'waiter_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function slips(): HasMany
    {
        return $this->hasMany(RestSlip::class, 'order_id')->withoutGlobalScope('business')->orderBy('made_at')->orderBy('no');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('rest_orders.state', self::OPEN);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function atTable(): bool
    {
        return $this->kind === self::TABLE;
    }

    /** The number called out today: "২৩". */
    public function tokenText(): string
    {
        return Display::digits((string) $this->token);
    }

    /** "টেবিল ৫", "পার্সেল ২৩": what a cook and a waiter call it. No name of a guest. */
    public function place(): string
    {
        return $this->atTable() ? (string) $this->restTable?->title() : __('rest_orders.kinds.'.$this->kind).' '.$this->tokenText();
    }

    /** "অর্ডার ২৩ (টেবিল ৫)" */
    public function label(): string
    {
        return __('rest_orders.one', ['n' => $this->tokenText()]).($this->atTable() ? ' ('.$this->place().')' : ' ('.__('rest_orders.kinds.'.$this->kind).')');
    }

    /** What is not on a bill yet, in paisa. Needs lines. */
    public function owedPaisa(): int
    {
        return (int) $this->lines->sum(fn (RestOrderLine $l) => $l->open() * $l->price_paisa);
    }

    /** All that stands, billed or not, in paisa. Needs lines. */
    public function foodPaisa(): int
    {
        return (int) $this->lines->sum(fn (RestOrderLine $l) => $l->live() * $l->price_paisa);
    }

    /** Food that still has to be sent to the kitchen. Needs lines. */
    public function unsent(): int
    {
        return $this->state === self::CANCELLED ? 0 : (int) $this->lines->sum(fn (RestOrderLine $l) => $l->unsent());
    }

    public function auditType(): string
    {
        return 'rest_order';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
