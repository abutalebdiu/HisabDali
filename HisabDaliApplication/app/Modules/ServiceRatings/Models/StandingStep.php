<?php

namespace App\Modules\ServiceRatings\Models;

use App\Models\User;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.12 A step about a provider: a word, training, a pause or a stop of new bookings; written only by App\Modules\ServiceRatings\Support\Standing. Added by hand (batch 24). */
class StandingStep extends Model
{
    use HasUuids;

    public $timestamps = false;

    public const WARNING = 'warning';

    public const TRAINING = 'training';

    public const PAUSE = 'pause';

    public const STOP = 'stop';

    public const MARKS = 'marks';

    public const RATING = 'rating';

    public const ADMIN = 'admin';

    protected $table = 'service_standing_steps';

    protected $guarded = ['*'];

    protected $attributes = ['void' => false];

    protected function casts(): array
    {
        return ['rating_avg' => 'float', 'rating_count' => 'integer', 'begun_at' => 'datetime', 'until' => 'datetime', 'ended_at' => 'datetime', 'void' => 'boolean'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function mark(): BelongsTo
    {
        return $this->belongsTo(ServiceMark::class, 'service_mark_id');
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /** Not over: training that nobody marked as done, a pause until its day, a stop until HisabDali ends it. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('service_standing_steps.kind', '!=', self::WARNING)->whereNull('service_standing_steps.ended_at')
            ->where(fn (Builder $q) => $q->whereNull('service_standing_steps.until')->orWhere('service_standing_steps.until', '>', now()));
    }

    public function isRunning(): bool
    {
        return $this->kind !== self::WARNING && $this->ended_at === null && ($this->until === null || $this->until->isFuture());
    }

    /** No new bookings while it runs. */
    public function stops(): bool
    {
        return in_array($this->kind, [self::PAUSE, self::STOP], true);
    }

    public function auditType(): string
    {
        return 'service_standing_step';
    }

    public function auditLabel(): string
    {
        return (string) $this->provider?->number;
    }
}
