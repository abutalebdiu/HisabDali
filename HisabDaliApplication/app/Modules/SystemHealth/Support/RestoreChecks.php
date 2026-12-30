<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\LedgerReport;
use App\Support\Security\SensitiveData;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * M26.02 What is looked at in a database that came back from a backup
 * (BR-M26.02-06). Every check gets the connection to look through and gives
 * [is it right, a note]; notes hold numbers of rows and codes, never a name
 * or a sum of money (D-10). Nothing here writes. Added by hand (batch 49).
 *
 * facts() is the other half: taken at the moment of the backup, kept with
 * the run, and compared here to the row.
 */
final class RestoreChecks
{
    /** Columns that hold a secret under another name than "…_enc". */
    private const LOCKED = [['admin_mfa', 'secret'], ['payment_gateways', 'credentials'], ['seller_payout_accounts', 'number'], ['seller_couriers', 'credentials']];

    /** @return array{tables: int, migrations: int, migration: ?string, counts: array<string, int>, newest: ?string, audit: array<string, array{0: int, 1: string}>} */
    public static function facts(Connection $db): array
    {
        $tables = self::tables($db);
        $counts = [];
        foreach ((array) HealthSettings::get('count_tables') as $table) {
            in_array($table, $tables, true) && $counts[$table] = $db->table($table)->count();
        }

        return [
            'tables' => count($tables),
            'migrations' => in_array('migrations', $tables, true) ? $db->table('migrations')->count() : 0,
            'migration' => in_array('migrations', $tables, true) ? $db->table('migrations')->max('migration') : null,
            'counts' => $counts,
            'newest' => in_array('ledger_entries', $tables, true) ? $db->table('ledger_entries')->max('posted_at') : null,
            'audit' => self::auditDigests($db, $tables),
        ];
    }

    /** Tables, migrations and rows as at the moment of the backup, and the newest entry of the books. @param array<string, mixed> $then facts of the run @return array{0: bool, 1: string} */
    public static function rowCounts(Connection $db, array $then): array
    {
        $now = self::facts($db);

        if (($then['counts'] ?? []) === []) {
            // A backup made by a command of one's own keeps no facts: at least the people and the tables of this software must be there.
            $ok = $now['migrations'] > 0 && ($now['counts']['users'] ?? 0) > 0;

            return [$ok, self::say($ok ? 'counts_no_facts' : 'counts_empty')];
        }

        $wrong = array_keys(array_filter($then['counts'], fn ($n, $table) => ($now['counts'][$table] ?? null) !== $n, ARRAY_FILTER_USE_BOTH));
        foreach (['tables', 'migrations', 'migration', 'newest'] as $key) {
            if (($now[$key] ?? null) !== ($then[$key] ?? null)) {
                $wrong[] = $key;
            }
        }

        return $wrong === []
            ? [true, self::say('counts_ok', ['tables' => $now['tables'], 'rows' => array_sum($now['counts']), 'n' => count($now['counts'])])]
            : [false, self::say('counts_bad', ['list' => implode(', ', array_slice($wrong, 0, 8))])];
    }

    /** Debit = credit in every entry and in every business. @return array{0: bool, 1: string} */
    public static function ledger(Connection $db): array
    {
        $entries = (int) $db->selectOne('SELECT count(*) AS n FROM (SELECT e.id FROM ledger_entries e LEFT JOIN ledger_lines l ON l.entry_id = e.id GROUP BY e.id, e.total
            HAVING coalesce(sum(l.debit), 0) <> coalesce(sum(l.credit), 0) OR coalesce(sum(l.debit), 0) <> e.total) x')->n;
        $businesses = (int) $db->selectOne('SELECT count(*) AS n FROM (SELECT business_id FROM ledger_lines GROUP BY business_id HAVING sum(debit) <> sum(credit)) x')->n;

        return $entries + $businesses === 0
            ? [true, self::say('ledger_ok', ['n' => $db->table('ledger_entries')->count(), 'b' => $db->table('ledger_lines')->distinct()->count('business_id')])]
            : [false, self::say('ledger_bad', ['n' => $entries, 'b' => $businesses])];
    }

