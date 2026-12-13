<?php

namespace App\Support\Fields;

use App\Models\FieldDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M31.06 How many records already hold a value for a field. Used to lock
 * the data type of a field once data exists (FR-M31.06-03, MSG-M31.06-04).
 *
 * Where each entity keeps its JSONB fields comes from
 * config('hisabdali.entity_types.storage'):
 *
 *     'asset' => ['table' => 'assets', 'column' => 'attributes', 'type_column' => 'asset_type'],
 *
 * An entity whose table is not built yet holds no data, so it counts 0.
 * Only the business settings exist today (businesses.settings, by type).
 */
class FieldUsage
{
    /** @return array<string, array{table: string, column: string, type_column: ?string}> */
    public static function storage(): array
    {
        return (array) config('hisabdali.entity_types.storage', [
            'business' => ['table' => 'businesses', 'column' => 'settings', 'type_column' => 'type'],
        ]);
    }

    /** Records that hold a value for this field (0 when the entity has no table yet). */
    public static function count(FieldDefinition $field): int
    {
        $place = self::storage()[$field->entity] ?? null;

        if (! is_array($place) || ! Schema::hasTable($place['table']) || ! Schema::hasColumn($place['table'], $place['column'])) {
            return 0;
        }

        $column = self::quote($place['column']);
        $query = DB::table($place['table'])->whereNotNull($place['column']);

        if (DB::getDriverName() === 'pgsql') {
            // jsonb_exists() in place of the "?" operator, which PDO would read as a placeholder.
            $query->whereRaw("jsonb_exists(({$column})::jsonb, ?)", [$field->field_key]);
        } else {
            $query->where($place['column'], 'like', '%"'.addcslashes($field->field_key, '%_\\').'"%');
        }

        if ($field->type_key !== FieldDefinition::ALL_TYPES && ! empty($place['type_column']) && Schema::hasColumn($place['table'], $place['type_column'])) {
            $query->where($place['type_column'], $field->type_key);
        }

        return (int) $query->count();
    }

    private static function quote(string $column): string
    {
        return '"'.str_replace('"', '', $column).'"';
    }
}
