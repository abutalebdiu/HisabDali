<?php

namespace App\Modules\GarageReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M84.05 The next service of a vehicle. Written only by Support\Reminders. Added by hand (batch 47). */
class GarageReminder extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const DROPPED = 'dropped';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'likely_on' => 'date:Y-m-d', 'look_on' => 'date:Y-m-d', 'done_on' => 'date:Y-m-d', 'due_km' => 'integer', 'told_at' => 'immutable_datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(GarageVehicle::class, 'vehicle_id')->withoutGlobalScope('business');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function message(): HasOne
    {
        return $this->hasOne(GarageMessage::class, 'reminder_id')->withoutGlobalScope('business');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    /** The day is only worked out from the km he drives. */
    public function isGuess(): bool
    {
        return $this->look_on !== null && ($this->due_on === null || $this->look_on->lt($this->due_on));
    }

    /** "12-01-2027", "মিটারে 48,000 হলে", or both, as it was written down. */
    public function dueText(): string
    {
        return implode(' '.__('garage_reminders.or').' ', array_filter([$this->due_on === null ? null : Display::date($this->due_on), $this->due_km === null ? null : (string) __('garage_reminders.at_km', ['km' => Display::quantity($this->due_km)])]));
    }
}
