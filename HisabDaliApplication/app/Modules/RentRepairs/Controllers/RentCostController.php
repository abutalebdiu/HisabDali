<?php

namespace App\Modules\RentRepairs\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentLists;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Requests\RentCostRequest;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\Repairs;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M55.06 "বাড়ির খরচ" (/panel/rent_costs): the costs of a month by house and
 * heading, the short form with big buttons (also for the cost of a repair),
 * putting right and taking back, the picture of a receipt, paper and file. By
 * hand and not from hisab:crud: an entry is a voucher and has no table of its
 * own. No profit and no rent is shown here. Added by hand (batch 34).
 */
class RentCostController extends Controller
{
    use CostPages;

    public function index(Request $request): View
    {
        [$month, $house] = self::asked($request);
        $rows = Costs::rows(self::business(), $month->toDateString(), $month->endOfMonth()->toDateString(), $house, self::may()['tax']);
        $heads = [];

        foreach ($rows as $r) {
            $heads[$r['heads']] = ($heads[$r['heads']] ?? 0) + $r['paisa'];
        }

        arsort($heads);

        return view('rent_repairs::costs.index', ['month' => $month, 'before' => $month->subMonth()->format('Y-m'), 'after' => $month->format('Y-m') < substr(RentSettings::today(), 0, 7) ? $month->addMonth()->format('Y-m') : null, 'rows' => $rows, 'heads' => $heads, 'total' => array_sum($heads), 'house' => $house, 'houses' => Houses::options(self::business()), 'may' => self::may()]);
    }

    /** The month on paper; ?export=xlsx the file. */
    public function paper(Request $request): View|Response
    {
        $excel = $request->query('export') === 'xlsx';
        abort_if($excel && ! self::may()['excel'], 403);
        [$month, $house] = self::asked($request);
        $found = Costs::rows(self::business(), $month->toDateString(), $month->endOfMonth()->toDateString(), $house, self::may()['tax']);
        $rows = array_map(fn (array $r) => ['day' => Display::date(CarbonImmutable::parse($r['day'])), 'place' => $r['place'], 'heads' => $r['heads'], 'who' => (string) $r['who'], 'words' => (string) $r['words'], 'sum' => Money::show($r['paisa'])], $found);
        $rows === [] || $rows[] = ['day' => (string) __('reports.total'), 'place' => '', 'heads' => '', 'who' => '', 'words' => '', 'sum' => Money::show(array_sum(array_column($found, 'paisa')))];

        return RentLists::sheet(self::business(), $request->user(), 'rent_costs', ['day', 'place', 'heads', 'who', 'words', 'sum'], $rows, route('panel.rent_costs.index', array_filter(['month' => $month->format('Y-m'), 'house' => $house])), $excel, true);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $repair = is_string($request->query('repair')) ? Repairs::find(self::business(), $request->query('repair')) : null;
        $places = Costs::places(self::business());

        if ($places === [] && $repair === null) {
            return redirect()->route(self::may()['unit_manage'] ? 'panel.rent_houses.create' : 'panel.rent_costs.index')->with('success', __('rent_repairs.house_first'));
        }

        $kind = is_string($request->query('kind')) && isset(Costs::KINDS[$request->query('kind')]) ? $request->query('kind') : null;
        $place = is_string($request->query('place')) && isset($places[$request->query('place')]) ? $request->query('place') : (count($places) === 1 ? array_key_first($places) : null);

        return $this->form(null, $repair, $places, ['kind' => $kind, 'place' => $place]);
    }

