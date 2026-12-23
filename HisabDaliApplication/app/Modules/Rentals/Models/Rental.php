<?php

namespace App\Modules\Rentals\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M39.01 A vehicle rented out; its operation (RB-…) has the same key. Written only by App\Modules\Rentals\Support. Added by hand (batch 24). */
class Rental extends Model
{
    use BelongsToBusiness;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const RETURNED = 'returned';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /** The vehicle is held. */
    public const HOLDS = [self::PLANNED, self::ACTIVE];

    public const UNITS = ['hour', 'half', 'day', 'whole'];

    protected $primaryKey = 'operation_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'from_at' => 'immutable_datetime', 'to_at' => 'immutable_datetime', 'out_at' => 'immutable_datetime', 'back_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime', 'late_told_at' => 'immutable_datetime', 'papers_seen_at' => 'immutable_datetime',
            'units' => 'float', 'rate_paisa' => 'integer', 'rent_paisa' => 'integer', 'km_included' => 'integer', 'extra_km_paisa' => 'integer', 'extra_hour_paisa' => 'integer',
            'with_driver' => 'boolean', 'advance_asked_paisa' => 'integer', 'deposit_asked_paisa' => 'integer',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(RentalCharge::class, 'operation_id', 'operation_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'invoice_voucher_id')->withoutGlobalScope('business');
    }

    public function papersSeer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'papers_seen_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The bill stands. */
    public function isBilled(): bool
    {
        return $this->invoice_voucher_id !== null;
    }

    /** Out and not back at the agreed time. */
    public function isLate(): bool
    {
        return $this->state === self::ACTIVE && $this->to_at->isPast();
    }

    /** "RB-26-SRV0-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    /** Audit log subject type; the same as the booking's operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