    /** What people owe is read from the books, never stored: every line that names a party must find it, in the same business. @return array{0: bool, 1: string} */
    public static function parties(Connection $db): array
    {
        $lost = (int) $db->selectOne('SELECT count(*) AS n FROM ledger_lines l LEFT JOIN parties p ON p.id = l.party_id AND p.business_id = l.business_id WHERE l.party_id IS NOT NULL AND p.id IS NULL')->n;

        return [$lost === 0, self::say($lost === 0 ? 'parties_ok' : 'parties_bad', ['n' => $lost])];
    }

    /** What stands in stock is the sum of what came and went. @return array{0: bool, 1: string} */
    public static function stock(Connection $db): array
    {
        $wrong = (int) $db->selectOne('SELECT count(*) AS n FROM stock_balances b FULL JOIN (SELECT item_id, stock_location_id, sum(qty_base) AS q FROM stock_movements GROUP BY 1, 2) m
            ON m.item_id = b.item_id AND m.stock_location_id = b.stock_location_id WHERE coalesce(b.qty_base, 0) <> coalesce(m.q, 0)')->n;

        return [$wrong === 0, self::say($wrong === 0 ? 'stock_ok' : 'stock_bad', ['n' => $wrong === 0 ? $db->table('stock_balances')->count() : $wrong])];
    }

    /** @param array<string, mixed> $then facts of the run @return array{0: bool, 1: string} */
    public static function audit(Connection $db, array $then): array
    {
        $days = (array) ($then['audit'] ?? []);
        if ($days === []) {
            return [true, self::say('audit_none')];
        }

        $wrong = array_keys(array_diff_assoc(array_map(json_encode(...), $days), array_map(json_encode(...), self::auditDigests($db, ['audit_logs'], array_key_first($days), array_key_last($days)))));

        return [$wrong === [], self::say($wrong === [] ? 'audit_ok' : 'audit_bad', ['n' => count($days), 'list' => implode(', ', $wrong)])];
    }

    /** Every key that locked something is still known, and what is locked opens. @return array{0: bool, 1: string} */
    public static function keys(Connection $db): array
    {
        $columns = array_map(fn ($r) => [(string) $r->t, (string) $r->c], $db->select("SELECT c.table_name AS t, c.column_name AS c FROM information_schema.columns c JOIN information_schema.tables t USING (table_schema, table_name)
            WHERE c.table_schema = 'public' AND t.table_type = 'BASE TABLE' AND c.column_name LIKE '%\\_enc' AND c.data_type IN ('text', 'character varying') ORDER BY 1, 2"));
        $tables = self::tables($db);
        [$seen, $bad] = [0, []];

        foreach ([...$columns, ...array_filter(self::LOCKED, fn ($c) => in_array($c[0], $tables, true))] as [$table, $column]) {
            // One value for each key among 10,000 rows, and a handful more.
            $values = $db->select("WITH s AS (SELECT \"{$column}\"::text AS v FROM \"{$table}\" WHERE \"{$column}\" IS NOT NULL AND \"{$column}\"::text <> '' LIMIT 10000)
                (SELECT DISTINCT ON (CASE WHEN v LIKE 'k:%' THEN split_part(v, ':', 2) ELSE '' END) v FROM s) UNION (SELECT v FROM s LIMIT 20)");

            foreach ($values as $row) {
                $seen++;
                $value = trim((string) $row->v, '"');

                try {
                    str_starts_with($value, 'k:') ? SensitiveData::decrypt($value) : Crypt::decryptString($value);
                } catch (Throwable) {
                    $bad[$table.'.'.$column] = true;
                }
            }
        }

        return $bad === [] ? [true, self::say('keys_ok', ['n' => $seen])] : [false, self::say('keys_bad', ['list' => implode(', ', array_slice(array_keys($bad), 0, 8))])];
    }

    /** The software itself reads the restored database: people, and the trial balance of the businesses with the most entries. @return array{0: bool, 1: string} */
    public static function smoke(string $connection): array
    {
        return DB::usingConnection($connection, function () use ($connection) {
            $person = User::query()->whereNotNull('password')->first();
            $busy = DB::connection($connection)->table('ledger_entries')->select('business_id')->groupBy('business_id')->orderByRaw('count(*) DESC')->limit((int) HealthSettings::get('backup.sample_businesses'))->pluck('business_id')->all();

            foreach (Business::query()->whereIn('id', $busy)->get() as $business) {
                if (! LedgerReport::trialBalance($business, '9999-12-31')['balanced']) {
                    return [false, self::say('smoke_bad')];
                }
            }

            return [$person !== null, self::say($person !== null ? 'smoke_ok' : 'smoke_empty', ['n' => count($busy)])];
        });
    }

    /**
     * Some papers, chosen by chance: is the file in the backup of the files, and is it the right one?
     *
     * @param  callable(list<string>): string  $take  brings files (paths below storage/app) out of the backup into a folder and gives the folder
     * @return array{0: bool, 1: string}
     */
    public static function files(Connection $db, ?callable $take): array
    {
        $papers = $db->table('documents')->whereNotNull('sha256')->whereNull('purged_at')->inRandomOrder()->limit((int) HealthSettings::get('backup.sample_files'))->get(['id', 'file_path', 'sha256', 'sealed']);
        if ($papers->isEmpty()) {
            return [true, self::say('files_none')];
        }

        $disk = (string) config('hisabdali.documents.disk', 'local');
        $root = (string) config('filesystems.disks.'.$disk.'.root');
        $below = str_starts_with($root, storage_path('app').'/') ? substr($root, strlen(storage_path('app')) + 1).'/' : null;

        if ($below !== null && $take === null) {
            return [false, self::say('files_no_backup')];
        }

        // Papers kept at another company are not in this server's copy: there the thing itself is looked at.
        $dir = $below === null ? null : $take($papers->map(fn ($p) => $below.$p->file_path)->all());
        $lost = [];

        foreach ($papers as $paper) {
            $bytes = $dir === null ? Storage::disk($disk)->get($paper->file_path) : (is_file($f = $dir.'/'.$below.$paper->file_path) ? file_get_contents($f) : null);

            try {
                $bytes = is_string($bytes) && $paper->sealed ? SensitiveData::decrypt($bytes) : $bytes;
            } catch (Throwable) {
                $bytes = null;
            }

            if (! is_string($bytes) || hash('sha256', $bytes) !== trim((string) $paper->sha256)) {
                $lost[] = $paper->id;
            }
        }

        // A paper somebody deleted between the two copies of that night is not missing.
        $lost = $lost === [] ? 0 : DB::table('documents')->whereIn('id', $lost)->whereNull('purged_at')->count();

        return [$lost === 0, self::say($lost === 0 ? 'files_ok' : 'files_bad', ['n' => $papers->count(), 'bad' => $lost])];
    }

    /** @param array<string, string|int> $values */
    public static function say(string $key, array $values = []): string
    {
        return strtr((string) __('backup_jobs.notes.'.$key, $values, 'bn'), array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯')));
    }

    /** @return list<string> */
    private static function tables(Connection $db): array
    {
        return array_map(fn ($r) => (string) $r->t, $db->select("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY 1"));
    }

    /** Rows and SHA-256 of the audit log, day by day, of the last days (SEC-96). @param list<string> $tables @return array<string, array{0: int, 1: string}> */
    private static function auditDigests(Connection $db, array $tables, ?string $from = null, ?string $to = null): array
    {
        if (! in_array('audit_logs', $tables, true)) {
            return [];
        }

        $from ??= now('UTC')->subDays((int) HealthSettings::get('backup.audit_days'))->toDateString();
        $to ??= now('UTC')->addDay()->toDateString();
        $db->statement("SET TIME ZONE 'UTC'");
        $out = [];

        foreach ($db->select("SELECT created_at::date::text AS d, count(*) AS n, encode(sha256(convert_to(string_agg(md5(a::text), '' ORDER BY id), 'UTF8')), 'hex') AS h
            FROM audit_logs a WHERE created_at >= ?::date AND created_at < ?::date + 1 GROUP BY 1 ORDER BY 1", [$from, $to]) as $row) {
            $out[(string) $row->d] = [(int) $row->n, (string) $row->h];
        }

        return $out;
    }
}
