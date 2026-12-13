<?php

namespace App\Modules\Breaches\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.08 Subject query helpers (BR-M26.08-05). Added by hand. Read only;
 * each returns IDs only, never names or numbers:
 *   list<array{0: 'user'|'business'|'party', 1: string id, 2: ?string business_id}>
 *
 * STAND-INs while the request logs of FR-M26.03-03 do not exist:
 *  - users_signed_in_from_ip reads audit_logs.ip (actions by those users
 *    from those addresses) and, with the database session driver, the
 *    sessions table's ip_address and last_activity;
 *  - businesses_read_by_user reads audit_logs (business_id of the events
 *    of that user or admin in the window).
 */
final class SubjectQueries
{
    public const KEYS = ['attachments_by_path', 'users_signed_in_from_ip', 'businesses_read_by_user', 'parties_of_businesses', 'users_all'];

    /**
     * @param  array{path?: string, ips?: list<string>, user_id?: string, business_ids?: list<string>}  $params
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    public static function run(string $key, CarbonInterface $from, CarbonInterface $to, array $params): array
    {
        return match ($key) {
            'attachments_by_path' => self::attachmentsByPath((string) ($params['path'] ?? ''), $from, $to),
            'users_signed_in_from_ip' => self::usersFromIps((array) ($params['ips'] ?? []), $from, $to),
            'businesses_read_by_user' => self::businessesReadBy((string) ($params['user_id'] ?? ''), $from, $to),
            'parties_of_businesses' => self::partiesOf((array) ($params['business_ids'] ?? [])),
            'users_all' => self::usersAll(),
            default => throw new BreachException('VALIDATION_FAILED', __('breaches.msg.query_unknown'), 'query_key'),
        };
    }

    /** Businesses with documents stored under the path and changed in the window, and their owners. */
    private static function attachmentsByPath(string $path, CarbonInterface $from, CarbonInterface $to): array
    {
        $path = trim($path, " /");

        if ($path === '' || ! Schema::hasTable('documents')) {
            return [];
        }

        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $path).'%';
        $businessIds = DB::table('documents')
            ->where('file_path', 'like', $like)
            ->where(fn ($q) => $q->whereBetween('created_at', [$from, $to])->orWhereBetween('updated_at', [$from, $to]))
            ->distinct()->pluck('business_id')->map(fn ($id) => (string) $id)->all();

