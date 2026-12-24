<?php

namespace App\Modules\ClubGifts\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M51.02 A legal opinion that opens foreign grants for the platform. Support\ForeignChecks is the only writer. Added by hand (batch 31). */
class ClubForeignCheck extends Model
{
    use HasUuids;

    protected $table = 'club_foreign_checks';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'shut_at' => 'datetime'];
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function shutter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shut_by');
    }

    public function scopeNotShut(Builder $query): Builder
    {
        return $query->whereNull('shut_at');
    }
}
