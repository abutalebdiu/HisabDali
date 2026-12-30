<?php

namespace App\Modules\Hatchery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.05 A group of brood fish: species, where they stand, where they are from. How many there are is the sum of its moves. Written only by Support\Broods. Added by hand (batch 47). */
class HatchBrood extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HERE = 'here';

    /** None of them is kept any more. */
    public const AWAY = 'away';

    public const ORIGINS = ['river', 'own', 'hatchery', 'other'];

    protected $table = 'hatch_broods';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['since' => 'date:Y-m-d'];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(HatchBroodMove::class)->withoutGlobalScope('business')->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(HatchRun::class)->withoutGlobalScope('business')->orderByDesc('day');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The pond or tank, or the place in his own words; "" when neither was said. Needs pond.asset. */
    public function spot(): string
    {
        return $this->pond?->asset?->name ?? (string) $this->place;
    }

    public function auditType(): string
    {
        return 'hatch_brood';
    }

    public function auditLabel(): string
    {
        return (string) $this->species;
    }
}
