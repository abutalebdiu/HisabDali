<?php

namespace App\Modules\CropPhotos\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\User;
use App\Modules\FarmCases\Support\CaseSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M27.01 One look at a sick plant. Written only by Support\PlantLooks. Added by hand (batch 25). */
class CropPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAITING = 'waiting';

    public const GUESSED = 'guessed';

    public const NONE = 'none';

    public const BAD_PICTURE = 'bad_picture';

    public const NO_AI = 'no_ai';

    public const LOW = 'low';

    /** How sure the AI says it is, from the least. */
    public const SURE = ['low', 'middle', 'high'];

    public const PARTS = ['leaf', 'stem', 'root', 'flower', 'fruit', 'whole'];

    protected $table = 'crop_photos';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::NO_AI, 'guesses' => '[]'];

    protected function casts(): array
    {
        return ['began_days' => 'integer', 'guesses' => 'array', 'asked_at' => 'datetime', 'answered_at' => 'datetime', 'notice_at' => 'datetime'];
    }

    public function files(): HasMany
    {
        return $this->hasMany(CropPhotoFile::class)->withoutGlobalScope('business')->orderBy('page');
    }

    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The AI is looking now; one that never answered stops counting after some minutes. */
    public function isWaiting(): bool
    {
        return $this->state === self::WAITING && $this->asked_at !== null && $this->asked_at->gt(now()->subMinutes((int) CaseSettings::get('wait_minutes')));
    }

    /** What the page shows: a look that waits for too long has failed. */
    public function stateNow(): string
    {
        return $this->state === self::WAITING && ! $this->isWaiting() ? self::NO_AI : $this->state;
    }

    /** Guesses the farmer is asked to compare; an unsure one only tells where to read on. @return list<array{key: string, sure: string, seen: string}> */
    public function toCompare(): array
    {
        return array_values(array_filter((array) $this->guesses, fn (array $g) => $g['sure'] !== self::LOW));
    }

    /** @return list<array{key: string, sure: string, seen: string}> */
    public function unsure(): array
    {
        return array_values(array_filter((array) $this->guesses, fn (array $g) => $g['sure'] === self::LOW));
    }

    /** All businesses: for the nightly job. */
    public static function everywhere(): Builder
    {
        return static::query()->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'crop_photo';
    }

    public function auditLabel(): string
    {
        return (string) $this->crop?->name_bn;
    }
}