    public function store(RentCostRequest $request): RedirectResponse
    {
        $repair = $request->validated('repair') === null ? null : (Repairs::find(self::business(), $request->validated('repair')) ?? abort(404));

        return $this->trying(function () use ($request, $repair) {
            $voucher = Costs::write(self::business(), $request->values(), (string) $request->user()->getKey(), $request->photo(), $repair);
            $said = __('rent_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa)]);

            return ($repair !== null ? redirect()->route('panel.rent_repairs.show', $repair) : ($request->boolean('again') ? redirect()->route('panel.rent_costs.create', array_filter(['kind' => $request->validated('kind'), 'place' => $request->validated('place')]))
                : redirect()->route('panel.rent_costs.index', ['month' => $voucher->voucher_date->format('Y-m')])))->with('success', $said);
        }, route('panel.rent_costs.create', array_filter(['repair' => $repair?->getKey()])));
    }

    public function edit(string $cost): View|RedirectResponse
    {
        $voucher = Costs::find(self::business(), $cost, self::may()['tax']) ?? abort(404);

        if (! Costs::mayChange($voucher, (string) auth()->id()) || ! Costs::isPlain($voucher)) {
            return redirect()->route('panel.rent_costs.index')->with('error', __('rent_costs.errors.'.(Costs::isPlain($voucher) ? 'not_yours' : 'not_plain')));
        }

        $line = $voucher->lines->firstWhere('line_kind', 'account');

        return $this->form($voucher, Costs::repairOf($voucher), Costs::places(self::business(), true), ['kind' => $voucher->metaValue('rent_cost') ?? 'other', 'place' => (string) ($line?->asset_id ?? $voucher->asset_id), 'heading' => (string) $line?->account_id, 'account' => (string) $voucher->lines->firstWhere('line_kind', 'payment')?->account_id]);
    }

    public function update(RentCostRequest $request, string $cost): RedirectResponse
    {
        $voucher = Costs::find(self::business(), $cost, self::may()['tax']) ?? abort(404);

        return $this->trying(function () use ($request, $voucher) {
            Costs::mayChange($voucher, (string) $request->user()->getKey()) || throw new RentException($voucher->isPosted() ? 'not_yours' : 'gone', [], 'form', 'rent_costs');
            $new = Costs::correct(self::business(), $voucher, $request->values(), (string) $request->user()->getKey(), $request->photo());

            return $this->after(Costs::repairOf($new), $new)->with('success', __('rent_costs.done.corrected'));
        }, $voucher->isPosted() ? route('panel.rent_costs.edit', $voucher) : route('panel.rent_costs.index'));
    }

    public function undo(Request $request, string $cost): RedirectResponse
    {
        $voucher = Costs::find(self::business(), $cost, self::may()['tax']) ?? abort(404);
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(Costs::WHY)]], attributes: (array) __('rent_costs.fields'));

        return $this->trying(function () use ($request, $voucher, $data) {
            Costs::mayChange($voucher, (string) $request->user()->getKey()) || throw new RentException($voucher->isPosted() ? 'not_yours' : 'gone', [], 'form', 'rent_costs');
            Costs::undo(self::business(), $voucher, $data['why'], (string) $request->user()->getKey());

            return $this->after(Costs::repairOf($voucher), $voucher)->with('success', __('rent_costs.done.undone'));
        }, $voucher->isPosted() ? route('panel.rent_costs.edit', $voucher) : route('panel.rent_costs.index'));
    }

    public function photo(string $cost): Response
    {
        return Receipts::show(Costs::find(self::business(), $cost, self::may()['tax']) ?? abort(404));
    }

    // ------------------------------------------------------------- inside

    private function after(?RentRepair $repair, Voucher $voucher): RedirectResponse
    {
        return $repair !== null ? redirect()->route('panel.rent_repairs.show', $repair) : redirect()->route('panel.rent_costs.index', ['month' => $voucher->voucher_date->format('Y-m')]);
    }

    /** @param array<string, string> $places @param array<string, ?string> $old */
    private function form(?Voucher $voucher, ?RentRepair $repair, array $places, array $old): View
    {
        $accounts = MoneyAccounts::options();

        return view('rent_repairs::costs.form', ['voucher' => $voucher, 'repair' => $repair, 'places' => $places, 'accounts' => $accounts, 'headings' => CategoryVouchers::categoryOptions('expense'), 'names' => Costs::names(self::business()), 'today' => RentSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
            'photo' => $voucher !== null && Receipts::has($voucher), 'old' => $old + ['heading' => null, 'account' => WageBook::defaultPaymentAccount($accounts)]]);
    }

    /** @return array{0: CarbonImmutable, 1: ?string} first day of the month, house */
    private static function asked(Request $request): array
    {
        $asked = (string) BanglaInput::digits(is_string($request->query('month')) ? $request->query('month') : '');
        $now = substr(RentSettings::today(), 0, 7);
        $house = is_string($request->query('house')) ? Houses::find(self::business(), $request->query('house')) : null;

        return [CarbonImmutable::parse((preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) && $asked <= $now ? $asked : $now).'-01'), $house === null ? null : (string) $house->getKey()];
    }
}
