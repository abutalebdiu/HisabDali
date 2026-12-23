<?php

namespace App\Modules\PressOutside\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\PressJobs\Models\PressJob;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M46.05 One work of a paper: what is done, how many went out, the price that was agreed. The price is shown with service.press.outside.bill only. Added by hand (batch 29). */
class PressOutsideRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** For each piece, for a thousand, for all of it together. */
    public const BASES = ['each', 'thousand', 'sum'];

    protected $table = 'press_outside_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'sent' => 'integer', 'price_paisa' => 'integer'];
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(PressOutsideWork::class, 'work_id')->withoutGlobalScope('business');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(PressJob::class, 'job_id')->withoutGlobalScope('business');
    }

    /** What came back and was not taken back. */
    public function backs(): HasMany
    {
        return $this->hasMany(PressOutsideBack::class, 'row_id')->withoutGlobalScope('business')->whereNull('undone_at');
    }

    /** The bill this row stands in. */
    public function billRow(): HasOne
    {
        return $this->hasOne(PressOutsideBillRow::class, 'row_id')->withoutGlobalScope('business')->where('live', true);
    }

    public function good(): int
    {
        return (int) $this->backs->sum('good');
    }

    public function spoilt(): int
    {
        return (int) $this->backs->sum('spoilt');
    }

    /** Still there. */
    public function open(): int
    {
        return max(0, $this->sent - $this->good() - $this->spoilt());
    }

    /** By the price that was agreed: for the good ones that came back, before that for all that went out. Null without a price. */
    public function sum(): ?int
    {
        if ($this->basis === null || $this->price_paisa === null) {
            return null;
        }

        $n = $this->backs->isEmpty() ? $this->sent : $this->good();

        return match ($this->basis) {
            'each' => $n * $this->price_paisa,
            'thousand' => intdiv($n * $this->price_paisa + 500, 1000),
            default => $this->price_paisa,
        };
    }
}
