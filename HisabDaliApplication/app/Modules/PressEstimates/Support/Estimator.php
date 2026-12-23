<?php

namespace App\Modules\PressEstimates\Support;

use App\Models\Business;
use App\Modules\PressRates\Models\PressFinish;
use App\Modules\PressRates\Models\PressMachine;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressItems;
use App\Modules\PressRates\Support\PressMath;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\Quotations\Support\Bridges;
use App\Support\Display;
use Illuminate\Support\Str;

/**
 * M46.02 From the answers of the page and the rates to sheets, plates,
 * impressions, cost and price, for each quantity. Writes nothing.
 *
 * Whatever a person typed over a figure ("typed") counts, and is marked. A
 * rate nobody has written is never taken as 0: the line stays empty, it is
 * named under "missing" and there is no price until it is written or the
 * figure is typed. Added by hand (batch 28).
 *
 * The answers ("data", as EstimateRequest::details()):
 *  kind, name, unit (in, cm, mm), width, height, gap (inches), quantities (1 to 3), pages and spine (book), leaves and copies (memo);
 *  parts: main and for a book cover: paper_id, machine_id, front, back, own_paper (the customer brings it);
 *  finishes: list of id, times; hours; design_paisa; carriage_paisa; own: list of name, paisa; profit_bp (null = that of the settings);
 *  typed: parts.<part>.{ups, cuts, plates, setup, waste_bp}; q.<n>.sheets.<part>, .impressions.<part>, .cost.<line>, .price.
 */
final class Estimator
{
    /** Sums above this are a slip of the pen (paisa). */
    private const MOST = 100000000000000;

    /**
     * @param  array<string, mixed>  $data
     * @return array{rates: array<string, mixed>, result: array<string, mixed>}
     *
     * @throws PressException
     */
    public static function work(Business $business, array $data): array
    {
        $rates = self::rates($business, $data);
        $result = self::figures($data, $rates);

        // The VAT line of a quotation, worked out as the quotation does.
        if (Bridges::vatEnabled($business)) {
            $item = (string) PressItems::work($business)->getKey();

            foreach ($result['options'] as &$option) {
                $option['vat'] = $option['price'] === null ? 0 : Bridges::lineVat($business, $item, $option['price'], PressSettings::today())['vat_paisa'];
            }
        }

        return ['rates' => $rates, 'result' => $result];
    }

    /**
     * The rates of today that this estimate needs, as they are kept with it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws PressException paper, machine, finish
     */
    public static function rates(Business $business, array $data): array
    {
        $find = fn (string $class, mixed $id) => Str::isUuid($id) ? $class::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) : null;
        $out = ['papers' => [], 'machines' => [], 'finishes' => [], 'set' => array_diff_key(PressSettings::of($business), ['item_id' => 1, 'day_notice' => 1])];

        foreach ((array) ($data['parts'] ?? []) as $key => $part) {
            $paper = $find(PressPaper::class, $part['paper_id'] ?? null) ?? throw new PressException('paper', [], "parts.$key.paper_id");
            $machine = $find(PressMachine::class, $part['machine_id'] ?? null) ?? throw new PressException('machine', [], "parts.$key.machine_id");
            $out['papers'][(string) $paper->getKey()] = ['name' => $paper->label(), 'short' => $paper->name.($paper->gsm ? ' '.__('press_rates.gsm', ['n' => Display::number($paper->gsm)]) : '')] + $paper->only(['width', 'height', 'price_per', 'price_paisa']);
            $out['machines'][(string) $machine->getKey()] = $machine->only(['name', 'max_width', 'max_height', 'min_width', 'min_height', 'colours', 'plate_paisa', 'run_paisa', 'ink_paisa', 'setup_sheets', 'waste_bp']);
        }

        foreach ((array) ($data['finishes'] ?? []) as $i => $row) {
            $finish = $find(PressFinish::class, $row['id'] ?? null) ?? throw new PressException('finish', [], "finishes.$i.id");
            $out['finishes'][(string) $finish->getKey()] = $finish->only(['name', 'basis', 'price_paisa']);
        }

