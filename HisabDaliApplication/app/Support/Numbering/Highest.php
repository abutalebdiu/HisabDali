<?php

namespace App\Support\Numbering;

use Illuminate\Support\Facades\DB;

/**
 * The greatest running number that a series already has, read through an
 * index: one query that looks at one row for each length a number can have
 * (0001 to 9999, then 10000 and on), however many papers the year has. The
 * makers of numbers read every number of the year before (batch 27).
 *
 * The caller holds the lock of its series (the business row, or an advisory
 * lock for the numbers of all of HisabDali); the unique index of the table
 * stays the last guard. Numbers are read from the papers themselves, so an
 * imported one, one written on a phone or one of a device is always counted.
 *
 * A series whose prefix changed goes on after its old numbers:
 * config hisabdali.number_series.old_prefixes, new prefix => old ones.
 *
 * On PostgreSQL the table has an index on (business_id, length(number),
 * number COLLATE "C"); see the migration ..101000. Added by hand.
 */
final class Highest
{
    /** Longest running number that is looked for (digits). */
    private const DIGITS = 12;

    /** Prefixes that changed in batches 27 and 28; the config has the same list. */
    private const OLD = ['DE' => ['DN'], 'LA' => ['SA'], 'SE' => ['SL'], 'SK' => ['SO'], 'OR' => ['SO'], 'CB' => ['AC'],
        'OS' => ['OB'], 'EA' => ['SA'], 'EP' => ['SP'], 'PS' => ['SP'], 'AX' => ['AD'], 'PA' => ['AP']];

    /**
     * The greatest number in $table.$column of "PREFIX" + $tail + digits.
     *
     * @param  string  $tail  what stands between the prefix and the digits, "-26-SRV0-"
     * @param  string|null  $businessId  null for a series of all of HisabDali
     * @param  list<string>|null  $old  earlier prefixes; null = the ones of the config
     */
    public static function of(string $table, string $column, string $prefix, string $tail, ?string $businessId = null, ?array $old = null): int
    {
        $stems = array_values(array_unique(array_map(fn ($p) => $p.$tail, [$prefix, ...($old ?? self::oldPrefixes($prefix))])));

        if (DB::getDriverName() !== 'pgsql') {
            return max(array_map(function (string $stem) use ($table, $column, $businessId) {
                $last = DB::table($table)->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))->where($column, 'like', $stem.'%')
                    ->orderByRaw("length({$column}) desc")->orderByDesc($column)->value($column);

                return (int) mb_substr((string) $last, mb_strlen($stem));
            }, $stems));
        }

        $names = DB::getQueryGrammar();
        $c = 't.'.$names->wrap($column);
        $own = $businessId !== null ? 't.business_id = ?::uuid and ' : '';
        $rows = implode(', ', array_fill(0, count($stems), '(?::text)'));

        $sql = "select max(hit.n) as n from (values {$rows}) as s(stem) cross join generate_series(1, ".self::DIGITS.") as d(digits) cross join lateral (
            select substring({$c}::text from length(s.stem) + 1)::bigint as n from {$names->wrapTable($table)} as t
            where {$own}length({$c}) = length(s.stem) + d.digits
              and {$c} collate \"C\" >= s.stem || repeat('0', d.digits) and {$c} collate \"C\" <= s.stem || repeat('9', d.digits)
              and substring({$c}::text from length(s.stem) + 1) ~ '^[0-9]+$'
            order by {$c} collate \"C\" desc limit 1
        ) as hit";

        return (int) (DB::selectOne($sql, $businessId !== null ? [...$stems, $businessId] : $stems)->n ?? 0);
    }

    /** @return list<string> prefixes this one had before */
    public static function oldPrefixes(string $prefix): array
    {
        $all = config('hisabdali.number_series.old_prefixes');

        return array_values((array) ((is_array($all) ? $all : self::OLD)[$prefix] ?? []));
    }
}
