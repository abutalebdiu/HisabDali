<?php

namespace App\Modules\HomeTax\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\HomeTax\Models\HomeTaxSheet;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M52.06 The only writer of home_tax_sheets. In a sheet (all of it
 * encrypted), sums in paisa:
 *
 *   heads        id of a heading => line of the form the person chose
 *   places       thing of the book on the last day => line
 *   income,
 *   costs        line => ['paisa' => ?int, 'words' => ?string] in place of the book's sum
 *   things       [['id', 'line', 'name', 'paisa', 'ok' => seen in this year?]] what is in no book: land, a flat, ornaments ...
 *   last_wealth  net wealth on the last day of the year before
 *   words        a note for oneself
 *
 * Choices and things go on into the next year, when it is opened for the
 * first time: things as "still right?" until the person says so. Added by
 * hand (batch 32).
 */
final class TaxSheets
{
    public const PARTS = ['income', 'costs', 'wealth'];

    private const EMPTY = ['heads' => [], 'places' => [], 'income' => [], 'costs' => [], 'things' => [], 'last_wealth' => null, 'words' => null];

    public static function find(Business $business, int $year): ?HomeTaxSheet
    {
        return self::query($business)->whereDate('year_start', TaxForm::days($year)[0])->with('writer')->first();
    }

    /** @return array<int, HomeTaxSheet> year => */
    public static function all(Business $business): array
    {
        return self::query($business)->with('writer')->orderByDesc('year_start')->get()->keyBy(fn (HomeTaxSheet $s) => (int) $s->year_start->format('Y'))->all();
    }

    /** What was written for the year; for a year not opened yet, what the last one hands on. @return array<string, mixed> */
    public static function content(Business $business, int $year, ?HomeTaxSheet $sheet = null): array
    {
        $sheet ??= self::find($business, $year);

        return $sheet ? array_replace(self::EMPTY, $sheet->content()) : self::handedOn($business, $year);
    }

    /** @param array<string, mixed> $data one part of the form, as HomeTaxSheetRequest::content() gives it */
    public static function save(Business $business, int $year, string $part, array $data, User $user): HomeTaxSheet
    {
        return DB::transaction(function () use ($business, $year, $part, $data, $user) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $sheet = self::find($business, $year);
            $old = self::content($business, $year, $sheet);
            $new = match ($part) {
                'income', 'costs' => array_replace($old, [$part => self::typed($data['lines']), 'heads' => array_replace($old['heads'], $data['heads'])]),
                'wealth' => array_replace($old, ['places' => array_replace($old['places'], $data['places']), 'things' => self::things($old['things'], $data['things'], $data['new']), 'last_wealth' => $data['last_wealth'], 'words' => $data['words']]),
            };

            if (! $sheet) {
                $sheet = (new HomeTaxSheet)->forceFill(['business_id' => $business->getKey(), 'year_start' => TaxForm::days($year)[0], 'created_by' => $user->getKey()]);
            }
            $sheet->forceFill(['data' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'updated_by' => $user->getKey()])->save();
            Audit::record('home.personal.tax.saved', $sheet, summary: __('home_tax.audit.saved.'.$part, ['year' => TaxForm::name($year)], 'bn'), business: $business);

            return $sheet;
        });
    }

    public static function forget(Business $business, int $year): void
    {
        DB::transaction(function () use ($business, $year) {
            $sheet = self::query($business)->whereDate('year_start', TaxForm::days($year)[0])->lockForUpdate()->first();

            if ($sheet) {
                Audit::record('home.personal.tax.removed', $sheet, summary: __('home_tax.audit.removed', ['year' => TaxForm::name($year)], 'bn'), business: $business);
                $sheet->delete();
            }
        });
    }

    /** What there was at the end of the year before, by the list of that year; null when nobody made one. */
    public static function lastWealth(Business $business, int $year): ?int
    {
        $before = self::find($business, $year - 1);

        return $before ? TaxFigures::of($business, $year - 1, self::content($business, $year - 1, $before))['check']['there'] : null;
    }

    private static function query(Business $business): Builder
    {
        return HomeTaxSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** @return array<string, mixed> */
    private static function handedOn(Business $business, int $year): array
    {
        $before = self::query($business)->where('year_start', '<', TaxForm::days($year)[0])->orderByDesc('year_start')->first();

        if (! $before) {
            return self::EMPTY;
        }
        $was = array_replace(self::EMPTY, $before->content());

        return array_replace(self::EMPTY, [
            'heads' => $was['heads'], 'places' => $was['places'], 'things' => array_map(fn (array $t) => ['ok' => false] + $t, $was['things']),
            'last_wealth' => self::lastWealth($business, $year),
        ]);
    }

    /** Lines somebody left empty are not kept. @param array<string, array{paisa: ?int, words: ?string}> $lines */
    private static function typed(array $lines): array
    {
        return array_filter($lines, fn (array $l) => $l['paisa'] !== null || filled($l['words']));
    }

    /**
     * @param  list<array<string, mixed>>  $old
     * @param  array<string, array<string, mixed>>  $sent  id => line, name, paisa, ok, gone
     * @param  list<array<string, mixed>>  $new  id (the same when a form is sent again), line, name, paisa
     * @return list<array<string, mixed>>
     */
    private static function things(array $old, array $sent, array $new): array
    {
        $out = [];

        foreach ($old as $t) {
            $row = $sent[$t['id']] ?? null;

            if ($row === null) {
                $out[] = $t;
            } elseif (! $row['gone']) {
                $out[] = ['id' => $t['id'], 'line' => $row['line'], 'name' => $row['name'], 'paisa' => $row['paisa'],
                    // Whoever wrote another sum or name has looked at it.
                    'ok' => $t['ok'] || $row['ok'] || $row['paisa'] !== $t['paisa'] || $row['name'] !== $t['name']];
            }
        }

        foreach ($new as $row) {
            $id = (string) ($row['id'] ?? Str::uuid());

            if (in_array($id, array_column($out, 'id'), true)) {
                continue;
            }

            $out[] = ['id' => $id, 'line' => $row['line'], 'name' => $row['name'], 'paisa' => $row['paisa'], 'ok' => true];
        }

        return array_slice($out, 0, (int) TaxForm::get('things_max'));
    }
}
