<?php

namespace App\Modules\Home\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** Reads words that may be kept hidden (HomeWords). They are hidden when the row is saved, once its business is known: KeepsHomeWords. Added by hand (batch 32). */
class HiddenWords implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return HomeWords::show($value === null ? null : (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
