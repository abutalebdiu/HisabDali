<?php

namespace App\Modules\GarageJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M84.02 A job card of a garage; its operation (GC-…) has the same key.
 * Written by App\Modules\GarageJobs\Support\Jobs, its steps by Steps, its
 * lines by Lines, what the customer agreed to by Consents, its money by
 * App\Modules\GarageBills. Added by hand (batch 47).
 */
class GarageJob extends Model
{
    use BelongsToBusiness;

    /** states (as the operation): taken in, being worked on, ready to go back, handed back, called off. */
    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const READY = 'ready';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::READY, self::DELIVERED, self::CANCELLED];

    /** The vehicle is in the garage. */
    public const OPEN = [self::PLANNED, self::ACTIVE, self::READY];

    /** steps: where the work is; "ready", "delivered" and "cancelled" are called as the states. */
    public const TAKEN = 'taken';

    public const LOOKING = 'looking';

    public const WAITING_YES = 'waiting_yes';

    public const WORKING = 'working';

    public const WAITING_PARTS = 'waiting_parts';

    /** Before it is ready, in the order of the work. */
    public const WORK = [self::TAKEN, self::LOOKING, self::WAITING_YES, self::WORKING, self::WAITING_PARTS];

    /** outcomes: the work was done, or the customer did not want it. */
    public const DONE = 'done';

    public const REFUSED = 'refused';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'serial' => 'integer', 'free' => 'boolean', 'km' => 'integer', 'taken_at' => 'immutable_datetime', 'promised_on' => 'date:Y-m-d',
            'ready_at' => 'immutable_datetime', 'delivered_on' => 'date:Y-m-d', 'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(GarageVehicle::class, 'vehicle_id')->withoutGlobalScope('business');
    }

    /** The customer of this job, also when the vehicle is somebody else's by now. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** The job of the first time, when the work came back. */
    public function earlier(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScope('business');
    }

    public function again(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->withoutGlobalScope('business')->orderBy('serial');
    }

    public function problems(): HasMany
    {
        return $this->hasMany(GarageJobProblem::class, 'job_id')->withoutGlobalScope('business')->orderBy('position')->orderBy('id');
    }

    /** All of them, those that were dropped too: Lines::of() gives those that stand. */
    public function lines(): HasMany
    {
        return $this->hasMany(GarageJobLine::class, 'job_id')->withoutGlobalScope('business')->orderBy('position')->orderBy('id');
    }

    public function consents(): HasMany
    {
        return $this->hasMany(GarageJobConsent::class, 'job_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(GarageJobMove::class, 'job_id')->withoutGlobalScope('business')->orderBy('made_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "১২৩"; with a language in its digits whatever the page speaks (for papers and the change log). */
    public function number(?string $locale = null): string
    {
        $number = (string) $this->serial;

        return match ($locale) {
            null => Display::digits($number),
            'bn' => strtr($number, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']),
            default => $number,
        };
    }

    /** "GC-26-…-0007" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    /** The customer. */
    public function name(): string
    {
        return (string) $this->party?->name;
    }

    /** The day it was taken in, in Dhaka, as Y-m-d. */
    public function takenOn(): string
    {
        return $this->taken_at->setTimezone('Asia/Dhaka')->toDateString();
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** Not ready yet. */
    public function working(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE], true);
    }

    public function refused(): bool
    {
        return $this->outcome === self::REFUSED;
    }

    /** The promised day is over and it is not ready yet. */
    public function isLate(): bool
    {
        return $this->working() && $this->promised_on !== null && $this->promised_on->toDateString() < CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Days in the garage, the first one counted: until it was handed back, or today. */
    public function days(): int
    {
        $until = $this->delivered_on?->toDateString() ?? CarbonImmutable::now('Asia/Dhaka')->toDateString();

        return 1 + max(0, (int) CarbonImmutable::parse($this->takenOn())->diffInDays(CarbonImmutable::parse($until)));
    }

    /** Audit log subject type; the same as the operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
