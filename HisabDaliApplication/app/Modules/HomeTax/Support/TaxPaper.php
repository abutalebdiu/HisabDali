<?php

namespace App\Modules\HomeTax\Support;

use App\Models\Business;
use App\Modules\DataExports\Support\XlsxWriter;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M52.06 The lists of a year as an Excel file with a sheet for each, and every entry behind the lines. Added by hand (batch 32). */
final class TaxPaper
{
    /** What stands on every page, paper and file about these lists. @return list<string> */
    public static function notes(): array
    {
        return [(string) __('home_tax.notes.help'), (string) __('home_tax.notes.form'), (string) __('home_tax.notes.who')];
    }

    /** The entries of each side sorted by the line of their heading. @param list<array<string, mixed>> $entries @return array{income: list<array<string, mixed>>, costs: list<array<string, mixed>>} each entry with 'line' */
    public static function behind(array $f, array $entries): array
    {
        $out = ['income' => [], 'costs' => []];
        $line = [];

        foreach (['income', 'costs'] as $side) {
            foreach ($f[$side] as $key => $l) {
                foreach ($l['heads'] as $h) {
                    $line[$h['id']] = (string) $key;
                }
            }
        }

        foreach ($entries as $e) {
            $out[$e['side']][] = $e + ['line' => $line[$e['account']] ?? TaxForm::head($e['side'], $e['code'])];
        }

        foreach ($out as $side => $rows) {
            $order = array_flip(array_map(strval(...), array_keys($f[$side])));
            usort($rows, fn (array $a, array $b) => [$order[$a['line']], $a['code'], $a['day']] <=> [$order[$b['line']], $b['code'], $b['day']]);
            $out[$side] = $rows;
        }

        return $out;
    }

    /** "3 কৃষি আয়" */
    public static function line(string $side, string|int $key): string
    {
        return trim(self::number((string) $key).' '.__('home_tax.'.$side.'_lines.'.$key));
    }

    /** The number a line has on the form: 1 to 10, 8(f)(ii) as "8.f.ii"; nothing for what has none. */
    public static function number(string $key): string
    {
        return Display::number(((array) __('home_tax.numbers'))[$key] ?? (ctype_digit($key) ? $key : ''));
    }

    public static function excel(Business $business, int $year, array $f, array $content): Response
    {
        $sum = fn (?int $paisa) => $paisa === null ? null : XlsxWriter::money(Money::toTaka($paisa));
        $t = fn (string $key) => (string) __('home_tax.'.$key);
        $x = new XlsxWriter(fn (int $n) => ' ('.$n.')');

        $x->sheet($t('paper.summary'), [(string) $business->name, '']);
        $x->line([$t('title').', '.$t('year').' '.TaxForm::name($year), TaxForm::span($year)]);
        foreach (self::notes() as $note) {
            $x->line([$note]);
        }
        $f['running'] && $x->line([__('home_tax.running', ['day' => Display::date(CarbonImmutable::parse($f['until']))])]);
        $x->line([]);
        foreach (['income_total' => $f['income_total'], 'costs_total' => $f['costs_total'], 'assets_total' => $f['assets_total'], 'debts_total' => $f['debts_total'], 'net' => $f['check']['there']] as $key => $paisa) {
            $x->row([$t('sums.'.$key), $sum($paisa)]);
        }
        $x->line([]);
        foreach (['last', 'sources', 'lived', 'out', 'papers', 'there', 'difference'] as $key) {
            $x->row([$t('check.'.$key), $sum($f['check'][$key])]);
        }

        foreach (['income', 'costs'] as $side) {
            $x->sheet($t('parts.'.$side), [$t('paper.line'), $t('paper.heads'), $t('paper.book'), $t('paper.typed'), $t('paper.counted'), $t('fields.words')]);
            foreach ($f[$side] as $key => $l) {
                $x->row([self::line($side, $key), implode(', ', array_column($l['heads'], 'name')), $sum($l['book']), $sum($l['typed']), $sum($l['counted']), $l['words']]);
            }
        }

        $x->sheet($t('parts.wealth'), [$t('paper.line'), $t('fields.name'), $t('paper.from'), $t('paper.counted')]);
        foreach (['assets', 'debts'] as $side) {
            foreach ($f[$side] as $key => $l) {
                foreach ($l['items'] as $i) {
                    $x->row([self::line('wealth', $key), $i['name'], $t('paper.of_book'), $sum($i['paisa'])]);
                }
                foreach ($l['things'] as $i) {
                    $x->row([self::line('wealth', $key), $i['name'], $t($i['ok'] ? 'paper.of_me' : 'paper.unseen'), $sum($i['paisa'])]);
                }
            }
        }

        $entries = Entries::of((string) $business->getKey(), $f['from'], $f['to']);
        foreach (self::behind($f, $entries) as $side => $rows) {
            $x->sheet($t('paper.entries_'.$side), [$t('paper.line'), $t('paper.head'), $t('paper.day'), $t('paper.number'), $t('fields.words'), $t('fields.taka')]);
            foreach ($rows as $e) {
                $x->row([self::line($side, $e['line']), $e['name'], $e['day'], $e['number'], $e['words'], $sum($e['paisa'])]);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'hdt');
        $x->save($path);
        $body = (string) file_get_contents($path);
        @unlink($path);

        return response($body, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="tax-lists-'.$year.'-'.substr((string) ($year + 1), -2).'.xlsx"', 'Cache-Control' => 'no-store, private']);
    }
}
