<?php

namespace App\Modules\Sync\Support;

use App\Support\BanglaInput;
use App\Support\Sync\ClientId;

/**
 * M25.04 Conflict rule: what happens when an update meets another person's
 * change (SRS R1 Part 4b M25.04, BR-M25.04-01..05, -10, FR-M25.04-03..05,
 * -18; sync contract, batch 8). Added by hand. Pure: reads no table and
 * writes nothing; SyncInbox locks the record, calls resolve() and applies
 * the answer.
 *
 *     ConflictRule::resolve('party',
 *         $server,   // the record now: ['version' => 5, 'mobile' => '+8801711000789', 'roles' => [['role_key' => 'worker', 'default_rate' => '650.00']], …]
 *         $incoming, // the change: ['base_version' => 4, 'base_values' => ['mobile' => '+8801711000789'], 'data' => ['mobile' => '+8801911000789']]
 *     );
 *     // ['action' => 'merge', 'data' => ['mobile' => '+8801911000789'], 'reason' => 'clean_merge',
 *     //  'clean_fields' => ['mobile'], 'conflicts' => [], 'merged_fields' => []]
 *
 * $incoming is the change itself (keys data, base_version, base_values) or,
 * when it has no 'data' key, the changed fields alone (base unknown).
 * $server is the record's current values with nested arrays decoded
 * (attributesToArray()); 'version' when the record has one, and
 * '_changed_fields' (optional) = fields the other side changed since the
 * base version, reported back as merged_fields.
 *
 * Answers ('action'):
 *  - take_incoming: same version (or a record without versions and no base):
 *    write 'data' as sent;
 *  - merge: versions differ, every sent field is clean (theirs = base):
 *    write 'data' (only the fields that change, merge sets already merged);
 *  - keep_server: nothing to write — every sent field already has the sent
 *    value ("both made the same change"); SyncInbox answers applied + noop;
 *  - flag: a conflict; 'data' = ['conflicts' => [...], 'clean_fields' => [...]],
 *    reason 'conflict', 'no_merge' (class no_merge or auto_merge off) or
 *    'posted' (posted entries are never merged, FR-M25.04-08).
 *
 * Field rule (BR-M25.04-02), per changed field, after normalization (Bangla
 * digits, spaces, "600" = "600.00", mobile numbers by their digits):
 *   theirs = base                → clean, mine is written
 *   theirs ≠ base, theirs = mine → same change, nothing to write
 *   theirs ≠ base, theirs ≠ mine → conflict
 *   base unknown (no base_values, a build before MS3): theirs = mine → same,
 *   else conflict (FR-M25.04-05).
 * A merge group is clean only when all its sent fields are (BR-M25.04-03);
 * a merge set (a party's roles) is compared element by element on its key
 * (FR-M25.04-18). Nested arrays (attributes, charge …) are compared per key.
 * Conflicts list mobile numbers by their last 4 digits only.
 */
final class ConflictRule
{
    public const POSTED = 'posted';

    public const MERGE = 'merge_fields';

    public const NO_MERGE = 'no_merge';

    /** Marker for "the user's base value is not known". */
    private const UNKNOWN = "\0unknown";

