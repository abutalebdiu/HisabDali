<?php

namespace App\Modules\ChargingGarage\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M40.04 One vehicle in one night of the garage. Written only by App\Modules\ChargingGarage\Support\Logs (and marked undone by ChargingKeeper). Added by hand (batch 26). */
class ChargingLog extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CHARGED = 'charged';

    /** Stood there for the night without charging. */
    public const PARKED = 'parked';

    /** Did not come. */
    public const ABSENT = 'absent';

    public const STATES = [self::CHARGED, self::PARKED, self::ABSENT];

    /** A vehicle of the business: no bill. */
    public const OWN = 'own';

    public const MONTH = 'month';

    protected $table = 'charging_logs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['night_on' => 'date:Y-m-d', 'turn' => 'integer', 'meter_before' => 'float', 'meter_after' => 'float', 'units' => 'float', 'rate_paisa' => 'integer', 'charge_paisa' => 'integer', 'parking_paisa' => 'integer',
            'amount_paisa' => 'integer', 'undone_at' => 'immutable_datetime'];
    }

    /** Rows that count. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('charging_logs.undone_at');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(ChargingVehicle::class, 'charging_vehicle_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /** What the prices of that day made; null = there was no price. */
    public function listPaisa(): ?int
    {
        return $this->charge_paisa === null ? null : $this->charge_paisa + $this->parking_paisa;
    }

    /** Money taken with it. */
    public function paidPaisa(): int
    {
        return (int) $this->voucher?->paid_paisa;
    }

    /** What went on account with it. */
    public function duePaisa(): int
    {
        return $this->amount_paisa - $this->paidPaisa();
    }

    /** "লাল ইজিবাইক · রহিম" */
    public function label(): string
    {
        return $this->vehicle_name.($this->bill_by === self::OWN ? ' · '.__('charging_vehicles.own') : ($this->party ? ' · '.$this->party->name : ''));
    }

    public function auditType(): string
    {
        return 'charging_log';
    }

    public function auditLabel(): string
    {
        return $this->vehicle_name.' · '.$this->night_on?->format('Y-m-d');
    }
}
