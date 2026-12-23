<?php

namespace App\Modules\PressEstimates\Support;

use App\Models\Business;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\PressWords;
use App\Modules\PressRates\Support\Rates;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;

/** M46.02 What the page of an estimate shows and starts with. Reads only. Added by hand (batch 28). */
final class EstimateForm
{
    /** Lists to choose from; what an old estimate uses stays in them also when it is out of use. @return array<string, mixed> */
    public static function lists(Business $business, ?PressEstimate $row = null): array
    {
        $used = $row === null ? [] : [...array_keys((array) ($row->rates['papers'] ?? [])), ...array_keys((array) ($row->rates['machines'] ?? [])), ...array_keys((array) ($row->rates['finishes'] ?? []))];
        $options = fn (string $list) => Rates::of($business, $list, true)->filter(fn (Model $r) => $r->active || in_array((string) $r->getKey(), $used, true))->mapWithKeys(fn (Model $r) => [(string) $r->getKey() => $r->label()])->all();

        return ['papers' => $options('papers'), 'machines' => $options('machines'), 'finishes' => $options('finishes')];
    }

    /** A new one of a kind: the usual colours, the gap of the settings; no figure that costs something. @return array<string, mixed> */
    public static function fresh(Business $business, string $kind): array
    {
        $both = in_array($kind, ['book', 'leaflet'], true);

        return ['kind' => $kind, 'unit' => 'in', 'gap' => PressSettings::of($business)['gap'], 'has_cover' => $kind === 'book', 'copies' => 1,
            'parts' => ['main' => ['front' => $kind === 'book' || $kind === 'memo' ? 1 : 4, 'back' => $kind === 'book' ? 1 : ($both ? 4 : 0)], 'cover' => ['front' => 4, 'back' => 0]]];
    }

    /** An estimate as the boxes of its page. @param bool $cost with the sums only some may see @return array<string, mixed> */
    public static function of(PressEstimate $row, bool $cost, bool $typed = true): array
    {
        $d = (array) $row->data;
        $bp = fn (?int $n) => $n === null ? null : PressWords::plain(number_format($n / 100, 2, '.', ''));
        $out = array_intersect_key($d, array_flip(['kind', 'name', 'unit', 'width', 'height', 'quantities', 'pages', 'spine', 'leaves', 'copies', 'gap', 'parts', 'finishes', 'hours'])) + [
            'has_cover' => isset($d['parts']['cover']), 'design' => PressWords::box($d['design_paisa'] ?? null), 'carriage' => PressWords::box($d['carriage_paisa'] ?? null),
            'own' => array_map(fn (array $o) => ['name' => $o['name'], 'amount' => PressWords::box($o['paisa'])], (array) ($d['own'] ?? [])),
            'profit' => $cost ? $bp($d['profit_bp'] ?? null) : null, 'party_id' => $row->party_id, 'customer_name' => $row->party_id === null ? $row->customer_name : null, 'mobile' => $row->party_id === null ? $row->mobile : null, 'notes' => $row->notes,
        ];

        return $typed ? $out + ['typed' => self::boxes((array) ($d['typed'] ?? []), $cost)] : $out;
    }

    /** What was written over the figures, as the boxes of the page. @param array<string, mixed> $typed as Estimator takes it @return array<string, mixed> */
    public static function boxes(array $typed, bool $cost): array
    {
        $out = [];

        foreach ((array) ($typed['parts'] ?? []) as $key => $part) {
            $out['parts'][$key] = array_diff_key($part, ['waste_bp' => 1]) + (isset($part['waste_bp']) ? ['waste' => PressWords::plain(number_format($part['waste_bp'] / 100, 2, '.', ''))] : []);
        }

        foreach ((array) ($typed['q'] ?? []) as $n => $q) {
            $out['q'][$n] = array_intersect_key($q, ['sheets' => 1, 'impressions' => 1]) + ($cost ? ['cost' => array_map(PressWords::box(...), (array) ($q['cost'] ?? [])), 'price' => PressWords::box($q['price'] ?? null)] : []);
        }

        return $out;
    }

    /** What is missing, in words, with the page to write it for who may. @param list<array{key: string, id: ?string, name: ?string}> $missing @return list<array{text: string, url: ?string}> */
    public static function missing(array $missing): array
    {
        $may = Access::allows('service.press.rate.manage');

        return array_map(fn (array $m) => [
            'text' => (string) __('press_estimates.missing.'.$m['key'], ['name' => (string) $m['name']]),
            'url' => ! $may ? null : match ($m['key']) {
                'paper' => route('panel.press_papers.edit', $m['id']),
                'finish' => route('panel.press_finishes.edit', $m['id']),
                'labour_job', 'labour_hour', 'profit' => route('panel.press_rates.settings'),
                default => route('panel.press_machines.edit', $m['id']),
            },
        ], $missing);
    }

    /** "কাগজ", "প্লেট, মলাট", the own words of a line. @param array<string, mixed> $line one of result.options.*.costs */
    public static function lineName(array $line, bool $manyParts): string
    {
        [$what, $of] = array_pad(explode('_', $line['key'], 2), 2, null);

        return match (true) {
            in_array($what, ['finish', 'own'], true) => (string) $line['name'],
            $manyParts && in_array($of, ['main', 'cover'], true) => __('press_estimates.lines.'.$what).', '.__('press_estimates.parts.'.$of),
            default => (string) __('press_estimates.lines.'.$what),
        };
    }

    /** "০.৩১ রিম" */
    public static function reams(?int $sheets): string
    {
        return $sheets === null ? '' : (string) __('press_estimates.reams', ['n' => Display::digits(PressWords::plain(number_format($sheets / (int) PressSettings::get('ream'), 2, '.', '')))]);
    }
}