    /** @param  array<string, mixed>  $server  @param  array<string, mixed>  $incoming  @return array<string, mixed> */
    public static function resolve(string $entity, array $server, array $incoming): array
    {
        $hasData = array_key_exists('data', $incoming) && is_array($incoming['data']);
        $data = $hasData ? $incoming['data'] : $incoming;
        $baseValues = $hasData && is_array($incoming['base_values'] ?? null) ? $incoming['base_values'] : null;
        $baseVersion = $hasData && isset($incoming['base_version']) && is_numeric($incoming['base_version']) ? (int) $incoming['base_version'] : null;
        $serverVersion = isset($server['version']) && is_numeric($server['version']) ? (int) $server['version'] : null;
        unset($data['id'], $data['version'], $data['client_uuid'], $data['business_id']);

        $class = self::classOf($entity);

        if ($class === self::POSTED) {
            return self::answer('flag', ['conflicts' => [], 'clean_fields' => []], 'posted');
        }

        if ($baseVersion !== null && $serverVersion !== null && $baseVersion === $serverVersion) {
            return self::answer('take_incoming', $data, 'same_version', clean: array_keys($data));
        }

        if ($serverVersion === null && $baseValues === null) {
            return self::answer('take_incoming', $data, 'not_versioned', clean: array_keys($data));
        }

        $cmp = self::compare($entity, $server, $data, $baseValues);

        if ($class === self::NO_MERGE || ! (bool) SyncQueueSettings::get('auto_merge')) {
            $differ = array_values(array_filter($cmp['rows'], fn (array $r) => $r['result'] !== 'same'));

            if ($differ === []) {
                return self::answer('keep_server', [], 'same_change');
            }

            $conflicts = array_map(fn (array $r) => self::conflictRow($entity, $r), $differ);

            return self::answer('flag', ['conflicts' => $conflicts, 'clean_fields' => []], $class === self::NO_MERGE ? 'no_merge' : 'auto_merge_off', conflicts: $conflicts);
        }

        if ($cmp['conflicts'] !== []) {
            $conflicts = array_map(fn (array $r) => self::conflictRow($entity, $r), $cmp['conflicts']);

            return self::answer('flag', ['conflicts' => $conflicts, 'clean_fields' => $cmp['clean']], 'conflict',
                clean: $cmp['clean'], conflicts: $conflicts);
        }

        if ($cmp['apply'] === []) {
            return self::answer('keep_server', [], 'same_change');
        }

        $merged = array_values(array_map('strval', (array) ($server['_changed_fields'] ?? [])));

        return self::answer('merge', $cmp['apply'], 'clean_merge', clean: $cmp['clean'], merged: $merged);
    }

    /** posted | merge_fields | no_merge for an entity: SyncEntities first, then config (BR-M25.04-01). */
    public static function classOf(string $entity): string
    {
        $declared = self::entry($entity)['conflict_class'] ?? null;
        $class = is_string($declared) ? $declared : (((array) SyncQueueSettings::get('conflict_classes'))[$entity] ?? self::NO_MERGE);

        return in_array($class, [self::POSTED, self::MERGE, self::NO_MERGE], true) ? $class : self::NO_MERGE;
    }

    /** Merge groups of an entity: name => fields (BR-M25.04-03). @return array<string, list<string>> */
    public static function groups(string $entity): array
    {
        $declared = self::entry($entity)['merge_groups'] ?? null;
        if (is_array($declared)) {
            return array_map(fn ($f) => array_values((array) $f), $declared);
        }

        $all = (array) SyncQueueSettings::get('merge_groups');

        return array_map(fn ($f) => array_values((array) $f), [...(array) ($all['*'] ?? []), ...(array) ($all[$entity] ?? [])]);
    }

    /** Merge sets of an entity: field => element key (FR-M25.04-18). @return array<string, string> */
    public static function sets(string $entity): array
    {
        $declared = self::entry($entity)['merge_sets'] ?? null;

        return array_map('strval', is_array($declared) ? $declared : (array) (((array) SyncQueueSettings::get('merge_sets'))[$entity] ?? []));
    }

    /** True when two stored values are the same after normalization (BR-M25.04-02). */
    public static function same(mixed $a, mixed $b, bool $mobile = false): bool
    {
        return self::norm($a, $mobile) === self::norm($b, $mobile);
    }

