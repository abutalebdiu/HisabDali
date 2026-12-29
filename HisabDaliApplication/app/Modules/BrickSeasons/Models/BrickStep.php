<?php

namespace App\Modules\BrickSeasons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M72.01 What the three steps of a season have in common: whose season, who did it, and whether the row was taken back. Written only by Support\Steps. Added by hand (batch 42). */
abstract class BrickStep extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    public function season(): BelongsTo
    {
        return $this->belongsTo(BrickSeason::class, 'season_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function scopeStanding(Builder $query): void
    {
        $query->whereNull($this->getTable().'.undone_at');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** Name of its work in WorkWages: what the wages of the kiln are reckoned by. */
    abstract public static function source(): string;
}
