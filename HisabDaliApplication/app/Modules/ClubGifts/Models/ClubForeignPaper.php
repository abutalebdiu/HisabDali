<?php

namespace App\Modules\ClubGifts\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M51.02 The registration of a club for money from abroad, and the one bank account for it. Support\ForeignPapers is the only writer. Added by hand (batch 31). */
class ClubForeignPaper extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'club_foreign_papers';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['registered_on' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d', 'ended_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }
}
