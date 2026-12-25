<?php

namespace App\Modules\Home\Support;

use App\Models\Voucher;
use App\Support\BanglaInput;
use App\Support\Security\SensitiveData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * What somebody writes in words beside an entry of a home ("ডাক্তার দেখালাম",
 * "রহিমের কাছ থেকে ধার") is private like health and money, so the plan (Plan 01,
 * part ছ) wants it encrypted. The sums stay readable for the database, because
 * every balance and report is added up there; the words do not.
 *
 * The columns keep their names: a value of a home begins with "hw1:" and is
 * read back by the cast HiddenWords, so every page works as before. Words of
 * other businesses stay as they are. Models that use the trait KeepsHomeWords:
 * Voucher, VoucherLine, JournalEntry, JournalLine, Loan.
 *
 * A search in the notes cannot be done by the database there: found() does it.
 *
 * Added by hand (batch 32).
 */
final class HomeWords
{
    public const MARK = 'hw1:';

    /** table => columns with words */
    public const COLUMNS = [
        'vouchers' => ['notes', 'reversal_reason'],
        'voucher_lines' => ['description'],
        'ledger_entries' => ['description', 'reason'],
        'ledger_lines' => ['description'],
        // M52.04: what somebody writes about money lent or borrowed, its name too, since that is often a person or a reason.
        'loans' => ['name', 'interest_terms', 'notes'],
    ];

    public static function isHidden(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::MARK) && self::open($value) !== null;
    }

    public static function hide(string $words): string
    {
        return self::MARK.SensitiveData::encrypt($words);
    }

    /** The words, whichever way they are kept. A value no known key opens is shown as dots, never as code. */
    public static function show(?string $value): ?string
    {
        if ($value === null || ! str_starts_with($value, self::MARK)) {
            return $value;
        }

        return self::open($value) ?? (preg_match('/^'.self::MARK.'\S{40,}$/', $value) === 1 ? '••••' : $value);
    }

    /**
     * Vouchers of a home whose notes hold a word; null when the business is
     * no home (the database can look itself).
     *
     * @return list<string>|null
     */
    public static function found(?string $businessId, string $term): ?array
    {
        if ($businessId === null || ! Home::isPrivate($businessId)) {
            return null;
        }

        $term = self::plain($term);
        $out = [];

        foreach (DB::table('vouchers')->where('business_id', $businessId)->whereNotNull('notes')->orderByDesc('voucher_date')->orderByDesc('created_at')
            ->limit((int) config('hisabdali.home.search_max', 5000))->get(['id', 'notes']) as $row) {
            if ($term !== '' && str_contains(self::plain((string) self::show($row->notes)), $term)) {
                $out[] = (string) $row->id;
            }
        }

        return $out;
    }

    /**
     * Hide, or show again, what homes have written so far (the migration).
     * The books refuse any change, so their guard is off for this alone, in
     * the transaction of the migration: words only, never a sum or a day.
     *
     * @param  list<string>|null  $tables  only these tables of COLUMNS (a migration names its own); null = all
     * @param  list<string>|null  $types  only businesses of these types (batch 33); null = the homes, or everybody when words are shown again
     */
    public static function convert(bool $hide, ?array $tables = null, ?array $types = null): int
    {
        $homes = DB::table('businesses')->when($types !== null || $hide, fn ($q) => $q->whereIn('type', $types ?? Home::types()))->pluck('id')->all();
        $done = 0;
        // Checks that wait for the end of a transaction would stand in the way of ALTER TABLE.
        DB::getDriverName() === 'pgsql' && DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        foreach ($tables === null ? self::COLUMNS : array_intersect_key(self::COLUMNS, array_flip($tables)) as $table => $columns) {
            $final = str_starts_with($table, 'ledger_') && DB::getDriverName() === 'pgsql';
            $final && DB::statement("ALTER TABLE {$table} DISABLE TRIGGER {$table}_final");

            foreach ($columns as $column) {
                DB::table($table)->whereIn('business_id', $homes)->whereNotNull($column)
                    ->where($column, $hide ? 'not like' : 'like', self::MARK.'%')
                    ->chunkById(500, function ($rows) use ($table, $column, $hide, &$done) {
                        foreach ($rows as $row) {
                            DB::table($table)->where('id', $row->id)->update([$column => $hide ? self::hide($row->{$column}) : self::show($row->{$column})]);
                            $done++;
                        }
                    });
            }

            $final && DB::statement("ALTER TABLE {$table} ENABLE TRIGGER {$table}_final");
        }

        return $done;
    }

    private static function open(string $value): ?string
    {
        try {
            return SensitiveData::decrypt(substr($value, strlen(self::MARK)));
        } catch (Throwable) {
            return null;
        }
    }

    private static function plain(string $words): string
    {
        return mb_strtolower(Str::squish((string) BanglaInput::digits($words)));
    }
}
