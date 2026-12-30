<?php

namespace App\Modules\MarketPrices\Support;

use App\Models\User;
use App\Modules\Imports\Support\SheetReader;
use App\Modules\Ledger\Support\Money;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceFile;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M29.01 Prices out of a CSV or Excel file (read by the reader of M26.10).
 * Every row is looked at first; with one fault nothing is saved.
 * Added by hand (batch 25).
 */
final class PriceFiles
{
    public const COLUMNS = ['day', 'market', 'upazila', 'product', 'kind', 'unit', 'low', 'high', 'grade', 'note'];

    public const NEEDED = ['day', 'market', 'product', 'kind', 'low'];

    public const MOST_ROWS = 2000;

    /**
     * What the file holds.
     *
     * @return array{rows: list<array<string, mixed>>, faults: list<array{row: int, text: string}>, far: int}
     */
    public static function look(string $path, string $extension, bool $farOk = false): array
    {
        $raw = SheetReader::raw($path, $extension, self::MOST_ROWS + 1);
        $first = array_key_first($raw);
        $head = $raw[$first];
        unset($raw[$first]);
        $columns = self::columns($head);

        if (($missing = array_diff(self::NEEDED, array_keys($columns))) !== []) {
            throw new PriceException('file_columns', ['columns' => implode(', ', array_map(fn (string $c) => (string) __('market_prices.columns.'.$c), $missing))], 'file');
        }

        if ($raw === []) {
            throw new PriceException('file_empty', [], 'file');
        }

        $markets = PriceMarket::query()->with(['upazila', 'district'])->where('state', PriceMarket::ACTIVE)->get();
        $byName = [];

        foreach ($markets as $market) {
            foreach (array_unique(array_filter([self::plain($market->name_bn), self::plain((string) $market->name_en)])) as $name) {
                $byName[$name][] = $market;
            }
        }

        $subjects = [];

        foreach (PriceSubject::query()->where('is_active', true)->get() as $subject) {
            foreach (array_filter([self::plain($subject->key), self::plain($subject->name_bn), self::plain($subject->name_en)]) as $name) {
                $subjects[$name] ??= $subject;
            }
        }

        $rows = [];
        $faults = [];
        $seen = [];

        foreach ($raw as $no => $cells) {
            $cell = fn (string $c) => isset($columns[$c]) ? trim((string) ($cells[$columns[$c]] ?? '')) : '';

            try {
                $row = self::row($cell, $byName, $subjects) + ['row' => (int) $no];
                $same = implode('|', [$row['market']->getKey(), $row['subject']->getKey(), $row['kind'], $row['grade'] === ($row['subject']->gradeWords()[0] ?? '') ? '' : $row['grade'], $row['day']]);

                if (isset($seen[$same])) {
                    throw new PriceException('file_twice', ['row' => Display::number($seen[$same])]);
                }

                $seen[$same] = (int) $no;
                $rows[] = $row;
            } catch (PriceException $e) {
                $faults[] = ['row' => (int) $no, 'text' => $e->getMessage()];
            }
        }

        $far = self::far($rows);

        if (! $farOk) {
            foreach ($far as $no => $usual) {
                $faults[] = ['row' => $no, 'text' => (string) __('market_prices.errors.file_far', ['usual' => $usual])];
            }
        }

        usort($faults, fn (array $a, array $b) => $a['row'] <=> $b['row']);

        return ['rows' => $rows, 'faults' => $faults, 'far' => count($far)];
    }

