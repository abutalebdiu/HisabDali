<?php

namespace App\Modules\Billing\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M32.12 / M32.06 One reminder sent to an owner. Added by hand; written once
 * by App\Modules\Billing\Support\FeeReminders. Holds no text and no number.
 */
class BillingReminder extends Model
{
    use HasUuids;

    /** Trial ends in N days (step = N). */
    public const TRIAL = 'trial';

    /** The extra time has begun. */
    public const GRACE = 'grace';

    /** The extra time ends in N days. */
    public const GRACE_END = 'grace_end';

    /** Only viewing and export from today. */
    public const LIMITED = 'limited';

    /** The next bill has another price. */
    public const PRICE = 'price';

    /** What cost nothing gets a price soon. */
    public const FREE_END = 'free_end';

    public const KINDS = [self::TRIAL, self::GRACE, self::GRACE_END, self::LIMITED, self::PRICE, self::FREE_END];

    public const SMS_NONE = 'none';

    public const SMS_SENT = 'sent';

    public const SMS_FAILED = 'failed';

    protected $table = 'billing_reminders';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'for_date' => 'date:Y-m-d',
            'step' => 'integer',
            'in_app' => 'boolean',
            'sms_segments' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
