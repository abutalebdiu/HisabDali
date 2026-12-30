<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M85.05 Brood fish that came, died, were sold or counted; females and males are signed. Written only by Support\Broods. Added by hand (batch 47). */
class HatchBroodMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['start', 'more', 'dead', 'sold', 'gone', 'count'];

    protected $table = 'hatch_brood_moves';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'females' => 'integer', 'males' => 'integer', 'undone_at' => 'datetime'];
    }

    public function brood(): BelongsTo
    {
        return $this->belongsTo(HatchBrood::class, 'hatch_brood_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('undone_at'));
    }

    public function auditType(): string
    {
        return 'hatch_brood_move';
    }

    public function auditLabel(): string
    {
        return (string) $this->brood?->species;
    }
}
