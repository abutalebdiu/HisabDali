<?php

namespace App\Modules\FarmCases\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\User;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Support\Site\Locations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M27.04 A question of a farm to an expert. Written only by Support\Cases and Support\CaseJobs. Added by hand (batch 25). */
class FarmCase extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SENT = 'sent';

    public const TAKEN = 'taken';

    public const ASKED_BACK = 'asked_back';

    public const ANSWERED = 'answered';

    public const CLOSED = 'closed';

    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::SENT, self::TAKEN, self::ASKED_BACK, self::ANSWERED, self::CLOSED, self::WITHDRAWN];

    /** Work is still to come from an expert or the farmer: these count for the limit. */
    public const OPEN = [self::SENT, self::TAKEN, self::ASKED_BACK];

    public const ENDED = [self::CLOSED, self::WITHDRAWN];

    public const HELPED = ['yes', 'partly', 'no'];

    protected $table = 'farm_cases';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::SENT, 'see_somebody' => false, 'last_no' => 0];

    protected function casts(): array
    {
        return [
            'began_days' => 'integer', 'crop_days' => 'integer', 'area_dec' => 'decimal:4', 'see_somebody' => 'boolean', 'last_no' => 'integer',
            'sent_at' => 'datetime', 'due_at' => 'datetime', 'late_told_at' => 'datetime', 'answered_at' => 'datetime', 'last_at' => 'datetime', 'closed_at' => 'datetime',
            'outcome_asked_at' => 'datetime', 'outcome_at' => 'datetime', 'photos_gone_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FarmCaseMessage::class)->orderBy('no');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(FarmCasePhoto::class)->orderBy('created_at')->orderBy('id');
    }

    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function look(): BelongsTo
    {
        return $this->belongsTo(CropPhoto::class, 'crop_photo_id')->withoutGlobalScope('business');
    }

    public function expert(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expert_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function hasEnded(): bool
    {
        return in_array($this->state, self::ENDED, true);
    }

    /** An expert should have written by now. */
    public function isLate(): bool
    {
        return $this->due_at !== null && in_array($this->state, [self::SENT, self::TAKEN], true) && $this->due_at->isPast();
    }

    /** "সাভার, ঢাকা": no more of the place is kept. */
    public function placeLabel(): string
    {
        $district = Locations::district($this->district);

        return implode(', ', array_filter([$this->upazila, $district === null ? null : (app()->getLocale() === 'en' ? $district['en'] : $district['bn'])]));
    }

    public static function everywhere(): Builder
    {
        return static::query()->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'farm_case';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
