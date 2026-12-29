<?php

namespace App\Modules\EduStudents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M73.01 One yes, or one taking back, of a guardian. A proof: rows are only
 * added, the database refuses changes too. Added by hand (batch 43); written
 * by Support\Consents only.
 */
class EduConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Keeping name, class and guardian. */
    public const DATA = 'data';

    /** SMS on dues and receipts. */
    public const SMS = 'sms';

    public const KINDS = [self::DATA, self::SMS];

    /** How a yes is given; a taking back may also come by phone. */
    public const HOWS = ['paper', 'present'];

    public const BACK_HOWS = ['paper', 'present', 'phone'];

    public const UPDATED_AT = null;

    protected $table = 'edu_consents';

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

    public function student(): BelongsTo
    {
        return $this->belongsTo(EduStudent::class, 'student_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
