<?php

namespace App\Modules\Travellers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use App\Support\Security\EncryptsSensitive;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M44.02 Somebody who travels with the agency. passport, visa, birth_on
 * (Y-m-d), mobile, emergency_mobile, vaccine_kind, vaccine_on,
 * vaccine_until, hajj_prereg, hajj_tracking and health_note read and write
 * as plain text and are encrypted in the table (config sensitive_fields).
 *
 * A page shows maskedSensitive('passport'); the whole number only on the
 * page behind service.travel.traveller.reveal, which writes it in the audit
 * log. Written only by Support\Travellers. Added by hand (batch 27).
 */
class Traveller extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const SEXES = ['m', 'f', 'x'];

    /** What the certificate says about the vaccine; unknown = not written there. */
    public const VACCINES = ['conjugate', 'polysaccharide', 'unknown'];

    /** Fields the agency has to have a reason to look at whole. */
    public const NUMBERS = ['passport', 'visa', 'hajj_prereg', 'hajj_tracking'];

    protected $table = 'travellers';

    protected $guarded = ['*'];

    protected $attributes = ['nationality' => 'Bangladeshi', 'active' => true];

    protected function casts(): array
    {
        return ['passport_issued_on' => 'date:Y-m-d', 'passport_until' => 'date:Y-m-d', 'visa_until' => 'date:Y-m-d', 'health_agreed_at' => 'datetime', 'cleared_at' => 'datetime', 'active' => 'boolean'];
    }

    /** The customer who books for this person. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('travellers.active', true);
    }

    /** Name for a list: the Bangla one on a Bangla page when it is written. */
    public function displayName(): string
    {
        return app()->getLocale() !== 'en' && filled($this->name_bn) ? (string) $this->name_bn : (string) $this->name;
    }

    /** Whole years on a day (today when not given), or null. */
    public function age(?string $on = null): ?int
    {
        if (blank($this->birth_on)) {
            return null;
        }

        $born = CarbonImmutable::parse($this->birth_on);
        $day = $on === null ? CarbonImmutable::now('Asia/Dhaka') : CarbonImmutable::parse($on);

        return $born->gt($day) ? null : (int) $born->diffInYears($day);
    }

    public function ageText(?string $on = null): string
    {
        $age = $this->age($on);

        return $age === null ? '—' : (string) __('travellers.years', ['n' => Display::number($age)]);
    }

    /** "ফাতেমা বেগম (•••• 4567)": the last four of the passport, never more. */
    public function label(): string
    {
        return $this->displayName().($this->passport_last4 ? ' (•••• '.$this->passport_last4.')' : '');
    }

    public function auditType(): string
    {
        return 'traveller';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
