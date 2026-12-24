<?php

namespace App\Modules\ClubYear\Support;

use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\Committees\Support\Posts;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\YearClose\Support\YearCloseSettings;
use App\Support\Display;
use Illuminate\Support\Facades\Lang;

/**
 * M51.05 The figures of a year (YearFigures) as tables in words: one shape
 * for the page, the paper and the Excel files. A cell is a text, a sum in
 * paisa as ['m' => 12300], or null. Added by hand (batch 32).
 */
final class YearSections
{
    /** @param array<string, mixed> $f what YearFigures::read() gave, now or when the report was made final @param array<string, bool> $sees committee, meeting: may the reader see that part @param list<string> $named givers who agree to be named */
    private function __construct(private readonly array $f, private readonly array $sees, private readonly array $named) {}

    /**
     * Parts in the order of the paper; one without anything to tell is left out.
     *
     * @param  array<string, mixed>  $figures
     * @param  array<string, bool>  $sees
     * @param  list<string>  $named
     * @return array<string, array{title: string, note: ?string, head: list<string>, sums: list<int>, rows: list<list<mixed>>, bold: list<int>}> sums = columns with money or numbers, bold = rows that add up
     */
    public static function of(array $figures, array $sees = [], array $named = []): array
    {
        $self = new self($figures, $sees, $named);
        $out = [];

        foreach (['committee', 'members', 'meetings', 'income', 'expense', 'receipts', 'funds', 'works', 'grants', 'gave', 'things', 'sheet'] as $key) {
            $part = $self->{$key}();
            $part === null || $part['rows'] === [] || $out[$key] = $part;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function committee(): ?array
    {
        if (! ($this->sees['committee'] ?? true)) {
            return null;
        }

        $rows = [];

        foreach ((array) ($this->f['committees'] ?? []) as $c) {
            foreach ($c['seats'] as $seat) {
                $rows[] = [Posts::label($seat['post']), $seat['name'], $c['name']];
            }
        }

        return $this->part('committee', ['post', 'name', 'committee'], $rows);
    }

    private function members(): array
    {
        $m = $this->f['members'];

        return array_sum($m) === 0 ? $this->part('members', [], []) : $this->part('members', ['what', 'count'], array_map(fn (string $k) => [self::w('members.'.$k), Display::number($m[$k])], ['start', 'joined', 'left', 'end']), [1], [3]);
    }

    private function meetings(): ?array
    {
        $m = $this->f['meetings'] ?? null;

        if ($m === null || ! ($this->sees['meeting'] ?? true)) {
            return null;
        }

        $rows = array_map(fn (string $kind, int $n) => [(string) __('meetings.options.kind.'.$kind), Display::number($n)], array_keys($m['kinds']), $m['kinds']);

        return $this->part('meetings', ['what', 'count'], $rows === [] ? [] : [...$rows, [self::w('meetings.decided'), Display::number($m['decided'])]], [1]);
    }

    private function income(): array
    {
        return $this->heads('income');
    }

    /** With what is left of the year under it. */
    private function expense(): array
    {
        $part = $this->heads('expense');
        $sum = fn (string $side, string $key) => (int) array_sum(array_column($this->f['heads'][$side], $key));
        $part['rows'][] = [self::w('surplus'), ['m' => $sum('income', 'paisa') - $sum('expense', 'paisa')], ['m' => $sum('income', 'before') - $sum('expense', 'before')]];
        $part['bold'][] = count($part['rows']) - 1;

        return $this->f['heads']['income'] === [] && $this->f['heads']['expense'] === [] ? ['rows' => []] + $part : $part;
    }

    private function heads(string $side): array
    {
        $rows = array_map(fn (array $h) => [$this->head($h['code'], $side === 'income' ? 'in' : 'out', false), ['m' => $h['paisa']], ['m' => $h['before']]], $this->f['heads'][$side]);

        return $this->part($side, ['head', 'this_year', 'year_before'], $rows === [] ? [] : [...$rows, [self::w('total'), ['m' => array_sum(array_column($this->f['heads'][$side], 'paisa'))], ['m' => array_sum(array_column($this->f['heads'][$side], 'before'))]]], [1, 2], [count($rows)]);
    }

    /** What was there, came, went and is there: by account at both ends, by heading between them. */
    private function receipts(): array
    {
        $rows = $bold = [];
        $add = function (string $title, array $lines, string $total) use (&$rows, &$bold) {
            $rows[] = [$title, null];
            $bold[] = count($rows) - 1;
            array_push($rows, ...$lines);
            $rows[] = [$total, ['m' => array_sum(array_map(fn (array $l) => $l[1]['m'], $lines))]];
            $bold[] = count($rows) - 1;
        };
        $accounts = fn (string $key) => array_values(array_filter(array_map(fn (array $a) => [$this->head($a['code'], 'in', false), ['m' => $a[$key]]], $this->f['accounts']), fn (array $l) => $l[1]['m'] !== 0));
        $heads = fn (string $side) => array_map(fn (array $h) => [$this->head($h['code'], $side, true), ['m' => $h['paisa']]], $this->f['receipts'][$side]);

        if ($this->f['accounts'] === []) {
            return $this->part('receipts', ['what', 'sum'], [], [1]);
        }

        $add(self::w('receipts.opening'), $accounts('opening'), self::w('receipts.opening_total'));
        $add(self::w('receipts.in'), $heads('in'), self::w('receipts.in_total'));
        $add(self::w('receipts.out'), $heads('out'), self::w('receipts.out_total'));
        $add(self::w('receipts.closing'), $accounts('closing'), self::w('receipts.closing_total'));

        return $this->part('receipts', ['what', 'sum'], $rows, [1], $bold);
    }

    private function funds(): array
    {
        $rows = $this->f['funds'];
        $keys = ['opening', 'in_total', 'out_total', 'moved_in', 'moved_out', 'closing'];

        return $this->part('funds', ['fund', ...$keys], count($rows) < 2 ? [] : [...array_map(fn (array $r) => [$r['name'] ?? (string) __('funds.general'), ...array_map(fn (string $k) => ['m' => $r[$k]], $keys)], $rows),
            [(string) __('funds.report.whole'), ...array_map(fn (string $k) => ['m' => (int) array_sum(array_column($rows, $k))], $keys)]], range(1, 6), [count($rows)]);
    }

    private function works(): array
    {
        $rows = $this->f['works'];

        // Only the row "on no project" tells nothing here.
        return $this->part('works', ['work', 'budget', 'given', 'spent'], array_filter(array_column($rows, 'name')) === [] ? [] : array_map(fn (array $r) => [$r['name'] ?? (string) __('community_works.types.club_program.no_work'), $r['budget'] === null ? null : ['m' => $r['budget']], ['m' => $r['given']], ['m' => $r['spent']]], $rows), [1, 2, 3]);
    }

    private function grants(): array
    {
        $sum = fn (?int $paisa) => $paisa === null ? null : ['m' => $paisa];

        return $this->part('grants', ['grant', 'promised', 'came_year', 'came', 'spent', 'left'], array_map(fn (array $g) => [$g['name'], ...array_map(fn (string $k) => $sum($g[$k]), ['promised', 'came_year', 'came', 'spent', 'left'])], $this->f['grants']), range(1, 5));
    }

    /** In all by kind; names only of those who agreed. */
    private function gave(): array
    {
        $gave = array_filter($this->f['gave']);
        $rows = array_map(fn (string $kind) => [self::w('gave.'.$kind), ['m' => $gave[$kind]]], array_values(array_intersect(array_keys(ClubGift::ACCOUNTS), array_keys($gave))));
        $part = $this->part('gave', ['what', 'sum'], $rows === [] ? [] : [...$rows, [self::w('total'), ['m' => array_sum($gave)]]], [1], [count($rows)]);

        return $this->named === [] ? $part : ['note' => self::w('named', ['names' => implode(', ', $this->named)])] + $part;
    }

    private function things(): array
    {
        return $this->part('things', ['day', 'thing', 'much'], array_map(fn (array $t) => [Fmt::date($t['day']), $t['what'], $t['much']], (array) ($this->f['things'] ?? [])));
    }

    private function sheet(): array
    {
        $rows = $bold = [];

        foreach (['money', 'asset', 'liability', 'equity'] as $group) {
            if (($lines = $this->f['sheet']['groups'][$group] ?? []) !== []) {
                $rows[] = [self::w('sheet.'.$group), null];
                $bold[] = count($rows) - 1;

                foreach ($lines as $l) {
                    $rows[] = [$this->head($l['code'], 'in', false), ['m' => $l['paisa']]];
                }
            }

            if ($rows !== [] && in_array($group, ['asset', 'equity'], true)) {
                $rows[] = [self::w($group === 'asset' ? 'sheet.has' : 'sheet.from'), ['m' => $this->f['sheet'][$group === 'asset' ? 'debit' : 'credit']]];
                $bold[] = count($rows) - 1;
            }
        }

        return $this->part('sheet', ['what', 'sum'], $rows, [1], $bold);
    }

    // ---------------------------------------------------------------- words

    /** The name of an account in the language of the reader; in a list of money that came or went, the everyday words of the funds. */
    private function head(string $code, string $side, bool $everyday): string
    {
        if ($code === 'pay') {
            return (string) __('funds.report.pay');
        }

        // For an organisation what is its own is nobody's capital.
        if ($code === (string) YearCloseSettings::get('capital_account')) {
            return self::w('own_fund');
        }

        if ($everyday && Lang::has($key = 'funds.report.heads.'.$code.'.'.$side)) {
            return (string) __($key);
        }

        [$bn, $en] = $this->f['names']['c'.$code] ?? [$code, $code];

        return app()->getLocale() === 'en' ? ($en ?: $bn) : ($bn ?: $en);
    }

    /** @param list<string> $head @param list<list<mixed>> $rows @param list<int> $sums @param list<int> $bold @return array<string, mixed> */
    private function part(string $key, array $head, array $rows, array $sums = [], array $bold = []): array
    {
        $note = 'club_years.notes.'.$key;

        return ['title' => self::w('parts.'.$key), 'note' => Lang::has($note) ? (string) __($note) : null, 'head' => array_map(fn (string $k) => self::w('columns.'.$k), $head), 'sums' => $sums, 'rows' => array_values($rows), 'bold' => $rows === [] ? [] : $bold];
    }

    /** @param array<string, string> $values */
    private static function w(string $key, array $values = []): string
    {
        return (string) __('club_years.'.$key, $values);
    }
}