    /**
     * Compare every sent field.
     *
     * @return array{rows: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, clean: list<string>, apply: array<string, mixed>}
     */
    private static function compare(string $entity, array $server, array $data, ?array $baseValues): array
    {
        $sets = self::sets($entity);
        $rows = [];
        $setResults = [];

        foreach ($data as $key => $mine) {
            $key = (string) $key;

            if (isset($sets[$key]) && is_array($mine) && array_is_list($mine)) {
                $setResults[$key] = self::compareSet($entity, $key, $sets[$key], (array) ($server[$key] ?? []), $mine, $baseValues);
                array_push($rows, ...$setResults[$key]['rows']);

                continue;
            }

            foreach (self::flatten($key, $mine) as $path => $value) {
                $rows[] = self::row($entity, $path, $key, $value, self::get($server, $path), self::base($baseValues, $path));
            }
        }

        // A group with one conflicting field makes all its sent fields conflict.
        foreach (self::groups($entity) as $group => $fields) {
            $in = fn (array $r) => self::inGroup($r['path'], $fields);
            $hit = array_filter($rows, fn (array $r) => $in($r) && $r['result'] === 'conflict');

            if ($hit !== []) {
                foreach ($rows as $i => $r) {
                    if ($in($r) && $r['result'] === 'clean') {
                        $rows[$i]['result'] = 'conflict';
                        $rows[$i]['group'] = $group;
                    }
                }
            }
        }

        $conflicts = array_values(array_filter($rows, fn (array $r) => $r['result'] === 'conflict'));
        $cleanRows = array_values(array_filter($rows, fn (array $r) => $r['result'] === 'clean'));

        $apply = [];
        foreach ($cleanRows as $r) {
            if (isset($setResults[$r['top']])) {
                continue;
            }

            if ($r['path'] === $r['top']) {
                $apply[$r['top']] = $r['mine'];
            } else {
                $apply[$r['top']] ??= is_array($server[$r['top']] ?? null) ? $server[$r['top']] : [];
                data_set($apply[$r['top']], substr($r['path'], strlen($r['top']) + 1), $r['mine']);
            }
        }

        foreach ($setResults as $key => $set) {
            if ($set['changed']) {
                $apply[$key] = $set['merged'];
            }
        }

        return [
            'rows' => $rows,
            'conflicts' => $conflicts,
            'clean' => array_values(array_unique(array_map(fn (array $r) => $r['path'], $cleanRows))),
            'apply' => $conflicts === [] ? $apply : [],
        ];
    }

    /**
     * A merge set (FR-M25.04-18): elements on their key; added or removed on
     * either side are all kept; an element changed on both sides is compared
     * field by field.
     *
     * @return array{rows: list<array<string, mixed>>, merged: list<array<string, mixed>>, changed: bool}
     */
    private static function compareSet(string $entity, string $field, string $keyName, array $theirsList, array $mineList, ?array $baseValues): array
    {
        $index = function (array $list) use ($keyName): array {
            $out = [];
            foreach ($list as $el) {
                // A form's body names an element by its key alone (a party's roles: ['customer', 'supplier']).
                $el = is_scalar($el) ? [$keyName => $el] : (array) $el;
                if (isset($el[$keyName]) && $el[$keyName] !== '') {
                    $out[(string) $el[$keyName]] = $el;
                }
            }

            return $out;
        };

        $theirs = $index($theirsList);
        $mine = $index($mineList);
        $baseList = is_array($baseValues[$field] ?? null) && array_is_list($baseValues[$field]) ? $index($baseValues[$field]) : null;
        $merged = $theirs;
        $rows = [];
        $changed = false;

        foreach ($mine as $key => $el) {
            $prefix = "{$field}.{$key}";

            if (! isset($theirs[$key])) {
                if ($baseList !== null && isset($baseList[$key])) {
                    // They removed what I did not touch: it stays removed.
                    if (self::same($el, $baseList[$key])) {
                        continue;
                    }

                    // They removed what I changed.
                    $rows[] = self::row($entity, $prefix, $field, $el, null, $baseList[$key], 'conflict');
                } else {
                    $rows[] = self::row($entity, $prefix, $field, $el, null, null, 'clean');
                    $merged[$key] = $el;
                    $changed = true;
                }

                continue;
            }

            foreach ($el as $f => $value) {
                if ($f === $keyName) {
                    continue;
                }

                $path = "{$prefix}.{$f}";
                $base = $baseList !== null ? (array_key_exists($f, $baseList[$key] ?? []) ? $baseList[$key][$f] : self::UNKNOWN) : self::base($baseValues, $path);
                $row = self::row($entity, $path, $field, $value, $theirs[$key][$f] ?? null, $base);
                $rows[] = $row;

                if ($row['result'] === 'clean') {
                    $merged[$key][$f] = $value;
                    $changed = true;
                }
            }
        }

        // Removed on my side: known only when the base list was sent.
        foreach ((array) $baseList as $key => $baseEl) {
            if (isset($mine[$key]) || ! isset($theirs[$key])) {
                continue;
            }

            $path = "{$field}.{$key}";
            if (self::same($theirs[$key], $baseEl)) {
                $rows[] = self::row($entity, $path, $field, null, $theirs[$key], $baseEl, 'clean');
                unset($merged[$key]);
                $changed = true;
            } else {
                $rows[] = self::row($entity, $path, $field, null, $theirs[$key], $baseEl, 'conflict');
            }
        }

        return ['rows' => $rows, 'merged' => array_values($merged), 'changed' => $changed];
    }

