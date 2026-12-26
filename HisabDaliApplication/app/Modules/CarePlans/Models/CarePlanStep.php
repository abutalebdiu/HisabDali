<?php

namespace App\Modules\CarePlans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\CarePlans\Support\CareWords;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M57.03 One line of a plan: what, at what age, and again after how long. Added by hand (batch 35). */
class CarePlanStep extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['vaccine', 'medicine', 'worming', 'other'];

    protected $table = 'care_plan_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'at_age' => 'integer', 'every' => 'integer', 'remind_days' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class, 'care_plan_id')->withoutGlobalScope('business');
    }

    /** "৫ দিন বয়সে", "৬ মাস বয়সে, তারপর প্রতি ৪ মাসে". */
    public function whenWords(): string
    {
        return CareWords::when($this->at_age, $this->at_unit, $this->every, $this->every_unit);
    }
}
