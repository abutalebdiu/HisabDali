<?php

namespace App\Modules\ChamberPatients\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M76.01 One yes, or one taking back, of a patient (of the guardian for
 * somebody under 18). A proof: rows are only added, the database refuses
 * changes too. Written by Support\PatientConsents only. Added by hand
 * (batch 44).
 */
class ChamberConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Keeping name and mobile. */
    public const DATA = 'data';

    /** SMS on serials. */
    public const SMS = 'sms';

    public const KINDS = [self::DATA, self::SMS];

    public const HOWS = ['present', 'phone', 'paper'];

    public const BY = ['patient', 'guardian'];

    public const UPDATED_AT = null;

    protected $table = 'chamber_consents';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $never = fn () => throw new \LogicException('A consent is never changed or deleted.');
        static::updating($never);
        static::deleting($never);
    }

    protected function casts(): array
    {
        return ['given' => 'boolean', 'day' => 'date:Y-m-d'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
