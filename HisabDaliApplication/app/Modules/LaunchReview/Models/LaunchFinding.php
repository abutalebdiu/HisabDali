<?php

namespace App\Modules\LaunchReview\Models;

use App\Models\User;
use App\Modules\LaunchReview\Support\LaunchChecks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M26.05 Something the review found that is not right. Written only by LaunchFindings. Added by hand (batch 18). */
class LaunchFinding extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    /** Said to be put right; a critical or high one waits for a second admin. */
    public const CHECKING = 'checking';

    public const FIXED = 'fixed';

    public const ACCEPTED = 'accepted';

    /** The worst first. */
    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];

    /** With one of these open nobody signs and the shop is not opened. */
    public const GRAVE = ['critical', 'high'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['found' => 'array', 'due_on' => 'date:Y-m-d', 'fixed_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function fixer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fixed_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** Not put right yet, one that waits for the second look included. */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->whereIn('state', [self::OPEN, self::CHECKING]);
    }

    public function scopeGrave(Builder $query): Builder
    {
        return $query->whereIn('severity', self::GRAVE);
    }

    public function scopeWorstFirst(Builder $query): Builder
    {
        return $query->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")->orderBy('due_on')->orderBy('number');
    }

    public function isStillOpen(): bool
    {
        return in_array($this->state, [self::OPEN, self::CHECKING], true);
    }

    public function isGrave(): bool
    {
        return in_array($this->severity, self::GRAVE, true);
    }

    public function isLate(): bool
    {
        return $this->isStillOpen() && $this->due_on->toDateString() < now('Asia/Dhaka')->toDateString();
    }

    public function heading(): string
    {
        return $this->source === 'server' ? LaunchChecks::words(['key' => $this->check_key, 'values' => (array) $this->found], 'title') : (string) $this->title;
    }
}
