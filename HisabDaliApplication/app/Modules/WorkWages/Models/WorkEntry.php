<?php

namespace App\Modules\WorkWages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\WorkWages\Support\Steps;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M70.03, M71.03, M72.03 What somebody did, with its worth fixed at that
 * moment: pieces, a job for an agreed sum, or a day. amount_paisa null = no
 * rate or sum yet; 0 = pieces of somebody who is paid by the day. Written by
 * App\Modules\WorkWages\Support\Entries, reckoned by Reckon. Added by hand
 * (batch 42).
 */
class WorkEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PIECE = 'piece';

    public const JOB = 'job';

    public const DAY = 'day';

    public const KINDS = [self::PIECE, self::JOB, self::DAY];

    /** Work written without a paper of its own: source_id is the key of the form. */
    public const HAND = 'hand';

    /** Commission of a garage that was reckoned and has to go back (below zero), or is there again (batch 51); source_id = garage_commissions. */
    public const BACK = 'garage_commission_back';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'contract' => 'boolean', 'share' => 'integer', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer', 'dropped_at' => 'immutable_datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(WorkWageRun::class, 'run_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('work_entries.dropped_at');
    }

    public function stands(): bool
    {
        return $this->dropped_at === null;
    }

    public function isReckoned(): bool
    {
        return $this->run_id !== null;
    }

    /** "বালতি, পালিশ", "কাঠের কাজ", "দিনের কাজ": never a sum. */
    public function label(?string $locale = null): string
    {
        $words = array_filter([$this->item?->name, Steps::label($this->step, $locale), $this->words], filled(...));

        return $words !== [] ? implode(', ', $words) : (string) __('work_wages.kinds.'.$this->kind, [], $locale);
    }

    /** "১২০ পিস", "আধা দিন"; empty for a job without a number. */
    public function howMuch(?string $locale = null): string
    {
        return match (true) {
            $this->qty === null => '',
            $this->kind === self::DAY => (string) __('work_wages.day_parts.'.((float) $this->qty < 1 ? 'half' : 'full'), [], $locale),
            default => trim(Display::quantity($this->qty).' '.($this->item?->unitSymbol() ?? (string) __('work_wages.pieces', [], $locale))),
        };
    }

    public function auditLabel(): string
    {
        return $this->party?->name.', '.$this->label('bn').', '.$this->day->format('d-m-Y');
    }
}
