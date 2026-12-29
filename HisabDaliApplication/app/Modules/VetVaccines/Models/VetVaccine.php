<?php

namespace App\Modules\VetVaccines\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetVisits\Models\VetVisit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M78.03 A vaccine that was given to an animal or a flock, or its next day (planned). Written only by Support\Vaccines and Support\Sells. Added by hand (batch 45). */
class VetVaccine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PLANNED = 'planned';

    public const GIVEN = 'given';

    /** Not coming any more. */
    public const DROPPED = 'dropped';

    protected $table = 'vet_vaccines';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected $attributes = ['state' => self::PLANNED, 'count' => 1, 'line_no' => 0];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'given_on' => 'date:Y-m-d', 'count' => 'integer', 'line_no' => 'integer'];
    }

    public function animal(): BelongsTo
    {
        return $this->belongsTo(VetAnimal::class, 'animal_id')->withoutGlobalScope('business');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(VetVisit::class, 'visit_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Next days that still wait, of animals that are here. */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('vet_vaccines.state', self::PLANNED)->whereHas('animal', fn ($q) => $q->withoutGlobalScope('business')->where('vet_animals.state', VetAnimal::HERE));
    }

    public function isGiven(): bool
    {
        return $this->state === self::GIVEN;
    }

    /** What stands of the lot: the lot of the stock, or the word that was typed. */
    public function lotLabel(): string
    {
        return (string) ($this->lot?->lot_no ?? $this->lot_word);
    }

    public function auditType(): string
    {
        return 'vet_vaccine';
    }

    /** Only the animal: which vaccine it was does not stand in the change log. */
    public function auditLabel(): string
    {
        return (string) $this->animal?->label('bn');
    }
}
