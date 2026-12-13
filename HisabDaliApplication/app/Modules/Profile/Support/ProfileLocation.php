<?php

namespace App\Modules\Profile\Support;

use App\Models\User;
use App\Modules\Locations\Support\Levels;
use Illuminate\Database\Eloquent\Model;

/**
 * M01.03 The person's area (FR-M01.03-02): the lowest place picked, from
 * the location tree of M03. Added by hand.
 *
 *  - The web form sends one id per level (location_district …
 *    location_village); the lowest one filled is kept, and each must sit
 *    under the one above it.
 *  - The JSON API sends location_id alone; the level is found by looking
 *    in each level's table, lowest first.
 *  - A new pick must be an active place (M03.07 "own proposed place" is
 *    not offered: proposals live in village_proposals until approved). The
 *    place already saved may be kept even after it was merged or retired;
 *    its label follows replaced_by_id (SRS M01.03 §9).
 */
final class ProfileLocation
{
    /** Form field of a level. */
    public static function field(string $level): string
    {
        return 'location_'.$level;
    }

    /** @return list<string> levels offered, top to bottom */
    public static function levels(): array
    {
        $allowed = (array) ProfileSettings::get('location_levels');

        return array_values(array_filter(array_keys(Levels::MODELS), fn ($l) => in_array($l, $allowed, true)));
    }

    /** The saved place of a person, or null. */
    public static function of(User $user): ?Model
    {
        $level = $user->getAttribute('location_level');
        $id = $user->getAttribute('location_id');

        if (! $level || ! $id || ! isset(Levels::MODELS[$level])) {
            return null;
        }

        return Levels::MODELS[$level]::query()->find($id);
    }

    /** The place shown now: the saved one, or the one it was merged into. */
    public static function current(User $user): ?Model
    {
        return self::of($user)?->current();
    }

    /**
     * "<village>, <union>, <upazila>, <district>" in a language (BR-M03-05,
     * no division), following a merge to the place in use now.
     */
    public static function label(User $user, ?string $locale = null): ?string
    {
        $place = self::current($user);

        if ($place === null) {
            return null;
        }

        $before = app()->getLocale();
        app()->setLocale($locale ?? $before);

        try {
            return $place->displayLabel();
        } finally {
            app()->setLocale($before);
        }
    }

    /**
     * The chain of a place for the picker: level => id, top to bottom, from
     * the district down (ancestors of the current place).
     *
     * @return array<string, string>
     */
    public static function chain(?Model $place): array
    {
        if ($place === null) {
            return [];
        }

        $out = [];

        foreach ([...$place->ancestors(), $place] as $node) {
            if (in_array($node->level(), self::levels(), true)) {
                $out[$node->level()] = (string) $node->getKey();
            }
        }

        return $out;
    }

    /**
     * Read the web form's picker: [level, id] of the lowest level filled,
     * [null, null] when none, or an error [field => message key].
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?string, 1: ?string, 2: array<string, string>}
     */
    public static function fromPicker(array $input, User $user): array
    {
        $parent = null;
        $picked = [null, null];

        foreach (self::levels() as $level) {
            $id = trim((string) ($input[self::field($level)] ?? ''));

            if ($id === '') {
                // A lower level without this one is not a chain.
                break;
            }

            $place = self::find($level, $id);

            if ($place === null) {
                return [null, null, [self::field($level) => 'profile.msg.location_unknown']];
            }

            if ($parent !== null && $place::PARENT_KEY !== null && (string) $place->getAttribute($place::PARENT_KEY) !== (string) $parent->getKey()) {
                return [null, null, [self::field($level) => 'profile.msg.location_not_under']];
            }

            if (! $place->isActive() && ! self::isSaved($user, $level, $id)) {
                return [null, null, [self::field($level) => 'profile.msg.location_inactive']];
            }

            $parent = $place;
            $picked = [$level, (string) $place->getKey()];
        }

        return [...$picked, []];
    }

    /**
     * Read the API's location_id: any offered level, lowest first.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string} level, id, error message key
     */
    public static function fromId(?string $id, User $user): array
    {
        $id = trim((string) $id);

        if ($id === '') {
            return [null, null, null];
        }

        foreach (array_reverse(self::levels()) as $level) {
            $place = self::find($level, $id);

            if ($place === null) {
                continue;
            }

            if (! $place->isActive() && ! self::isSaved($user, $level, $id)) {
                return [null, null, 'profile.msg.location_inactive'];
            }

            return [$level, (string) $place->getKey(), null];
        }

        return [null, null, 'profile.msg.location_unknown'];
    }

    /** JSON shape of the area for GET /me. */
    public static function payload(User $user): ?array
    {
        $place = self::of($user);

        if ($place === null) {
            return null;
        }

        $now = $place->current();

        return [
            'id' => (string) $place->getKey(),
            'level' => $place->level(),
            'current_id' => (string) $now->getKey(),
            'label_bn' => self::label($user, 'bn'),
            'label_en' => self::label($user, 'en'),
        ];
    }

    private static function find(string $level, string $id): ?Model
    {
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            return null;
        }

        return Levels::MODELS[$level]::query()->find($id);
    }

    private static function isSaved(User $user, string $level, string $id): bool
    {
        return $user->getAttribute('location_level') === $level && (string) $user->getAttribute('location_id') === $id;
    }
}
