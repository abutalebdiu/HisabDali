<?php

namespace App\Modules\CropAlerts\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M28.02 One SMS about the alerts of a round, to one person. The words and the number are in sms_messages. Written only by AlertSms. Added by hand (batch 25). */
class CropAlertSms extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAITING = 'waiting';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    protected $table = 'crop_alert_sms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'send_from' => 'datetime'];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(CropAlertRound::class, 'crop_alert_round_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(CropAlertPerson::class, 'crop_alert_person_id')->withoutGlobalScope('business');
    }
}
