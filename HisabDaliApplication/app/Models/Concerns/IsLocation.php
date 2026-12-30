<?php

namespace App\Models\Concerns;

use App\Modules\Locations\Support\Import\PlaceCompare;
use App\Support\BanglaInput;
use App\Support\Site\PlaceNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * M03 Location: what the five levels share (Division, District, Upazila,
 * Union, Village). Added by hand for the Locations module.
 *
 * Each level model sets these constants:
 *   LEVEL         'division', 'district', 'upazila', 'union' or 'village'
 *   PARENT_MODEL  class of the level above (null for a division)
 *   PARENT_KEY    column that points to it ('division_id' ...; null for a division)
 *   CHILD_MODEL   class of the level below (null for a village)
 *   CHILD_KEY     column on the level below that points here
 *   TYPES         kinds inside the level ([] when the level has no "type" column)
 *
 * Rules kept here (SRS Part 2a §3.3.0, M03.09):
 *  - "name_key" is the normalized Bangla name (BR-TXT-01, lower case, Bangla
 *    digits), so "চর 2" and "চর ২" are the same name; two active places of the
 *    same kind under the same parent cannot share it (BR-M03-02, also a
 *    partial unique index in the database).
 *  - A place is never deleted. It is "merged" into another (replaced_by_id)
 *    or "retired"; old addresses keep pointing at it and current() follows
 *    replaced_by_id to the place in use now (FR-M03.09-02).
 *
 * @property string $name_bn
 * @property ?string $name_en
 * @property string $status
 */
trait IsLocation
{
    public static function bootIsLocation(): void
    {
        static::saving(function (Model $location) {
            $location->name_key = static::nameKey($location->name_bn);

            // Records that store the name find their place under its old name too (batch 50).
            if ($location->exists && $location->isDirty('name_bn') && ! in_array(static::LEVEL, ['division', 'district'], true)) {
                $location->former_names = PlaceCompare::former($location->former_names, (string) $location->getOriginal('name_bn'), $location->name_bn) ?: null;
            }
        });

        // The drop-downs of the whole site read these names out of a cache (batch 50).
        static::saved(fn () => static::LEVEL === 'village' ? null : PlaceNames::changed());
    }

    public function initializeIsLocation(): void
    {
        $this->mergeCasts([
            'lat' => 'decimal:6',
            'lng' => 'decimal:6',
            'valid_from' => 'date:Y-m-d',
            'valid_to' => 'date:Y-m-d',
            'former_names' => 'array',
        ]);

        if (! array_key_exists('status', $this->attributes)) {
            $this->attributes['status'] = self::statusActive();
        }
    }

    public static function statusActive(): string
    {
        return 'active';
    }

    /**
     * The form of a Bangla name used to find the same name: NFC, single
     * spaces, trimmed (BR-TXT-01), English digits as Bangla digits, lower case.
     * Spaces stay, so "চরপাড়া" and "চর পাড়া" are two names (SRS M03.04 §4).
     */
    public static function nameKey(?string $name): string
    {
        $clean = (string) BanglaInput::text((string) $name);
        $clean = strtr($clean, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);

        return mb_strtolower($clean);
    }

    public function level(): string
    {
        return static::LEVEL;
    }

    public static function hasTypes(): bool
    {
        return static::TYPES !== [];
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(static::class, 'replaced_by_id');
    }

    /** The place above (null for a division). */
    public function parentLocation(): ?Model
    {
        if (static::PARENT_MODEL === null) {
            return null;
        }

        return $this->belongsTo(static::PARENT_MODEL, static::PARENT_KEY)->getResults();
    }

    /** The places directly below (none under a village). */
    public function childLocations(): ?HasMany
    {
        return static::CHILD_MODEL === null ? null : $this->hasMany(static::CHILD_MODEL, static::CHILD_KEY);
    }

    /** @return list<Model> from the division down to the parent, not this place itself. */
    public function ancestors(): array
    {
        $chain = [];
        $parent = $this->parentLocation();

        while ($parent !== null) {
            array_unshift($chain, $parent);
            $parent = $parent->parentLocation();
        }

        return $chain;
    }

    /** Active places only (pickers, search, the API). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::statusActive());
    }

    /** What may be a step of an address; Upazila leaves metropolitan thanas out. */
    public function scopePickable(Builder $query): Builder
    {
        return $query;
    }

    /** List order: Bangla name in Bangla, English name in English (BR-M03-06). */
    public function scopeOrdered(Builder $query): Builder
    {
        return app()->getLocale() === 'en'
            ? $query->orderByRaw('coalesce(name_en, name_bn)')
            : $query->orderBy('name_bn');
    }

