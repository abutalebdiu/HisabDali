<?php

namespace App\Modules\Zakat\Support;

use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Zakat\Models\ZakatPayment;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** M13.19 A sheet as rows, for the finished page, the paper and Excel. No report of the registry: nothing else reads these figures. Added by hand (batch 26). */
final class Paper
{
    /** The groups in the order of the page. */
    private const ASSETS = ['money', 'metal', 'saving', 'stock', 'dues', 'sale', 'business', 'own', 'left'];

    private const DEBTS = ['now', 'later'];

    /**
     * Lines by group, only groups that have some; a typed line nobody filled in is left out when $filled.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groups(array $content, string $side, bool $filled = false): array
    {
        $out = [];

        foreach ($side === 'asset' ? self::ASSETS : self::DEBTS as $group) {
            $lines = array_values(array_filter($content['lines'] ?? [], fn (array $l) => $l['side'] === $side && $l['group'] === $group && (! $filled || (int) $l['paisa'] !== 0 || (int) $l['software'] !== 0)));

            if ($lines !== []) {
                $out[$group] = $lines;
            }
        }

        return $out;
    }

    /** The choices of a sheet in words. @return array<string, string> label => what was chosen */
    public static function choices(array $content, bool $personal): array
    {
        $out = [];

        foreach (ZakatSettings::choices((array) ($content['choices'] ?? [])) as $key => $value) {
            if ($key !== 'stock' || ! $personal) {
                $out[(string) __("zakat.choices.{$key}.label")] = (string) __("zakat.choices.{$key}.options.{$value}");
            }
        }

        return $out;
    }

    /** The prices somebody wrote, with their day. */
    public static function prices(array $content): string
    {
        $out = [];

        foreach ($content['prices'] ?? [] as $metal => $price) {
            $out[] = __(($price['carat'] ?? null) ? 'zakat.paper.price_carat' : 'zakat.paper.price', ['metal' => __('zakat.lines.'.$metal), 'price' => Money::show((int) $price['paisa']),
                'carat' => Display::number($price['carat'] ?? null), 'day' => Display::date(Carbon::parse($price['day']))]);
        }

        return (string) __('zakat.paper.prices', ['list' => implode('; ', $out)]);
    }

    /** "2.5%" of 250. */
    public static function percent(int $hundredths): string
    {
        return Display::number(rtrim(rtrim(number_format($hundredths / 100, 2, '.', ''), '0'), '.')).'%';
    }

    /** What stands above every sheet about the method. */
    public static function method(?array $checked): string
    {
        return $checked === null ? (string) __('zakat.method.unchecked') : (string) __('zakat.method.checked', ['name' => $checked['name'], 'day' => Display::date(Carbon::parse($checked['day']))]);
    }

    /** @param list<ZakatPayment> $payments */
    public static function excel(ZakatSheet $sheet, array $content, array $result, array $payments, string $whose, User $user): Response
    {
        $day = $sheet->on_day->toDateString();
        $sum = fn (?int $paisa) => $paisa === null ? '' : Money::toTaka($paisa);
        $row = fn (string $part, string $name, ?int $books, ?int $counted, string $note = '') => ['part' => $part, 'name' => $name, 'books' => $sum($books), 'counted' => $sum($counted), 'note' => $note];
        $rows = [];

        foreach (['asset', 'debt'] as $side) {
            foreach (self::groups($content, $side, true) as $group => $lines) {
                foreach ($lines as $l) {
                    $rows[] = $row(__('zakat.groups.'.$group), Lines::label($l), $l['software'] ?? (int) $l['paisa'], $l['used'] ? (int) $l['paisa'] : 0, implode(' ', array_filter([Lines::note($l), $l['why']])));
                }
            }
        }

        foreach (['assets', 'debts', 'net', 'nisab', 'due'] as $key) {
            $rows[] = $row(__('zakat.result.title'), __('zakat.result.'.$key), null, $result[$key]);
        }

        foreach ($payments as $p) {
            $p->stands() && $rows[] = $row(__('zakat.give.title'), Display::date($p->paid_on), null, $p->paisa(), $p->whom());
        }

        return ReportExport::excel([
            'business' => (object) ['name' => $whose], 'user' => $user, 'title' => (string) __('zakat.title'), 'period' => ReportPeriod::make('custom', $day, $day),
            'columns' => [
                ['key' => 'part', 'label' => __('zakat.paper.part')], ['key' => 'name', 'label' => __('zakat.paper.name')], ['key' => 'books', 'label' => __('zakat.paper.found'), 'money' => true],
                ['key' => 'counted', 'label' => __('zakat.paper.counted'), 'money' => true], ['key' => 'note', 'label' => __('zakat.paper.note')],
            ],
            'rows' => $rows, 'totals' => null, 'filters' => self::choices($content, $sheet->isPersonal()) + [(string) __('zakat.method.title') => self::method($content['checked'] ?? null)],
        ], 'zakat-'.$day.'.xlsx');
    }
}
