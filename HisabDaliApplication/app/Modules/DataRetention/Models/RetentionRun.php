<?php

namespace App\Modules\DataRetention\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M26.06 One run of the job of the night (RetentionJob is the only writer): "rehearsal" counts, "real" also deletes. Added by hand (batch 49). */
class RetentionRun extends Model
{
    use HasUuids;

    public const RUNNING = 'running';

    public const DONE = 'done';

    /** Stopped by the time limit; the next night goes on. */
    public const PARTIAL = 'partial';

    /** At least one table could not be done; the others were. */
    public const FAILED = 'failed';

    public $timestamps = false;

    protected $table = 'retention_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'due' => 'integer', 'removed' => 'integer', 'errors' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RetentionRunLine::class)->orderBy('id');
    }

    /** The newest run that came to its end. */
    public static function last(): ?self
    {
        return self::query()->where('state', '<>', self::RUNNING)->orderByDesc('started_at')->orderByDesc('id')->first();
    }

    public static function lastReal(?CarbonInterface $since = null): ?self
    {
        return self::query()->where('mode', 'real')->where('state', '<>', self::RUNNING)->when($since, fn ($q) => $q->where('started_at', '>=', $since))->orderByDesc('started_at')->first();
    }
}