    /** Save what look() found, all of it or nothing. @param list<array<string, mixed>> $rows @return array{saved: int, same: int} */
    public static function save(array $rows, string $name, User $by, ?string $formKey = null): array
    {
        return DB::transaction(function () use ($rows, $name, $by, $formKey) {
            if ($formKey !== null) {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['price_files:'.$formKey]);

                if (($done = PriceFile::query()->where('form_key', $formKey)->first()) !== null) {
                    return ['saved' => $done->rows, 'same' => 0];
                }
            }

            $file = PriceFile::query()->create(['form_key' => $formKey, 'name' => Str::limit($name, 190, ''), 'user_id' => $by->getKey()]);
            // Always in the same order, so two files at once wait for each other and do not lock each other out.
            usort($rows, fn (array $a, array $b) => strcmp($a['market']->getKey(), $b['market']->getKey()));
            $saved = 0;

            foreach ($rows as $r) {
                $price = Prices::put($r['market'], $r['subject'], $r['kind'], $r['day'], $r['low'], $r['high'], $r['unit'], 'file', $by, $r['grade'], $r['note'], $file->getKey());
                $saved += $price->price_file_id === $file->getKey() ? 1 : 0;
            }

            $file->update(['rows' => $saved]);
            Audit::record('platform.market_price.file', $file, summary: __('market_prices.audit.file', ['name' => $file->name, 'count' => Display::number($saved)], 'bn'), business: false);

            return ['saved' => $saved, 'same' => count($rows) - $saved];
        });
    }

    /** The template: heads and one row that says "নমুনা"; UTF-8 with a BOM, so Excel shows Bangla. */
    public static function template(): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        \App\Support\Csv::put($out, array_map(fn (string $c) => __('market_prices.columns.'.$c).(in_array($c, self::NEEDED, true) ? ' *' : ''), self::COLUMNS), ',', '"', '');
        \App\Support\Csv::put($out, array_values((array) __('market_prices.template_row')), ',', '"', '');
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** Head words (both languages, or the column's own name) => place in the row. @return array<string, int> */
    private static function columns(array $head): array
    {
        $found = [];

        foreach ($head as $i => $word) {
            $word = self::plain(rtrim((string) $word, ' *'));

            foreach (self::COLUMNS as $column) {
                if (! isset($found[$column]) && in_array($word, [$column, self::plain((string) __('market_prices.columns.'.$column, [], 'bn')), self::plain((string) __('market_prices.columns.'.$column, [], 'en'))], true)) {
                    $found[$column] = (int) $i;
                }
            }
        }

        return $found;
    }

    /** One row, or a PriceException that says what is wrong with it. */
    private static function row(\Closure $cell, array $byName, array $subjects): array
    {
        $day = self::day($cell('day')) ?? throw new PriceException('file_day', ['value' => $cell('day')]);

        if ($day > PriceBook::today()) {
            throw new PriceException('future');
        }

        $markets = collect($byName[self::plain($cell('market'))] ?? []);

        if (($upazila = self::plain($cell('upazila'))) !== '') {
            $markets = $markets->filter(fn (PriceMarket $m) => in_array($upazila, [self::plain((string) $m->upazila?->name_bn), self::plain((string) $m->upazila?->name_en)], true));
        }

        if ($markets->isEmpty()) {
            throw new PriceException('file_market', ['value' => trim($cell('market').' '.$cell('upazila'))]);
        }

        if ($markets->count() > 1) {
            throw new PriceException('file_market_two', ['value' => $cell('market')]);
        }

        $subject = $subjects[self::plain($cell('product'))] ?? throw new PriceException('file_product', ['value' => $cell('product')]);
        $kind = self::word($cell('kind'), MarketPrice::KINDS, 'kinds') ?? throw new PriceException('file_kind', ['value' => $cell('kind')]);
        $unit = $cell('unit') === '' ? $subject->unit : (self::word($cell('unit'), array_keys(PriceUnits::UNITS), 'units', '_short') ?? throw new PriceException('file_unit', ['value' => $cell('unit')]));

        if (! in_array($unit, $subject->units(), true)) {
            throw new PriceException('unit', ['units' => implode(', ', array_map(fn (string $u) => PriceUnits::label($u), $subject->units()))]);
        }

        $low = self::sum($cell('low'));
        $high = $cell('high') === '' ? $low : self::sum($cell('high'));

        if ($high < $low) {
            throw new PriceException('order');
        }

        if ($cell('grade') !== '' && ! in_array($cell('grade'), $subject->gradeWords(), true)) {
            throw new PriceException('grade', ['grades' => implode(', ', $subject->gradeWords())]);
        }

        return ['market' => $markets->first(), 'subject' => $subject, 'kind' => $kind, 'day' => $day, 'unit' => $unit, 'low' => $low, 'high' => $high, 'grade' => $cell('grade'), 'note' => $cell('note') === '' ? null : Str::limit($cell('note'), 300, '')];
    }

    /** Rows whose sum is far from the usual one: row number => the usual in words. @return array<int, string> */
    private static function far(array $rows): array
    {
        $out = [];

        foreach (collect($rows)->where('grade', '')->groupBy(fn (array $r) => $r['market']->getKey().'|'.$r['day']) as $of) {
            $usual = Prices::usual($of[0]['market'], $of->map(fn (array $r) => $r['subject']->getKey())->unique()->values()->all(), $of[0]['day']);

            foreach ($of as $r) {
                $middle = $usual[$r['subject']->getKey().'|'.$r['kind']] ?? null;

                if ($middle !== null && (Prices::isFar(PriceUnits::toMilli($r['low'], $r['unit']), $middle) || Prices::isFar(PriceUnits::toMilli($r['high'], $r['unit']), $middle))) {
                    $out[$r['row']] = PriceUnits::range($middle, $middle, $r['unit']);
                }
            }
        }

        return $out;
    }

    private static function word(string $typed, array $keys, string $words, string $also = ''): ?string
    {
        $typed = self::plain($typed);

        foreach ($keys as $key) {
            $known = [$key];

            foreach (['bn', 'en'] as $lang) {
                $known[] = self::plain((string) __('market_prices.'.$words.'.'.$key, [], $lang));

                if ($also !== '') {
                    $known[] = self::plain((string) __('market_prices.'.$words.'.'.$key.$also, [], $lang));
                }
            }

            if (in_array($typed, $known, true)) {
                return $key;
            }
        }

        return null;
    }

    private static function sum(string $typed): int
    {
        $number = (string) BanglaInput::number(str_replace('৳', '', $typed));

        // Excel writes 1250 as 1250.0 or 32.450000000000003.
        if (preg_match('/^\d{1,10}(\.\d+)?$/', $number) !== 1) {
            throw new PriceException('file_sum', ['value' => $typed]);
        }

        [$whole, $part] = array_pad(explode('.', $number), 2, '0');
        $paisa = strlen($part) <= 2 ? Money::toPaisa($whole.'.'.$part) : (int) round((float) $number * 100);

        if (strlen($part) > 2 && abs((float) $number * 100 - $paisa) > 0.0001) {
            throw new PriceException('file_sum', ['value' => $typed]);
        }

        return $paisa > 0 && $paisa <= Prices::MOST_PAISA ? $paisa : throw new PriceException('sum');
    }

    /** 23-12-2026, 23/12/2026, 2026-12-23, or the number Excel keeps for a day. */
    private static function day(string $typed): ?string
    {
        $typed = trim((string) BanglaInput::digits($typed));
        // "2026-12-23 00:00:00" out of a program.
        $typed = preg_replace('/[ T]\d{2}:\d{2}(:\d{2})?$/', '', $typed) ?? $typed;

        [$y, $m, $d] = match (true) {
            preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $typed, $p) === 1 => [$p[1], $p[2], $p[3]],
            preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $typed, $p) === 1 => [$p[3], $p[2], $p[1]],
            preg_match('/^[34]\d{4}(\.0+)?$|^5[0-9]\d{3}(\.0+)?$/', $typed) === 1 => explode('-', gmdate('Y-m-d', ((int) $typed - 25569) * 86400)),
            default => [0, 0, 0],
        };

        return checkdate((int) $m, (int) $d, max(1, (int) $y)) && (int) $y >= 2000 ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    private static function plain(string $word): string
    {
        return preg_replace('/[\s*]+/u', ' ', mb_strtolower(trim((string) BanglaInput::digits((string) BanglaInput::text($word))))) ?? $word;
    }
}
