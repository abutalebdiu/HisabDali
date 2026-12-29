<?php

namespace App\Modules\VetVisits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M78.02 One visit: an animal or several of one owner, at the clinic or at the farm. Notes on animals, not health data of people. Written by App\Modules\VetVisits\Support\Visits. Added by hand (batch 45). */
class VetVisit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CLINIC = 'clinic';

    public const FARM = 'farm';

    public const PLACES = [self::CLINIC, self::FARM];

    public const BOOKED = 'booked';

    public const HERE = 'here';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::BOOKED, self::HERE, self::DONE, self::CANCELLED];

    protected $table = 'vet_visits';

    protected $guarded = ['*'];

    protected $attributes = ['place' => self::CLINIC, 'state' => self::HERE, 'free' => false];

    protected function casts(): array
    {
        return ['serial' => 'integer', 'day' => 'date', 'come_on' => 'date', 'km' => 'decimal:1', 'milk_days' => 'integer', 'meat_days' => 'integer', 'egg_days' => 'integer', 'arrived_at' => 'datetime', 'done_at' => 'datetime', 'free' => 'boolean'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** With pivot weight_kg and temperature. */
    public function animals(): BelongsToMany
    {
        return $this->belongsToMany(VetAnimal::class, 'vet_visit_animals', 'visit_id', 'animal_id')->withoutGlobalScope('business')->withPivot(['weight_kg', 'temperature', 'sort'])->orderByPivot('sort');
    }

    public function medicines(): HasMany
    {
        return $this->hasMany(VetVisitMedicine::class, 'visit_id')->withoutGlobalScope('business')->orderBy('sort');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(VetBill::class, 'visit_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    /** The bill that stands. */
    public function bill(): HasOne
    {
        return $this->hasOne(VetBill::class, 'visit_id')->withoutGlobalScope('business')->where('stands', true);
    }

    public function atFarm(): bool
    {
        return $this->place === self::FARM;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, [self::BOOKED, self::HERE], true);
    }

    /** "ভিজিট ১২": no name of anybody. */
    public function label(?string $locale = null): string
    {
        return (string) __('vet_visits.one', ['n' => Animals::num($this->serial, $locale)], $locale);
    }

    /** "লালি (গরু), মুরগি ২০০টি" */
    public function animalNames(?string $locale = null): string
    {
        return $this->animals->map(fn (VetAnimal $a) => $a->label($locale))->implode(', ');
    }

    public function auditType(): string
    {
        return 'vet_visit';
    }

    public function auditLabel(): string
    {
        return $this->label('bn');
    }
}
