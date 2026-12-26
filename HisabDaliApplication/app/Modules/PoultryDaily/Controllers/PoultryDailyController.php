<?php

namespace App\Modules\PoultryDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\Parties\Models\Party;
use App\Modules\PoultryDaily\Requests\DaySheetRequest;
use App\Modules\PoultryDaily\Support\DaySheet;
use App\Modules\PoultryDaily\Support\FarmChoices;
use App\Modules\PoultryDaily\Support\FlockDays;
use App\Modules\PoultryFlocks\Controllers\PoultryPages;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M57.02 The evening sheet of all flocks, the book of one flock by day, and the empty sheet for the shed. Written by hand (batch 35): one page for all flocks is no list with a form. */
class PoultryDailyController extends Controller
{
    use PoultryPages;

    public const REPORT = 'agri.livestock.poultry_days';

    public function index(Request $request): View
    {
        $business = $this->business();
        $today = PoultrySettings::today();
        $day = self::day($request->old('day', $request->query('day')));
        $most = (int) PoultrySettings::get('sheet_max');
        $all = Flocks::running($business)->filter(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString() <= $day)->values();
        $flocks = $all->take($most);
        $ids = $flocks->map(fn (LivestockBatch $b) => (string) $b->getKey())->all();
        $written = DaySheet::written($ids, $day);
        $may = ['write' => Access::allows('agri.livestock.record.create'), 'all' => Access::allows('agri.livestock.record.cancel'), 'buy' => Access::allows('agri.livestock.money.create'), 'manage' => Access::allows('agri.livestock.unit.manage')];
        $items = $may['write'] ? StockPick::items($business) : [];
        $pays = $may['buy'] ? MoneyAccounts::options() : [];
        $used = collect($written)->flatMap(fn (array $f) => $f['feed'])->map(fn ($r) => $r->getRelation('sheetItem'))->filter()->unique();
        $before = CarbonImmutable::parse($day)->subDay()->toDateString();

        return view('poultry_daily::daily.index', [
            'flocks' => $flocks, 'cut' => $all->count() > $most ? $most : null, 'day' => $day, 'today' => $today, 'first' => DaySheet::firstDay(), 'days' => FlockDays::many($flocks, $before, $day), 'before' => $before, 'written' => $written, 'may' => $may,
            'items' => $items, 'usedItems' => $used->isEmpty() ? collect() : Item::query()->whereIn('id', $used)->pluck('name', 'id'), 'stores' => $items === [] ? [] : Stores::options($business, false), 'choices' => FarmChoices::of($business),
            'payments' => $pays, 'payment' => $pays === [] ? null : (Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)), 'parties' => $may['buy'] ? $this->parties() : [], 'waiting' => Records::waitingMany($flocks->map(fn ($b) => (string) $b->livestock_unit_id)->unique()->values()->all(), $day), 'me' => (string) $request->user()->getKey(),
        ]);
    }

    public function store(DaySheetRequest $request): RedirectResponse
    {
        $day = (string) $request->validated('day');

        return $this->doing(function () use ($request, $day) {
            $business = $this->business();
            $n = DaySheet::save($business, $day, ($request->validated('stock_location_id') ?? null) ?: (string) Stores::ensureDefault($business)->getKey(), $request->flockRows(), Access::allows('agri.livestock.record.cancel'), (string) $request->user()->getKey());

            return redirect()->route('panel.poultry_daily.index', $day === PoultrySettings::today() ? [] : ['day' => $day])->with('success', __($n === 0 ? 'poultry_daily.nothing_new' : 'poultry_daily.saved'));
        });
    }

    /** Kg in a bag, and the notice in the evening. */
    public function choices(Request $request): RedirectResponse
    {
        $request->merge(['bag_kg' => BanglaInput::number($request->input('bag_kg'))]);
        $v = $request->validate(['bag_kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000'], 'notice' => ['nullable', 'boolean']], attributes: (array) __('poultry_daily.fields'));
        FarmChoices::save($this->business(), ['bag_kg' => $v['bag_kg'] ?? null, 'notice' => (bool) ($v['notice'] ?? false)]);

        return redirect()->route('panel.poultry_daily.index')->with('success', __('poultry_daily.choices.saved'));
    }

    /** The book of one flock by day; ?export=pdf|xlsx on paper or as a file. */
    public function show(Request $request, string $batch): View|Response
    {
        $business = $this->business();
        $batch = Flocks::find($business, $batch);
        $rows = FlockDays::of($batch);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return self::file($business, $request->user(), $batch, $rows, $format);
        }

        $most = (int) PoultrySettings::get('table_days');
        $whole = $request->boolean('all');

        return view('poultry_daily::daily.show', ['batch' => $batch, 'rows' => array_reverse($whole ? $rows : array_slice($rows, -$most, null, true)), 'cut' => ! $whole && count($rows) > $most ? $most : null, 'formats' => $rows === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(self::REPORT)), 'mayWrite' => $batch->isRunning() && Access::allows('agri.livestock.record.create'), 'firstDay' => DaySheet::firstDay()]);
    }

    /** An empty sheet to hang in the shed: days, ages and fields for a pencil. */
    public function blank(Request $request, string $batch): View
    {
        $business = $this->business();
        $batch = Flocks::find($business, $batch);
        abort_unless($batch->isRunning(), 404);
        $n = (int) PoultrySettings::get('blank_days');
        $from = CarbonImmutable::parse(PoultrySettings::today());

        return view('poultry_daily::print.blank', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('poultry_daily.blank.title'), 'docNumber' => $batch->operation->code, 'docDate' => Display::date(now('Asia/Dhaka')),
            'batch' => $batch, 'days' => array_map(fn (int $i) => $from->addDays($i), range(0, $n - 1)), 'layers' => in_array(Flocks::use($batch), (array) PoultrySettings::get('layers'), true) && LivestockSettings::givesEggs($batch->unit->kind) && Flocks::use($batch) !== 'other']);
    }

    /** @param array<string, array<string, mixed>> $rows */
    private static function file($business, $user, LivestockBatch $batch, array $rows, string $format): Response
    {
        $keys = array_values(array_filter(['day', 'age', 'alive', 'feed', 'per_bird', 'water', 'dead', 'dead_sum', 'weight', array_filter(array_column($rows, 'eggs')) === [] ? null : 'eggs']));
        $lines = array_map(fn (array $r) => self::cells($r), array_values($rows));
        $sum = ['day' => (string) __('poultry_daily.table.sum'), 'feed' => FlockDays::feedText(['feed' => array_filter(array_column($rows, 'feed')) === [] ? null : array_sum(array_column($rows, 'feed')), 'feed_other' => []]), 'water' => Display::quantity(array_sum(array_column($rows, 'water'))), 'dead' => Display::number(array_sum(array_column($rows, 'dead')))];
        $from = array_key_first($rows) ?? $batch->operation->starts_on->toDateString();

        return ReportExport::respond($business, $user, ReportRegistry::find(self::REPORT), ReportPeriod::make('custom', $from, array_key_last($rows) ?? $from), array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('poultry_daily.table.'.$k), 'align' => $k === 'day' ? 'left' : 'right'], $keys), $lines, $sum, $format, true,
            [(string) __('poultry_flocks.singular') => Flocks::name($batch).' ('.__('poultry_flocks.uses.'.Flocks::use($batch)).')']);
    }

    /** One day ready to show. @param array<string, mixed> $r @return array<string, string> */
    public static function cells(array $r): array
    {
        $n = fn (?int $v) => $v === null ? '' : Display::number($v);
        $q = fn (?float $v) => $v === null ? '' : Display::quantity($v);

        return ['day' => Fmt::date($r['day']), 'age' => $n($r['age']), 'alive' => $n($r['alive']), 'feed' => FlockDays::feedText($r), 'per_bird' => FlockDays::small($r['per_bird']), 'water' => $q($r['water']), 'dead' => $r['dead'] + $r['lost'] > 0 ? $n($r['dead']).($r['lost'] > 0 ? ' + '.__('poultry_daily.table.lost', ['n' => $n($r['lost'])]) : '') : '', 'dead_sum' => $n($r['dead_sum']), 'weight' => $q($r['weight']), 'eggs' => $n($r['eggs'])];
    }

    /** A day this sheet can take; anything else is today. */
    private static function day(mixed $asked): string
    {
        $day = is_string($asked) ? trim((string) BanglaInput::digits($asked)) : '';

        return preg_match('/^\d{4}-\d\d-\d\d$/D', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day >= DaySheet::firstDay() && $day <= PoultrySettings::today() ? $day : PoultrySettings::today();
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->pickable()->orderBy('name')->limit(500)->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }
}
