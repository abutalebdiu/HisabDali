<?php

namespace App\Modules\PressEstimates\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressEstimates\Support\Estimator;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;

/**
 * M46.02 An estimate as the page sends it. Empty rows are left out. What may
 * be typed over and by whom is checked again by Estimates. Added by hand
 * (batch 28).
 */
class EstimateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['width', 'height', 'quantities.*', 'pages', 'spine', 'leaves', 'copies', 'gap', 'hours', 'design', 'carriage', 'profit', 'parts.*.front', 'parts.*.back', 'finishes.*.times', 'own.*.amount',
            'typed.parts.*.*', 'typed.q.*.price', 'typed.q.*.sheets.*', 'typed.q.*.impressions.*', 'typed.q.*.cost.*'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'customer_name', 'notes', 'own.*.name'];
    }

    public function rules(): array
    {
        $side = ['numeric', 'decimal:0,3', 'min:0.01', 'max:4000'];
        $money = [...FieldRules::moneyOrZero(), 'max:99999999.99'];
        $whole = fn (int $least, int $most) => ['nullable', ...FieldRules::count($least, $most)];

        return [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(PressEstimate::KINDS)],
            'name' => ['required', ...FieldRules::shortText(120)],
            'party_id' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'unit' => ['required', ...FieldRules::oneOf(['in', 'cm', 'mm'])],
            'preset' => ['nullable', ...FieldRules::oneOf(array_keys((array) PressSettings::get('presets')))],
            'width' => ['required_without:preset', 'nullable', ...$side],
            'height' => ['required_without:preset', 'nullable', ...$side],
            'quantities' => ['required', 'array', 'max:'.PressSettings::get('quantities')],
            'quantities.0' => ['required', ...FieldRules::count(1, (int) PressSettings::get('quantity_max'))],
            'quantities.*' => $whole(1, (int) PressSettings::get('quantity_max')),
            'pages' => ['required_if:kind,book', ...$whole(1, (int) PressSettings::get('pages_max'))],
            'has_cover' => ['nullable', 'boolean'],
            'spine' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:500'],
            'leaves' => ['required_if:kind,memo', ...$whole(1, (int) PressSettings::get('leaves_max'))],
            'copies' => $whole(1, (int) PressSettings::get('copies_max')),
            'parts' => ['required', 'array:main,cover'],
            'parts.main.paper_id' => ['required', 'uuid'],
            'parts.main.machine_id' => ['required', 'uuid'],
            'parts.cover.paper_id' => [$this->hasCover() ? 'required' : 'nullable', 'uuid'],
            'parts.cover.machine_id' => [$this->hasCover() ? 'required' : 'nullable', 'uuid'],
            'parts.*.front' => $whole(0, (int) PressSettings::get('colours_max')),
            'parts.*.back' => $whole(0, (int) PressSettings::get('colours_max')),
            'parts.*.own_paper' => ['nullable', 'boolean'],
            'gap' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:'.PressSettings::get('gap_max')],
            'finishes' => ['nullable', 'array', 'max:'.PressSettings::get('finish_rows')],
            'finishes.*.id' => ['nullable', 'uuid'],
            'finishes.*.times' => $whole(1, 1000),
            'hours' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000'],
            'design' => ['nullable', ...$money],
            'carriage' => ['nullable', ...$money],
            'own' => ['nullable', 'array', 'max:'.PressSettings::get('own_rows')],
            'own.*.name' => ['nullable', 'required_with:own.*.amount', ...FieldRules::shortText(80)],
            'own.*.amount' => ['nullable', 'required_with:own.*.name', ...$money],
            'profit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // For which answers and quantities the figures were shown that were written over.
            'typed_for' => ['nullable', 'string', 'size:32'],
            'typed_qty' => ['nullable', 'array', 'max:'.PressSettings::get('quantities')],
            'typed_qty.*' => ['nullable', 'integer'],
            'typed' => ['nullable', 'array:parts,q'],
            'typed.parts' => ['nullable', 'array:main,cover'],
            'typed.parts.*' => ['array:ups,cuts,plates,setup,waste'],
            'typed.parts.*.ups' => $whole(1, 5000),
            'typed.parts.*.cuts' => $whole(1, 64),
            'typed.parts.*.plates' => $whole(0, 5000),
            'typed.parts.*.setup' => $whole(0, 100000),
            'typed.parts.*.waste' => ['nullable', ...FieldRules::percent()],
            'typed.q' => ['nullable', 'array', 'max:'.PressSettings::get('quantities')],
            'typed.q.*' => ['array:price,sheets,impressions,cost'],
            'typed.q.*.price' => ['nullable', ...$money],
            'typed.q.*.sheets' => ['nullable', 'array:main,cover'],
            'typed.q.*.sheets.*' => $whole(1, 100000000),
            'typed.q.*.impressions' => ['nullable', 'array:main,cover'],
            'typed.q.*.impressions.*' => $whole(0, 1000000000),
            'typed.q.*.cost' => ['nullable', 'array', 'max:40'],
            'typed.q.*.cost.*' => ['nullable', ...$money],
        ];
    }

    /** Only "work it out": nothing is written. */
    public function looking(): bool
    {
        return $this->boolean('look');
    }

    private function hasCover(): bool
    {
        return $this->input('kind') === 'book' && $this->boolean('has_cover');
    }

    /** Were figures written by hand let go, because the size, the paper or the quantity is another one now? Known after details(). */
    public bool $letGo = false;

    /** As Estimator takes it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $x) => filled($x) ? Money::toPaisa((string) $x) : null;
        $kind = (string) $v['kind'];
        $size = ['width' => $v['width'] ?? null, 'height' => $v['height'] ?? null, 'unit' => $v['unit']];

        if (blank($size['width']) || blank($size['height'])) {
            $size = array_intersect_key((array) PressSettings::get('presets')[$v['preset']], $size);
        }

        $parts = [];

        foreach ($this->hasCover() ? ['main', 'cover'] : ['main'] as $key) {
            $p = $v['parts'][$key];
            $parts[$key] = ['paper_id' => $p['paper_id'], 'machine_id' => $p['machine_id'], 'front' => (int) ($p['front'] ?? 0), 'back' => (int) ($p['back'] ?? 0), 'own_paper' => (bool) ($p['own_paper'] ?? false)];
        }

        $data = $size + [
            'kind' => $kind, 'name' => (string) $v['name'], 'gap' => (string) ($v['gap'] ?? '0'), 'quantities' => $this->quantities(),
            'pages' => $kind === 'book' ? (int) $v['pages'] : null, 'spine' => $this->hasCover() ? ($v['spine'] ?? null) : null,
            'leaves' => $kind === 'memo' ? (int) $v['leaves'] : null, 'copies' => $kind === 'memo' ? (int) ($v['copies'] ?? 1) : null, 'parts' => $parts,
            'finishes' => array_values(array_map(fn (array $f) => ['id' => $f['id'], 'times' => (int) ($f['times'] ?? 1)], array_filter((array) ($v['finishes'] ?? []), fn ($f) => filled($f['id'] ?? null)))),
            'hours' => $v['hours'] ?? null, 'design_paisa' => $paisa($v['design'] ?? null), 'carriage_paisa' => $paisa($v['carriage'] ?? null),
            'own' => array_values(array_map(fn (array $o) => ['name' => $o['name'], 'paisa' => $paisa($o['amount'])], array_filter((array) ($v['own'] ?? []), fn ($o) => filled($o['name'] ?? null) && filled($o['amount'] ?? null)))),
            'profit_bp' => filled($v['profit'] ?? null) ? (int) round(100 * (float) $v['profit']) : null,
        ];
        $typed = $this->typed($v, array_keys($parts));

        if (filled($v['typed_for'] ?? null) && $v['typed_for'] !== Estimator::shape($data)) {
            $this->letGo = $this->letGo || $typed['parts'] !== [] || $typed['q'] !== [];
            $typed = ['parts' => [], 'q' => []];
        }

        return $data + ['typed' => $typed];
    }

    /** @return array{form_key: ?string, party_id: ?string, customer_name: ?string, mobile: ?string, notes: ?string} */
    public function about(): array
    {
        return array_replace(['form_key' => null, 'party_id' => null, 'customer_name' => null, 'mobile' => null, 'notes' => null], array_intersect_key($this->validated(), ['form_key' => 1, 'party_id' => 1, 'customer_name' => 1, 'mobile' => 1, 'notes' => 1]));
    }

    /** Without the empty boxes, in the order of the page. @return list<int> */
    private function quantities(): array
    {
        return array_values(array_map(intval(...), array_filter((array) $this->validated('quantities'), filled(...))));
    }

    /** What was written over a figure; empty boxes are not kept. @param array<string, mixed> $v @param list<string> $keys @return array<string, mixed> */
    private function typed(array $v, array $keys): array
    {
        $out = ['parts' => [], 'q' => []];
        $ints = fn (mixed $row) => array_map(intval(...), array_filter(array_intersect_key((array) $row, array_flip($keys)), filled(...)));

        foreach ($keys as $key) {
            $row = array_filter((array) ($v['typed']['parts'][$key] ?? []), filled(...));
            isset($row['waste']) && $row['waste_bp'] = (int) round(100 * (float) $row['waste']);
            unset($row['waste']);
            $row === [] || $out['parts'][$key] = array_map(intval(...), $row);
        }

        // The boxes stand under the quantity they were shown for, also when an empty one before it is gone.
        $n = 0;

        foreach ((array) $v['quantities'] as $i => $qty) {
            if (blank($qty)) {
                continue;
            }

            $row = (array) ($v['typed']['q'][$i] ?? []);
            $kept = array_filter(['sheets' => $ints($row['sheets'] ?? []), 'impressions' => $ints($row['impressions'] ?? []), 'cost' => array_map(fn ($x) => Money::toPaisa((string) $x), array_filter((array) ($row['cost'] ?? []), fn ($x, $k) => filled($x) && preg_match('/^[a-z]+(_[a-z0-9]+)?$/', (string) $k) === 1, ARRAY_FILTER_USE_BOTH))]);
            filled($row['price'] ?? null) && $kept['price'] = Money::toPaisa((string) $row['price']);

            if ($kept !== [] && filled($v['typed_qty'][$i] ?? null) && (int) $v['typed_qty'][$i] !== (int) $qty) {
                [$kept, $this->letGo] = [[], true];
            }

            $kept === [] || $out['q'][$n] = $kept;
            $n++;
        }

        return $out;
    }

    public function attributes(): array
    {
        $f = (array) __('press_estimates.fields');

        return $f + ['quantities.0' => $f['quantity'], 'quantities.*' => $f['quantity'], 'parts.main.paper_id' => $f['paper'], 'parts.main.machine_id' => $f['machine'], 'parts.cover.paper_id' => __('press_estimates.parts.cover').': '.$f['paper'], 'parts.cover.machine_id' => __('press_estimates.parts.cover').': '.$f['machine'],
            'parts.*.front' => $f['front'], 'parts.*.back' => $f['back'], 'finishes.*.times' => $f['times'], 'own.*.name' => $f['own_name'], 'own.*.amount' => $f['own_amount'], 'preset' => $f['width'],
            'typed.parts.*.ups' => __('press_estimates.figures.ups'), 'typed.parts.*.cuts' => __('press_estimates.figures.cuts'), 'typed.parts.*.plates' => __('press_estimates.figures.plates'), 'typed.parts.*.setup' => __('press_estimates.figures.setup'), 'typed.parts.*.waste' => __('press_estimates.figures.waste'),
            'typed.q.*.price' => __('press_estimates.figures.price'), 'typed.q.*.sheets.*' => __('press_estimates.figures.sheets'), 'typed.q.*.impressions.*' => __('press_estimates.figures.impressions'), 'typed.q.*.cost.*' => __('press_estimates.figures.cost')];
    }
}
