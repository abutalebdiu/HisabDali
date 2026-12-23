<?php

namespace App\Modules\CropAlerts\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M28.02 One look at the crops of a business: of an evening, or a sudden one. Written only by Alerts. Added by hand (batch 25). */
class CropAlertRound extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const EVENING = 'evening';

    public const SUDDEN = 'sudden';

    protected $table = 'crop_alert_rounds';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'found' => 'integer', 'told_at' => 'datetime'];
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(CropAlert::class, 'crop_alert_round_id')->withoutGlobalScope('business');
    }
}
