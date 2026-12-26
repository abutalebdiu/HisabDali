<?php

namespace App\Modules\PoultryEggs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M57.04 Eggs broken in the store, or a counting. Written only by Support\EggStore. Added by hand (batch 35). */
class PoultryEggMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BROKEN = 'broken';

    public const COUNT = 'count';

    protected $table = 'poultry_egg_moves';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'pieces' => 'integer', 'found' => 'integer', 'cancelled_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('poultry_egg_moves.cancelled_at');
    }

    public function auditType(): string
    {
        return 'poultry_egg_move';
    }

    public function auditLabel(): string
    {
        return (string) __('poultry_eggs.moves.'.$this->kind).' '.$this->done_on?->toDateString();
    }
}
