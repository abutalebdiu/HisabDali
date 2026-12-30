<?php

namespace App\Modules\Livestock\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M30.02 One animal, one group of animals or birds, or one pond: the asset
 * with what only these have. Name, code and state are the asset's. Written
 * only by Units. Added by hand (batch 25).
 */
class LivestockUnit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ANIMAL = 'animal';

    public const GROUP = 'group';

    public const POND = 'pond';

    public const FORMS = [self::ANIMAL, self::GROUP, self::POND];

    /** form => type of the asset. */
    public const ASSET_TYPES = [self::ANIMAL => 'animal', self::GROUP => 'animal_group', self::POND => 'pond'];

    protected $table = 'livestock_units';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['born_on' => 'date:Y-m-d', 'born_about' => 'boolean', 'got_on' => 'date:Y-m-d', 'lease_to' => 'date:Y-m-d'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function mother(): BelongsTo
    {
        return $this->belongsTo(self::class, 'mother_unit_id')->withoutGlobalScope('business');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'mother_unit_id')->withoutGlobalScope('business')->orderByDesc('got_on');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(LivestockBatch::class)->withoutGlobalScope('business')->orderByDesc('created_at');
    }

    public function records(): HasMany
    {
        return $this->hasMany(LivestockRecord::class)->withoutGlobalScope('business')->orderByDesc('done_on')->orderByDesc('created_at');
    }

    /** M58.01 In milk or dry, calvings before, father (batch 35); null for an animal no dairy page has touched. */
    public function dairy(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\DairyCows\Models\DairyCow::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    /** M59.01 Lot, haat, first weight (batch 36); null for an animal no fattening page has touched. */
    public function fat(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\FatCattle\Models\FatAnimal::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    /** M85.01 What a fish farm knows of a pond (batch 47); null for one no page of it has touched. */
    public function fish(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\FishPonds\Models\FishPond::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isAnimal(): bool
    {
        return $this->form === self::ANIMAL;
    }

    public function isPond(): bool
    {
        return $this->form === self::POND;
    }

    /** "লালী · N-01" with the tag in the ear when it has one, else "লালী · AN-001". Needs asset. */
    public function label(): string
    {
        $tag = trim((string) ($this->getAttributes()['tag'] ?? ''));

        return $this->asset->name.' · '.($tag === '' || $tag === $this->asset->name ? $this->asset->code : $tag);
    }

    /** "গরু", "মুরগি", "মাছ" in the page language. */
    public function kindName(): string
    {
        return (string) __('livestock.kinds.'.$this->kind);
    }

    public function auditType(): string
    {
        return 'livestock_unit';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
