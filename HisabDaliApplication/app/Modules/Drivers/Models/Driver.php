<?php

namespace App\Modules\Drivers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Document;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M37.02 Somebody who drives a vehicle of the business: a party with the
 * role "driver" (name and mobile are the party's) and what is kept next to
 * it. Written only by App\Modules\Drivers\Support\Drivers.
 *
 *     active ─(leaves)─▶ left ─(drives again)─▶ active
 *
 * nid, licence, address, birth_date and emergency_mobile read and write as
 * plain text and are encrypted in the table. Added by hand (batch 21).
 */
class Driver extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const ACTIVE = 'active';

    public const LEFT = 'left';

    public const STATUSES = [self::ACTIVE, self::LEFT];

    public const LICENCE_CLASSES = ['light', 'medium', 'heavy', 'motorcycle', 'three_wheeler'];

    protected $table = 'drivers';

    protected $guarded = ['*'];

    protected $attributes = ['status' => self::ACTIVE];

    protected function casts(): array
    {
        return ['joined_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d', 'licence_ends_on' => 'date:Y-m-d', 'agreed_on' => 'date:Y-m-d', 'licence_pro' => 'boolean', 'purged_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function guarantors(): HasMany
    {
        return $this->hasMany(DriverGuarantor::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(DriverPaper::class)->withoutGlobalScope('business');
    }

    public function duties(): HasMany
    {
        return $this->hasMany(VehicleDuty::class)->withoutGlobalScope('business');
    }

    public function licenceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'licence_document_id')->withoutGlobalScope('business');
    }

    public function agreedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agreed_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('drivers.status', self::ACTIVE);
    }

    /** By name or the last digits of the mobile. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->whereHas('party', fn (Builder $p) => $p->search($term));
    }

    public function isLeft(): bool
    {
        return $this->status === self::LEFT;
    }

    public function displayName(): string
    {
        return (string) $this->party?->name;
    }

    /** Something is written about a licence. */
    public function hasLicence(): bool
    {
        return $this->licence_last4 !== null || $this->licence_ends_on !== null;
    }

    public function auditType(): string
    {
        return 'driver';
    }

    public function auditLabel(): string
    {
        return $this->displayName();
    }
}