        return self::withOwners($businessIds);
    }

    private static function usersFromIps(array $ips, CarbonInterface $from, CarbonInterface $to): array
    {
        $ips = array_values(array_filter(array_map('trim', $ips), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false));

        if ($ips === []) {
            return [];
        }

        $ids = DB::table('audit_logs')->whereIn('ip', $ips)->whereBetween('created_at', [$from, $to])
            ->whereNotNull('actor_user_id')->distinct()->pluck('actor_user_id')->map(fn ($id) => (string) $id)->all();

        $table = config('session.table', 'sessions');

        if (config('session.driver') === 'database' && Schema::hasTable($table)) {
            $ids = [...$ids, ...DB::table($table)->whereIn('ip_address', $ips)->whereNotNull('user_id')
                ->whereBetween('last_activity', [$from->getTimestamp(), $to->getTimestamp()])
                ->distinct()->pluck('user_id')->map(fn ($id) => (string) $id)->all()];
        }

        return array_map(fn ($id) => ['user', $id, null], array_values(array_unique($ids)));
    }

    private static function businessesReadBy(string $userId, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $userId)) {
            return [];
        }

        $ids = DB::table('audit_logs')->where('actor_user_id', $userId)->whereNotNull('business_id')
            ->whereBetween('created_at', [$from, $to])->distinct()->pluck('business_id')->map(fn ($id) => (string) $id)->all();

        return array_map(fn ($id) => ['business', $id, null], $ids);
    }

    private static function partiesOf(array $businessIds): array
    {
        $businessIds = array_values(array_filter($businessIds, fn ($id) => preg_match('/^[0-9a-f-]{36}$/i', (string) $id)));

        if ($businessIds === [] || ! Schema::hasTable('parties')) {
            return [];
        }

        return DB::table('parties')->whereIn('business_id', $businessIds)->orderBy('id')->get(['id', 'business_id'])
            ->map(fn ($row) => ['party', (string) $row->id, (string) $row->business_id])->all();
    }

    private static function usersAll(): array
    {
        return DB::table('users')->where('status', 'active')->orderBy('id')->pluck('id')
            ->map(fn ($id) => ['user', (string) $id, null])->all();
    }

    /** Business rows plus their owners' user rows. */
    private static function withOwners(array $businessIds): array
    {
        if ($businessIds === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('businesses')->whereIn('id', $businessIds)->get(['id', 'owner_id']) as $row) {
            $out[] = ['business', (string) $row->id, null];

            if ($row->owner_id) {
                $out[] = ['user', (string) $row->owner_id, null];
            }
        }

        return $out;
    }

    /**
     * Read the CSV of FR (subjects): columns subject_type, subject_id; at most
     * breach.csv_max_rows rows; every ID must exist (MSG-M26.08-14).
     *
     * @return list<array{0: string, 1: string, 2: ?string}>
     *
     * @throws BreachException
     */
    public static function csv(string $path): array
    {
        $max = (int) BreachSettings::get('csv_max_rows');
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.csv_invalid', ['row' => 1, 'reason' => __('breaches.msg.csv_unreadable')]), 'csv_file');
        }

        $rows = [];
        $line = 0;
        $head = null;

        try {
            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $line++;

                if ($cells === [null] || $cells === ['']) {
                    continue;
                }

                $cells = array_map(fn ($c) => trim((string) $c, " \t\r\n\u{FEFF}"), $cells);

                if ($head === null) {
                    $head = array_flip(array_map('strtolower', $cells));

                    if (! isset($head['subject_type'], $head['subject_id'])) {
                        throw self::csvError($line, __('breaches.msg.csv_columns'));
                    }

                    continue;
                }

                if (count($rows) >= $max) {
                    throw self::csvError($line, __('breaches.msg.csv_too_many', ['max' => $max]));
                }

                $type = strtolower($cells[$head['subject_type']] ?? '');
                $id = strtolower($cells[$head['subject_id']] ?? '');

                if (! in_array($type, ['user', 'business', 'party'], true)) {
                    throw self::csvError($line, __('breaches.msg.csv_type'));
                }

                if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id)) {
                    throw self::csvError($line, __('breaches.msg.csv_id'));
                }

                $rows[$type.':'.$id] = [$type, $id, null, $line];
            }
        } finally {
            fclose($handle);
        }

        // Every ID must exist; parties also need their business.
        $tables = ['user' => 'users', 'business' => 'businesses', 'party' => 'parties'];
        $out = [];

        foreach ($tables as $type => $table) {
            $wanted = array_filter($rows, fn ($r) => $r[0] === $type);

            foreach (array_chunk($wanted, 1000, true) as $chunk) {
                $ids = array_map(fn ($r) => $r[1], $chunk);
                $found = $type === 'party'
                    ? DB::table($table)->whereIn('id', $ids)->pluck('business_id', 'id')->map(fn ($b) => (string) $b)->all()
                    : DB::table($table)->whereIn('id', $ids)->pluck('id', 'id')->all();

                foreach ($chunk as $row) {
                    if (! array_key_exists($row[1], $found)) {
                        throw self::csvError($row[3], __('breaches.msg.csv_missing'));
                    }

                    $out[] = [$type, $row[1], $type === 'party' ? (string) $found[$row[1]] : null];
                }
            }
        }

        return $out;
    }

    private static function csvError(int $row, string $reason): BreachException
    {
        return new BreachException('VALIDATION_FAILED', __('breaches.msg.csv_invalid', ['row' => $row, 'reason' => $reason]), 'csv_file');
    }
}
