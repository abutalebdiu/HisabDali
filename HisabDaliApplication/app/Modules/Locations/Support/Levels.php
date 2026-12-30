<?php

namespace App\Modules\Locations\Support;

use App\Models\District;
use App\Models\Division;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The five location levels, top to bottom (SRS Part 2a §3.3.0), and the
 * model of each. Added by hand: the admin pages and the JSON API work on
 * any level through this list. URL segment = level key.
 */
class Levels
{
    /** @var array<string, class-string<Model>> */
    public const MODELS = [
        'division' => Division::class,
        'district' => District::class,
        'upazila' => Upazila::class,
        'union' => Union::class,
        'village' => Village::class,
    ];

    /** Route constraint for {level}. */
    public const PATTERN = 'division|district|upazila|union|village';

    /** @return class-string<Model> */
    public static function model(string $level): string
    {
        return self::MODELS[$level] ?? abort(404);
    }

    public static function parentOf(string $level): ?string
    {
        $keys = array_keys(self::MODELS);
        $i = array_search($level, $keys, true);

        return $i === false || $i === 0 ? null : $keys[$i - 1];
    }

    public static function childOf(string $level): ?string
    {
        $keys = array_keys(self::MODELS);
        $i = array_search($level, $keys, true);

        return $i === false ? null : ($keys[$i + 1] ?? null);
    }

    /** One place of a level; 404 when there is none. */
    public static function find(string $level, string $id): Model
    {
        $model = self::model($level);

        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            throw (new ModelNotFoundException)->setModel($model, [$id]);
        }

        return $model::query()->findOrFail($id);
    }

    /**
     * Kinds of the level ([] for division and district) with their labels.
     *
     * @return array<string, string>
     */
    public static function typeOptions(string $level): array
    {
        $types = self::model($level)::TYPES;

        return array_combine($types, array_map(fn ($t) => __('locations.types.'.$t), $types)) ?: [];
    }

    /** Kind label of a place: the type when the level has one, else the level name. */
    public static function kindLabel(Model $place): string
    {
        return $place::hasTypes() ? __('locations.types.'.$place->type) : __('locations.levels.'.$place->level());
    }

    /**
     * Kinds allowed under a parent place: a village level kind depends on
     * the parent's kind (Village::PARENT_TYPES), and so does a union level kind.
     *
     * @return list<string>
     */
    public static function typesUnder(string $level, ?Model $parent): array
    {
        $types = self::model($level)::TYPES;

        if ($parent === null) {
            return $types;
        }

        // Wards under a city corporation, unions and pourashavas under an upazila, nothing under a metropolitan thana (FR-M03.03-01, batch 50).
        if ($level === 'union') {
            return match ($parent->type) {
                'city_corporation' => ['ward'],
                'upazila' => ['union', 'pourashava'],
                default => [],
            };
        }

        if ($level !== 'village') {
            return $types;
        }

        return array_values(array_filter($types, fn ($t) => in_array($parent->type, Village::PARENT_TYPES[$t], true)));
    }
}