        return $out;
    }

    /**
     * Pure: the same answers and rates give the same figures.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rates
     * @return array{shape: string, parts: array<string, array<string, mixed>>, options: list<array<string, mixed>>, missing: list<array{key: string, id: ?string, name: ?string}>, ok: bool}
     *
     * @throws PressException
     */
    public static function figures(array $data, array $rates): array
    {
        $missing = [];
        $miss = function (string $key, ?string $id = null, ?string $name = null) use (&$missing) {
            $missing[$key.$id] = ['key' => $key, 'id' => $id, 'name' => $name];

            return null;
        };
        $quantities = array_values(array_filter(array_map(intval(...), (array) ($data['quantities'] ?? [])), fn (int $q) => $q > 0));
        $quantities === [] && throw new PressException('quantity', [], 'quantities.0');
        $parts = self::parts($data, $rates);
        $options = [];

        foreach ($quantities as $n => $qty) {
            $typed = (array) ($data['typed']['q'][$n] ?? []);
            $costs = [];
            $sheets = [];
            // One line of the cost: what somebody typed, else what was worked out, else what is missing is named.
            $line = function (string $key, ?int $auto, ?string $name, ?callable $say = null) use (&$costs, $typed) {
                $own = $typed['cost'][$key] ?? null;
                $own === null && $auto === null && $say !== null && $say();
                $costs[] = ['key' => $key, 'name' => $name, 'auto' => $auto, 'paisa' => $own ?? $auto, 'typed' => $own !== null];
            };

            foreach ($parts as $key => $part) {
                $paper = $rates['papers'][$part['paper_id']];
                $machine = $rates['machines'][$part['machine_id']];
                $of = self::sheetsOf($part, $qty * $part['per'], $typed['sheets'][$key] ?? null, $typed['impressions'][$key] ?? null);

                if ($of['full'] === null) {
                    $part['setup'] === null && $miss('setup', $part['machine_id'], $machine['name']);
                    $part['waste_bp'] === null && $miss('waste', $part['machine_id'], $machine['name']);
                }

                $sheets[$key] = $of;
                $colours = $part['front'] + $part['back'];
                $run = $of['impressions'] === null ? null : (($rates['set']['full_thousand'] ?? false) ? 1000 * PressMath::up($of['impressions'], 1000) : $of['impressions']);
                $line('paper_'.$key, $part['own_paper'] ? 0 : self::sum($of['full'], $paper['price_paisa'], $paper['price_per'] === 'ream' ? (int) PressSettings::get('ream') : 1), $paper['name'], fn () => $paper['price_paisa'] === null ? $miss('paper', $part['paper_id'], $paper['name']) : null);
                $line('plate_'.$key, self::sum($part['plates'], $machine['plate_paisa'], 1), $machine['name'], fn () => $miss('plate', $part['machine_id'], $machine['name']));
                $line('run_'.$key, self::sum($run, $machine['run_paisa'], 1000), $machine['name'], fn () => $machine['run_paisa'] === null ? $miss('run', $part['machine_id'], $machine['name']) : null);
                $line('ink_'.$key, self::sum($of['all'] === null ? null : $of['all'] * $colours, $machine['ink_paisa'], 1000), $machine['name'], fn () => $machine['ink_paisa'] === null ? $miss('ink', $part['machine_id'], $machine['name']) : null);
            }

            foreach (array_values((array) ($data['finishes'] ?? [])) as $i => $row) {
                $finish = $rates['finishes'][$row['id']];
                [$count, $per] = self::finishCount($finish['basis'], $qty, max(1, (int) ($row['times'] ?? 1)), $parts);
                $line('finish_'.$i, self::sum($count, $finish['price_paisa'], $per), $finish['name'], fn () => $miss('finish', (string) $row['id'], $finish['name']));
            }

            self::labour($data, $rates['set'], $line, $miss);
            ($data['design_paisa'] ?? null) !== null && $line('design', (int) $data['design_paisa'], null);
            ($data['carriage_paisa'] ?? null) !== null && $line('carriage', (int) $data['carriage_paisa'], null);

            foreach (array_values((array) ($data['own'] ?? [])) as $i => $row) {
                $line('own_'.$i, (int) $row['paisa'], (string) $row['name']);
            }

            $options[] = ['qty' => $qty, 'sheets' => $sheets, 'costs' => $costs] + self::priceOf($data, $rates['set'], $costs, $qty, isset($typed['price']) ? (int) $typed['price'] : null, $miss);
        }

        return ['shape' => self::shape($data), 'parts' => $parts, 'options' => $options, 'missing' => array_values($missing), 'ok' => ! in_array(null, array_column($options, 'price'), true)];
    }

    /** The answers that shape sheets and plates, in one word: figures written by hand belong to them and to no others. @param array<string, mixed> $data */
    public static function shape(array $data): string
    {
        $mil = fn (string $key, string $unit) => PressMath::mil($data[$key] ?? null, $unit);
        $unit = (string) ($data['unit'] ?? 'in');
        $parts = array_map(fn (array $p) => [(string) $p['paper_id'], (string) $p['machine_id'], (int) $p['front'], (int) $p['back']], (array) ($data['parts'] ?? []));
        ksort($parts);

        return md5((string) json_encode([$data['kind'] ?? null, $mil('width', $unit), $mil('height', $unit), $mil('spine', $unit), $mil('gap', 'in'), (int) ($data['pages'] ?? 0), (int) ($data['leaves'] ?? 0), (int) ($data['copies'] ?? 0), $parts]));
    }

    /** What stands on a sheet for each part: the same for every quantity. @return array<string, array<string, mixed>> */
    private static function parts(array $data, array $rates): array
    {
        $unit = (string) ($data['unit'] ?? 'in');
        [$w, $h] = [PressMath::mil($data['width'] ?? null, $unit), PressMath::mil($data['height'] ?? null, $unit)];
        ($w <= 0 || $h <= 0) && throw new PressException('size', [], 'width');
        $gap = PressMath::mil($data['gap'] ?? '0');
        $kind = (string) ($data['kind'] ?? 'other');
        [$pages, $leaves] = [(int) ($data['pages'] ?? 0), (int) ($data['leaves'] ?? 0)];
        $kind === 'book' && $pages < 1 && throw new PressException('pages', [], 'pages');
        $kind === 'memo' && $leaves < 1 && throw new PressException('leaves', [], 'leaves');
        $out = [];

        foreach ((array) ($data['parts'] ?? []) as $key => $part) {
            [$pw, $ph] = $key === 'cover' ? [2 * $w + PressMath::mil($data['spine'] ?? null, $unit), $h] : [$w, $h];
            // Leaves in one finished thing, and how many of them are printed differently.
            [$per, $designs] = match (true) {
                $key === 'cover' => [1, 1],
                $kind === 'book' => [PressMath::leaves($pages), PressMath::leaves($pages)],
                $kind === 'memo' => [$leaves * max(1, (int) ($data['copies'] ?? 1)), 1],
                default => [1, 1],
            };
            $paper = $rates['papers'][$part['paper_id']];
            $machine = $rates['machines'][$part['machine_id']];
            [$front, $back] = [(int) $part['front'], (int) $part['back']];
            $front + $back < 1 && throw new PressException('colours', [], "parts.$key.front");
            $typed = array_map(intval(...), array_filter((array) ($data['typed']['parts'][$key] ?? []), fn ($v) => $v !== null));
            [$sw, $sh] = [PressMath::mil($paper['width']), PressMath::mil($paper['height'])];
            $layout = isset($typed['cuts'])
                ? PressMath::cut($sw, $sh, $typed['cuts'], $pw, $ph, $gap)
                : PressMath::layout($sw, $sh, $pw, $ph, $gap, PressMath::mil($machine['max_width']), PressMath::mil($machine['max_height']), PressMath::mil($machine['min_width']), PressMath::mil($machine['min_height']), (int) PressSettings::get('cuts_max'));
            $ups = $typed['ups'] ?? $layout['ups'] ?? 0;
            $ups < 1 && throw new PressException('too_big', ['paper' => $paper['name'], 'machine' => $machine['name']], "parts.$key.machine_id");
            $forms = PressMath::forms($designs, $ups);
            $cuts = $typed['cuts'] ?? $layout['cuts'] ?? 1;

            $out[$key] = [
                'paper_id' => $part['paper_id'], 'machine_id' => $part['machine_id'], 'own_paper' => (bool) ($part['own_paper'] ?? false), 'front' => $front, 'back' => $back,
                'w' => $pw, 'h' => $ph, 'per' => $per, 'ups' => $ups, 'cuts' => $cuts, 'sheet_w' => $layout['w'] ?? $sw, 'sheet_h' => $layout['h'] ?? $sh, 'across' => $layout['across'] ?? null, 'down' => $layout['down'] ?? null, 'turned' => $layout['turned'] ?? false,
                'forms' => $forms, 'plates' => $typed['plates'] ?? $forms * ($front + $back), 'passes' => PressMath::passes($front, $back, (int) $machine['colours']),
                'setup' => $typed['setup'] ?? $machine['setup_sheets'], 'waste_bp' => $typed['waste_bp'] ?? $machine['waste_bp'],
                'auto' => ['ups' => $layout['ups'] ?? null, 'cuts' => isset($typed['cuts']) ? null : ($layout['cuts'] ?? null), 'plates' => $forms * ($front + $back), 'setup' => $machine['setup_sheets'], 'waste_bp' => $machine['waste_bp']],
                'typed' => array_keys($typed),
            ];
        }

        $out === [] && throw new PressException('paper', [], 'parts.main.paper_id');

        return $out;
    }

    /** Sheets of one part for one quantity; null while waste is not known and nothing is typed. @return array<string, mixed> */
    private static function sheetsOf(array $part, int $pieces, ?int $full, ?int $impressions): array
    {
        $known = $part['setup'] !== null && $part['waste_bp'] !== null;
        $of = $known ? PressMath::sheets($pieces, $part['ups'], $part['forms'], $part['setup'], $part['waste_bp']) : ['net' => PressMath::up($pieces, $part['ups']), 'waste' => null, 'all' => null];
        $autoFull = $of['all'] === null ? null : PressMath::up($of['all'], $part['cuts']);

        if ($full !== null) {
            $of['all'] = $full * $part['cuts'];
            $of['waste'] = max(0, $of['all'] - $of['net']);
        }

        $autoRuns = $of['all'] === null ? null : $of['all'] * $part['passes'];

        return $of + ['pieces' => $pieces, 'full' => $full ?? $autoFull, 'full_auto' => $autoFull, 'full_typed' => $full !== null, 'impressions' => $impressions ?? $autoRuns, 'impressions_auto' => $autoRuns, 'impressions_typed' => $impressions !== null];
    }

    /** How much of a work after the printing there is, and for how many its rate stands. @param array<string, array<string, mixed>> $parts @return array{0: int, 1: int} */
    private static function finishCount(string $basis, int $qty, int $times, array $parts): array
    {
        // Of a book with a cover the cover is laminated, not the inside.
        $part = $parts['cover'] ?? $parts['main'];
        $basis === 'sqin' && (float) $part['w'] * $part['h'] / 10000 * $qty * $part['per'] * $times > 9.0e15 && throw new PressException('too_large', [], 'quantities.0');

        return match ($basis) {
            // Hundredths of a square inch.
            'sqin' => [intdiv($part['w'] * $part['h'] + 5000, 10000) * $qty * $part['per'] * $times, 100000],
            'thousand' => [$qty * $times, 1000],
            'job' => [$times, 1],
            default => [$qty * $times, 1],
        };
    }

    private static function labour(array $data, array $set, callable $line, callable $miss): void
    {
        $hours = (int) round(100 * (float) ($data['hours'] ?? 0));
        $job = $set['labour_job_paisa'] ?? null;
        $hour = $hours > 0 ? self::sum($hours, $set['labour_hour_paisa'] ?? null, 100) : 0;

        $line('labour', $job === null || $hour === null ? null : $job + $hour, null, function () use ($job, $hour, $miss) {
            $job === null && $miss('labour_job');
            $hour === null && $miss('labour_hour');
        });
    }

    /** @param list<array<string, mixed>> $costs @return array{cost: ?int, profit_bp: ?int, price: ?int, price_auto: ?int, price_typed: bool, profit: ?int, each: ?int, vat: int} */
    private static function priceOf(array $data, array $set, array $costs, int $qty, ?int $typed, callable $miss): array
    {
        $paisa = array_column($costs, 'paisa');
        $cost = in_array(null, $paisa, true) ? null : array_sum($paisa);
        $bp = $data['profit_bp'] ?? $set['profit_bp'] ?? null;
        $cost !== null && $cost > self::MOST && throw new PressException('too_large', [], 'quantities.0');
        $typed === null && $bp === null && $miss('profit');
        $auto = $cost === null || $bp === null ? null : PressMath::price($cost, (int) $bp, (int) ($set['round_paisa'] ?? 1));
        $price = $typed ?? $auto;

        return ['cost' => $cost, 'profit_bp' => $bp, 'price' => $price, 'price_auto' => $auto, 'price_typed' => $typed !== null, 'profit' => $price === null || $cost === null ? null : $price - $cost, 'each' => $price === null ? null : PressMath::cost($price, 1, $qty), 'vat' => 0];
    }

    /** Money for $n things; null when either is not known. @throws PressException too_large */
    private static function sum(?int $n, ?int $paisa, int $per): ?int
    {
        if ($n === null || $paisa === null) {
            return $n === 0 ? 0 : null;
        }
        if ((float) $n * $paisa / $per > self::MOST) {
            throw new PressException('too_large', [], 'quantities.0');
        }

        return PressMath::cost($n, $paisa, $per);
    }
}
