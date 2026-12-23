<?php

namespace App\Modules\SalonReminders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SalonServices\Models\SalonService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.06 When customers are reminded and with which words. Written only by ReminderRules. Added by hand (batch 26). */
class SalonReminderRule extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DAY_BEFORE = 'day_before';

    public const HOURS_BEFORE = 'hours_before';

    public const AFTER_SERVICE = 'after_service';

    public const PACKAGE_ENDING = 'package_ending';

    public const CARD_ENDING = 'card_ending';

    public const NO_VISIT = 'no_visit';

    /** One of each for a business; "after a service" as many as there are services. */
    public const SINGLE = [self::DAY_BEFORE, self::HOURS_BEFORE, self::PACKAGE_ENDING, self::CARD_ENDING, self::NO_VISIT];

    public const KINDS = [self::DAY_BEFORE, self::HOURS_BEFORE, self::AFTER_SERVICE, self::PACKAGE_ENDING, self::CARD_ENDING, self::NO_VISIT];

    protected $guarded = ['*'];

    protected $attributes = ['is_on' => false, 'by_sms' => true];

    protected function casts(): array
    {
        return ['n' => 'integer', 'is_on' => 'boolean', 'by_sms' => 'boolean'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    /** What the address of the page has: the kind of a single one, else the id. */
    public function ref(): string
    {
        return $this->kind === self::AFTER_SERVICE ? (string) $this->getKey() : $this->kind;
    }
}