    /** One compared field. @return array<string, mixed> */
    private static function row(string $entity, string $path, string $top, mixed $mine, mixed $theirs, mixed $base, ?string $result = null): array
    {
        $mobile = self::isMobile($path);

        $result ??= match (true) {
            self::same($theirs, $mine, $mobile) => 'same',
            $base === self::UNKNOWN => 'conflict',
            self::same($theirs, $base, $mobile) => 'clean',
            default => 'conflict',
        };

        return ['path' => $path, 'top' => $top, 'mine' => $mine, 'theirs' => $theirs, 'base' => $base, 'result' => $result];
    }

    /** The row as sent back in error.conflicts (FR-M25.04-04). @return array<string, mixed> */
    private static function conflictRow(string $entity, array $r): array
    {
        $mobile = self::isMobile($r['path']);
        $show = fn ($v) => $v === self::UNKNOWN ? null : ($mobile ? self::last4($v) : $v);

        return array_filter([
            'field' => $r['path'],
            'base' => $show($r['base']),
            'mine' => $show($r['mine']),
            'theirs' => $show($r['theirs']),
            'group' => $r['group'] ?? null,
            'changed_by' => null,
            'changed_at' => null,
        ], fn ($v, $k) => $v !== null || in_array($k, ['field', 'base', 'mine', 'theirs', 'changed_by', 'changed_at'], true), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, mixed> */
    private static function answer(string $action, array $data, string $reason, array $clean = [], array $conflicts = [], array $merged = []): array
    {
        return [
            'action' => $action,
            'data' => $data,
            'reason' => $reason,
            'clean_fields' => array_values($clean),
            'conflicts' => array_values($conflicts),
            'merged_fields' => array_values($merged),
        ];
    }

    /** Nested assoc arrays (jsonb) become dotted paths; lists and scalars stay one value. @return array<string, mixed> */
    private static function flatten(string $prefix, mixed $value): array
    {
        if (! is_array($value) || $value === [] || array_is_list($value)) {
            return [$prefix => $value];
        }

        $out = [];
        foreach ($value as $k => $v) {
            $out += self::flatten($prefix.'.'.$k, $v);
        }

        return $out;
    }

    private static function get(array $server, string $path): mixed
    {
        return array_key_exists($path, $server) ? $server[$path] : data_get($server, $path);
    }

    private static function base(?array $baseValues, string $path): mixed
    {
        if ($baseValues === null) {
            return self::UNKNOWN;
        }

        if (array_key_exists($path, $baseValues)) {
            return $baseValues[$path];
        }

        $marker = new \stdClass;
        $value = data_get($baseValues, $path, $marker);

        return $value === $marker ? self::UNKNOWN : $value;
    }

    private static function inGroup(string $path, array $fields): bool
    {
        foreach ($fields as $f) {
            if ($path === $f || str_starts_with($path, $f.'.')) {
                return true;
            }
        }

        return false;
    }

    private static function isMobile(string $path): bool
    {
        $last = str_contains($path, '.') ? substr($path, strrpos($path, '.') + 1) : $path;

        return in_array($last, (array) SyncQueueSettings::get('mobile_fields'), true);
    }

    private static function last4(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) BanglaInput::digits((string) $value)) ?? '';

        return $digits === '' ? null : '…'.substr($digits, -4);
    }

    /** One value in a form that compares equal however it was typed (§3.0.9). */
    private static function norm(mixed $value, bool $mobile = false): string
    {
        if ($mobile && $value !== null && $value !== '') {
            $digits = preg_replace('/\D+/', '', (string) BanglaInput::digits((string) $value)) ?? '';

            return 'm:'.substr($digits, -10);
        }

        return json_encode(ClientId::normalize(self::clean($value)), JSON_UNESCAPED_UNICODE);
    }

    private static function clean(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($v) => self::clean($v), $value);
        }

        if (is_string($value)) {
            $value = (string) BanglaInput::text(BanglaInput::digits($value));
            $number = BanglaInput::number($value);

            if (is_string($number) && $number !== '' && is_numeric($number)) {
                return $number;
            }

            return $value === '' ? null : $value;
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private static function entry(string $entity): array
    {
        if (! class_exists(SyncEntities::class)) {
            return [];
        }

        return (array) (SyncEntities::get($entity) ?? []);
    }
}
