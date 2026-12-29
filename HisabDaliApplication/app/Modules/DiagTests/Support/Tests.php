<?php

namespace App\Modules\DiagTests\Support;

use App\Models\Business;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Models\DiagTestPrice;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M77.01 The only writer of diag_tests and diag_test_prices. Of a test the
 * newest price that has begun counts; a bill that is written keeps its own.
 * No test and no price is proposed by the software. A test that stands on a
 * bill is only taken out of use. Added by hand (batch 45).
 */
final class Tests
{
    private const FIXED = [
        // The most a test can cost in taka: a guard against a slip of the finger.
        'price_max' => 1000000,
        'hours_max' => 2160,
        // Tests of a centre, and lines pasted at once.
        'tests_max' => 1000, 'paste_max' => 200,
        'per_page' => 50,
    ];

    public static function get(string $key): int
    {
        return (int) config('hisabdali.diag_tests.'.$key, self::FIXED[$key] ?? 0);
    }

    /** @return Builder<DiagTest> */
    public static function query(Business $business): Builder
    {
        return DiagTest::query()->withoutGlobalScope('business')->where('diag_tests.business_id', $business->getKey());
    }

    public static function find(Business $business, ?string $id): ?DiagTest
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->find($id) : null;
    }

    /** In the order of the lists: by group, then by name. @return Collection<int, DiagTest> */
    public static function of(Business $business, bool $all = false): Collection
    {
        return self::ordered(self::query($business)->when(! $all, fn ($q) => $q->where('active', true)))->get()->toBase();
    }

    /** @param Builder<DiagTest> $query @return Builder<DiagTest> */
    public static function ordered(Builder $query): Builder
    {
        return $query->orderByRaw("array_position(array['".implode("','", DiagTest::KINDS)."']::varchar[], diag_tests.kind)")->orderByRaw('lower(diag_tests.name)');
    }

    /** What counts on a day, in one query. @return array<string, DiagTestPrice> by test; a test without a price is not in it */
    public static function pricesOn(Business $business, string $day): array
    {
        return DiagTestPrice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('starts_on', '<=', $day)
            ->selectRaw('distinct on (test_id) *')->orderBy('test_id')->orderByDesc('starts_on')->get()->keyBy(fn (DiagTestPrice $p) => (string) $p->test_id)->all();
    }

    /** Prices that begin later. @return array<string, DiagTestPrice> the next one by test */
    public static function pricesLater(Business $business, string $day): array
    {
        return DiagTestPrice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('starts_on', '>', $day)
            ->selectRaw('distinct on (test_id) *')->orderBy('test_id')->orderBy('starts_on')->get()->keyBy(fn (DiagTestPrice $p) => (string) $p->test_id)->all();
    }

    /**
     * @param  array{name: string, short_name?: ?string, kind: string, hours?: ?int, price_paisa: int, starts_on?: ?string}  $data  starts_on: null = today
     *
     * @throws ChamberException name_used, many
     */
    public static function save(Business $business, ?DiagTest $test, array $data, string $userId): DiagTest
    {
        return DB::transaction(function () use ($business, $test, $data, $userId) {
            ChamberSettings::lock($business);
            $new = $test === null;
            $test = $new ? (new DiagTest)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]) : self::query($business)->findOrFail($test->getKey());
            $name = self::plain($data['name']);
            self::query($business)->whereRaw('lower(name) = lower(?)', [$name])->when(! $new, fn ($q) => $q->whereKeyNot($test->getKey()))->exists() && throw self::no('name_used', ['name' => $name], 'name');
            $new && self::query($business)->count() >= self::get('tests_max') && throw self::no('many', ['n' => Display::number(self::get('tests_max'))]);
            $test->forceFill(['name' => $name, 'short_name' => filled($data['short_name'] ?? null) ? self::plain((string) $data['short_name']) : null, 'kind' => $data['kind'], 'hours' => $data['hours'] ?? null]);
            $test->save();
            $changes = $new ? [] : Audit::diff($test, ['created_by']);
            $priced = self::price($test, (int) $data['price_paisa'], $data['starts_on'] ?? null, $userId);
            // The list of prices hangs on the wall for everybody to read: it is no secret.
            ($new || $changes !== [] || $priced !== null) && Audit::record('health.diagnostic.test.'.($new ? 'added' : 'changed'), $test, summary: __('diag_tests.audit.'.($new ? 'added' : 'changed'), ['name' => $test->name], 'bn'), changes: $changes, meta: $priced ?? [], business: $business);

            return $test;
        });
    }

    /** @return ?array{price: string, from: string} what was written, or null when nothing changed */
    private static function price(DiagTest $test, int $paisa, ?string $from, string $userId): ?array
    {
        $day = $from ?? ChamberSettings::today();
        $prices = DiagTestPrice::query()->withoutGlobalScope('business')->where('test_id', $test->getKey());
        $now = (clone $prices)->where('starts_on', '<=', $day)->orderByDesc('starts_on')->first();

        // The same price from the same time on: nothing new.
        if ($now !== null && $now->amount_paisa === $paisa) {
            return null;
        }

        $row = $now !== null && $now->starts_on->toDateString() === $day ? $now : (new DiagTestPrice)->forceFill(['business_id' => $test->business_id, 'test_id' => $test->getKey(), 'starts_on' => $day, 'created_by' => $userId]);
        $row->forceFill(['amount_paisa' => $paisa])->save();

        return ['price' => Money::toTaka($paisa), 'from' => $day];
    }

    /** A price that has not begun is taken off. */
    public static function dropLater(DiagTest $test): void
    {
        DB::transaction(function () use ($test) {
            ChamberSettings::lock((string) $test->business_id);
            DiagTestPrice::query()->withoutGlobalScope('business')->where('test_id', $test->getKey())->where('starts_on', '>', ChamberSettings::today())->delete() > 0
                && Audit::record('health.diagnostic.test.changed', $test, summary: __('diag_tests.audit.later_off', ['name' => $test->name], 'bn'), business: (string) $test->business_id);
        });
    }

    /** Out of use, or in use again. */
    public static function setActive(DiagTest $test, bool $on): void
    {
        DB::transaction(function () use ($test, $on) {
            ChamberSettings::lock((string) $test->business_id);
            $test->refresh();

            if ($test->active !== $on) {
                $test->forceFill(['active' => $on])->save();
                Audit::record('health.diagnostic.test.'.($on ? 'on' : 'off'), $test, summary: __('diag_tests.audit.'.($on ? 'on' : 'off'), ['name' => $test->name], 'bn'), business: (string) $test->business_id);
            }
        });
    }

    /**
     * Pasted lines "name, price", one test on a line; the price is the last
     * number of the line. Nothing is written here.
     *
     * @return list<array{line: int, text: string, name: string, paisa: ?int, state: string}> state: new, price (there already: only a new price), same, bad, twice
     */
    public static function read(Business $business, string $text): array
    {
        $there = self::query($business)->get()->keyBy(fn (DiagTest $t) => mb_strtolower($t->name));
        $now = self::pricesOn($business, ChamberSettings::today());
        [$out, $seen] = [[], []];

        foreach (array_slice(preg_split('/\R/u', $text) ?: [], 0, self::get('paste_max') + 100) as $i => $line) {
            $line = self::plain((string) $line);

            if ($line === '') {
                continue;
            }

            $latin = (string) BanglaInput::digits($line);
            // "CBC, 500", "CBC = 1,200 টাকা", or two cells of a sheet with a tab between them (made one space by plain()).
            $ok = preg_match('/^(.*?)[\s,;:|=\-–—]+(?:৳\s*)?(\d{1,3}(?:,\d{2,3})+|\d+)(\.\d{1,2})?\s*(?:\/-|\/=|৳|tk\.?|taka|টাকা)?\s*$/iu', $latin, $m) === 1;
            $name = $ok ? rtrim(mb_substr($line, 0, mb_strlen($m[1])), " \t,;:|=-–—") : $line;
            $paisa = $ok ? Money::toPaisa(str_replace(',', '', $m[2]).($m[3] ?? '')) : null;
            $key = mb_strtolower($name);
            $old = $there[$key] ?? null;
            $state = match (true) {
                $paisa === null, $name === '', mb_strlen($name) > 120, $paisa > self::get('price_max') * 100 => 'bad',
                isset($seen[$key]) => 'twice',
                $old === null => 'new',
                ($now[(string) $old->getKey()] ?? null)?->amount_paisa === $paisa => 'same',
                default => 'price',
            };
            $state === 'bad' || $seen[$key] = true;
            $out[] = ['line' => $i + 1, 'text' => $line, 'name' => $name, 'paisa' => $paisa, 'state' => $state];
        }

        return array_slice($out, 0, self::get('paste_max'));
    }

    /** What read() found is written: new tests go to one group, those that are there get the new price from today. @return array{new: int, price: int} @throws ChamberException many */
    public static function many(Business $business, string $text, string $kind, string $userId): array
    {
        return DB::transaction(function () use ($business, $text, $kind, $userId) {
            ChamberSettings::lock($business);
            $n = ['new' => 0, 'price' => 0];

            foreach (self::read($business, $text) as $row) {
                if (! isset($n[$row['state']])) {
                    continue;
                }

                $old = $row['state'] === 'new' ? null : self::query($business)->whereRaw('lower(name) = lower(?)', [$row['name']])->firstOrFail();
                self::save($business, $old, ($old === null ? ['kind' => $kind] : ['short_name' => $old->short_name, 'kind' => $old->kind, 'hours' => $old->hours]) + ['name' => $old->name ?? $row['name'], 'price_paisa' => (int) $row['paisa']], $userId);
                $n[$row['state']]++;
            }

            return $n;
        });
    }

    private static function plain(string $words): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $words));
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'diag_tests');
    }
}