    /** Kinds together, city corporations before upazilas, unions before pourashavas and wards (batch 50). */
    public function scopeByKind(Builder $query): Builder
    {
        $first = static::TYPES[0] === 'upazila' ? ['city_corporation', 'upazila', 'thana'] : static::TYPES;

        return $query->orderByRaw('array_position(array['.implode(',', array_fill(0, count($first), '?')).'], type::text)', $first);
    }

    /** Text search over the Bangla name, the English name and the geo code. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $key = '%'.addcslashes(static::nameKey($term), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(function (Builder $q) use ($key, $latin) {
            $q->where('name_key', 'like', $key)
                ->orWhereRaw('lower(coalesce("name_en", \'\')) like ?', [$latin])
                ->orWhere('geo_code', 'like', $latin);
        });
    }

    /** The name in the page language, falling back to the other language (FR-UI-13). */
    public function label(): string
    {
        if (app()->getLocale() === 'en' && filled($this->name_en)) {
            return $this->name_en;
        }

        return $this->name_bn;
    }

    public function optionLabel(): string
    {
        return $this->label();
    }

    /**
     * BR-M03-05: lowest level first, without the division:
     * "সাভার, ঢাকা" or "আশুলিয়া, সাভার, ঢাকা".
     */
    public function displayLabel(): string
    {
        $parts = [$this->label()];

        foreach (array_reverse($this->ancestors()) as $ancestor) {
            if ($ancestor->level() !== 'division') {
                $parts[] = $ancestor->label();
            }
        }

        return implode(', ', $parts);
    }

    public function isActive(): bool
    {
        return $this->status === self::statusActive();
    }

    /**
     * The place in use now: follows replaced_by_id until an active place,
     * at most "hisabdali.locations.chain_max" steps (BR-M03.09-02). A retired
     * place without a successor is returned as it is.
     */
    public function current(): Model
    {
        $place = $this;
        $steps = 0;

        while (! $place->isActive() && $place->replaced_by_id !== null && $steps < (int) config('hisabdali.locations.chain_max')) {
            $next = static::query()->find($place->replaced_by_id);

            if ($next === null) {
                break;
            }

            $place = $next;
            $steps++;
        }

        return $place;
    }

    /** True when following the target's replaced_by_id would come back here (FR-M03.09-07). */
    public function wouldLoopWith(Model $target): bool
    {
        $seen = [$this->getKey()];
        $place = $target;

        for ($i = 0; $i <= (int) config('hisabdali.locations.chain_max'); $i++) {
            if (in_array($place->getKey(), $seen, true)) {
                return true;
            }

            $seen[] = $place->getKey();

            if ($place->replaced_by_id === null) {
                return false;
            }

            $place = static::query()->find($place->replaced_by_id);

            if ($place === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Another active place of the same kind under the same parent with this
     * name (BR-M03-02), leaving out $exceptId.
     */
    public static function sameNameExists(string $nameBn, ?string $parentId, ?string $type = null, ?string $exceptId = null): bool
    {
        return static::query()
            ->active()
            ->where('name_key', static::nameKey($nameBn))
            ->when(static::PARENT_KEY !== null, fn (Builder $q) => $q->where(static::PARENT_KEY, $parentId))
            ->when(static::hasTypes() && $type !== null, fn (Builder $q) => $q->where('type', $type))
            ->when($exceptId !== null, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * Active places under one parent, id => name, for a drop-down
     * (M03.06). A division has no parent: pass null.
     *
     * @return array<string, string>
     */
    public static function options(?string $parentId = null): array
    {
        return static::query()
            ->active()
            ->pickable()
            ->when(static::PARENT_KEY !== null, fn (Builder $q) => $q->where(static::PARENT_KEY, $parentId))
            ->when(static::hasTypes(), fn (Builder $q) => $q->byKind())
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Model $place) => [$place->getKey() => $place->optionLabel()])
            ->all();
    }

    /**
     * The same list in groups by kind ("উপজেলা", "সিটি কর্পোরেশন"), or plain
     * when there is one kind (AC-M03.02-01, AC-M03.03-01; batch 50).
     *
     * @return array<string, string>|array<string, array<string, string>>
     */
    public static function groupedOptions(?string $parentId = null): array
    {
        $rows = static::query()->active()->pickable()->where(static::PARENT_KEY, $parentId)->byKind()->ordered()->get();
        $groups = $rows->groupBy('type')->map(fn ($some) => $some->mapWithKeys(fn (Model $place) => [$place->getKey() => $place->optionLabel()])->all());

        return $groups->count() < 2 ? ($groups->first() ?? []) : $groups->mapWithKeys(fn (array $some, string $type) => [__('locations.types.'.$type) => $some])->all();
    }

    /** Today in Asia/Dhaka, the default "in force from" day. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
