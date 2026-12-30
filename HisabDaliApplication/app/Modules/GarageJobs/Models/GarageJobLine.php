<?php

namespace App\Modules\GarageJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.02 One line of the work or of parts of a job card. Written by App\Modules\GarageJobs\Support\Lines and nobody else. Added by hand (batch 47). */
class GarageJobLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LABOUR = 'labour';

    /** Out of the own stock; it leaves the stock with the bill. */
    public const PART = 'part';

    /** Brought from another shop for this job. */
    public const OUTSIDE = 'outside';

    /** The customer brought it himself: words only, no price. */
    public const OWN = 'own';

    public const KINDS = [self::LABOUR, self::PART, self::OUTSIDE, self::OWN];

    public const ESTIMATE = 'estimate';

    /** Written after the customer had said yes. */
    public const ADDED = 'added';

    public const STANDS = 'stands';

    public const DROPPED = 'dropped';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'price_paisa' => 'integer', 'done_at' => 'immutable_datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(GarageJobProblem::class, 'problem_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->state === self::STANDS;
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    /** qty × price, rounded to the paisa; null = no price yet. The customer's own part costs nothing. */
    public function total(): ?int
    {
        if ($this->kind === self::OWN) {
            return 0;
        }

        return $this->price_paisa === null ? null : intdiv(Num::parse((string) $this->qty, Num::QTY) * $this->price_paisa + 500, 1000);
    }

    /** The unit in the language of the page; as it was written when the product is not loaded. */
    public function unitText(): string
    {
        return $this->item_id !== null && $this->relationLoaded('item') && $this->item !== null ? (string) $this->item->unitSymbol() : (string) $this->unit;
    }

    /** "২ পিস", or "" for one job of labour. */
    public function qtyText(): string
    {
        return $this->kind === self::LABOUR && Num::parse((string) $this->qty, Num::QTY) === 1000 && blank($this->unit) ? '' : trim(Display::quantity($this->qty).' '.$this->unitText());
    }
}
