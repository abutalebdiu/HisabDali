<?php

namespace App\Modules\ChamberSerials\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Schedule;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPlaces\Support\Places;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M76.01 One serial of a day. Outside of the pages for names (Patients::named)
 * a patient is label() or plain() and nothing else: in the books, the change
 * log, notices and reports. Written by Support\Serials only. Added by hand
 * (batch 44).
 */
class ChamberSerial extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** new patient, old patient, showing a report: only the kind of visit. */
    public const KINDS = ['new', 'old', 'report'];

    public const BOOKED = 'booked';

    public const WAITING = 'waiting';

    public const IN = 'in';

    public const DONE = 'done';

    public const ABSENT = 'absent';

    public const CANCELLED = 'cancelled';

    /** Still to be seen. */
    public const OPEN = [self::BOOKED, self::WAITING, self::IN];

    /** Why it was cancelled: a fixed list, no free words. */
    public const WHY = ['patient', 'doctor', 'other'];

    protected $table = 'chamber_serials';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'number' => 'integer', 'by_phone' => 'boolean', 'came_at' => 'immutable_datetime', 'in_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withoutGlobalScope('business');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(ChamberPatient::class, 'patient_id')->withoutGlobalScope('business');
    }

    /** The visit this one comes after. */
    public function follows(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follows_id')->withoutGlobalScope('business');
    }

    /** Serials of a later day that come after this one. */
    public function followedBy(): HasMany
    {
        return $this->hasMany(self::class, 'follows_id')->withoutGlobalScope('business')->orderBy('day');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** "সিরিয়াল ৭" */
    public function label(?string $locale = null): string
    {
        return (string) __('chamber_serials.serial_no', ['n' => ChamberSettings::num($this->number, $locale)], $locale);
    }

    /** The chamber it was given at (M76.04), or null while the doctor has only one. */
    public function placeName(): ?string
    {
        return $this->place_id === null ? null : Places::name((string) $this->business_id, $this->place_id);
    }

    /** "সিরিয়াল ৭, ২৯-১২-২০২৬", of several chambers with the chamber: never a name of a person. */
    public function plain(?string $locale = null): string
    {
        return $this->label($locale).(($place = $this->placeName()) === null ? '' : ', '.$place).', '.ChamberSettings::num(Display::date($this->day), $locale);
    }

    public function auditType(): string
    {
        return 'chamber_serial';
    }

    public function auditLabel(): string
    {
        return $this->plain('bn');
    }
}
