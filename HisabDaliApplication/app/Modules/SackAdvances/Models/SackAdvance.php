<?php

namespace App\Modules\SackAdvances\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M61.04 An advance a licensed lender gave a farmer against sacks. Generated
 * by "php artisan hisab:crud sack_advances", then hand-edited (batch 37).
 * Written only by Support\SackAdvances.
 */
class SackAdvance extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The lender gave the money to the farmer, or it went through the hands of the storage. */
    public const WAYS = ['direct', 'through'];

    protected $table = 'sack_advances';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'paisa' => 'integer', 'given_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'agreed_on' => 'date:Y-m-d', 'closed_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function lender(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'lender_party_id')->withoutGlobalScope('business');
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function lots(): HasMany
    {
        return $this->hasMany(SackAdvanceLot::class)->withoutGlobalScope('business')->orderBy('id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(SackAdvanceStep::class)->withoutGlobalScope('business')->orderBy('on_day')->orderBy('created_at')->orderBy('id');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** undone, done (the lender said so), late or open, on a day. */
    public function state(string $day): string
    {
        return match (true) {
            $this->undone_at !== null => 'undone',
            $this->closed_on !== null => 'done',
            $this->due_on->toDateString() < $day => 'late',
            default => 'open',
        };
    }

    public function auditType(): string
    {
        return 'sack_advance';
    }

    public function auditLabel(): string
    {
        return '#'.$this->number;
    }
}
