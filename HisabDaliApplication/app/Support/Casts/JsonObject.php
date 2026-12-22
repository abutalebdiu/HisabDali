<?php

namespace App\Support\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A PHP array kept as a JSON object. Laravel's own "array" cast writes an
 * empty array as [], which the database checks (jsonb_typeof = 'object')
 * refuse; this one writes {}.
 *
 * @implements CastsAttributes<array<string, mixed>, mixed>
 */
class JsonObject implements CastsAttributes
{
    /** @return array<string, mixed>|null */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return $value === null ? null : (array) json_decode($value, true);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (array) $value;

        return $value === [] ? '{}' : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
