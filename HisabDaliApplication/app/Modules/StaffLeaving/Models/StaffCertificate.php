<?php

namespace App\Modules\StaffLeaving\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.11 A paper given to an employee: draft ─▶ given ─▶ cancelled. Once given its words are texts. Written only by Certificates. Added by hand (batch 26). */
class StaffCertificate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const GIVEN = 'given';

    public const CANCELLED = 'cancelled';

    public const EXPERIENCE = 'experience';

    public const WORKING = 'working';

    public const NO_DUES = 'no_dues';

    public const KINDS = [self::EXPERIENCE, self::WORKING, self::NO_DUES];

    /** Neutral sentences a person may choose (lang staff_certificates.conduct_texts). */
    public const CONDUCT = ['duties', 'on_time', 'together', 'learned'];

    protected $table = 'staff_certificates';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'texts' => '{}'];

    protected function casts(): array
    {
        return ['from_day' => 'date:Y-m-d', 'to_day' => 'date:Y-m-d', 'given_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime', 'texts' => JsonObject::class];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    public function isGiven(): bool
    {
        return $this->state === self::GIVEN;
    }

    public function auditType(): string
    {
        return 'staff_certificate';
    }

    public function auditLabel(): string
    {
        return trim($this->number.' '.$this->getAttribute('name'));
    }
}
