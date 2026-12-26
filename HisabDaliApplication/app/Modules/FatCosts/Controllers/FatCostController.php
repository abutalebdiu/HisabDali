<?php

namespace App\Modules\FatCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DairyCosts\Support\Feedings;
use App\Modules\FatCosts\Requests\LabourRequest;
use App\Modules\FatCosts\Support\FatBook;
use App\Modules\FatCosts\Support\FatCostSettings;
use App\Modules\FatCosts\Support\FatCostsReport;
use App\Modules\FatCosts\Support\FatFarm;
use App\Modules\FatCosts\Support\LabourShares;
use App\Modules\FatProfit\Support\FatProfitSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Livestock\Controllers\Refuses;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M59.02 Costs of fattening: the three buttons, what the days cost by animal and lot, and a wage or bill shared over the animals. Added by hand (batch 36). */
class FatCostController extends Controller
{
    use Refuses;

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $sees = Access::allows('agri.livestock.profit.view');
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $book = $sees ? FatBook::of($business, $period->from->toDateString(), $period->to->toDateString()) : null;
        $lots = FatFarm::lots($business);
        $lot = $request->query('lot');
        $lot = is_string($lot) && isset($lots[$lot]) ? $lot : null;

        if (filled($format = $request->query('export')) && is_string($format)) {
            abort_unless($sees, 403);

            return FatCostsReport::respond($business, $request->user(), $period, $book, $lot, $format);
        }

        $today = FatCostSettings::today();

        return view('fat_costs::costs.index', [
            'period' => $period, 'book' => $book, 'lots' => $lots, 'lot' => $lot, 'rows' => $book === null ? collect() : ($lot === null ? $book['rows'] : $book['rows']->filter(fn (object $r) => $r->lot === $lot)->values()),
            'fed' => Feedings::between($business, $today, $today), 'mayLabour' => $sees && Access::allows('core.ledger.expense.create'),
            'formats' => $book === null || $book['running'] === 0 ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(FatCostsReport::KEY)),
        ]);
    }

    /** A wage or bill over the animals: first the shares are shown, then it is written. */
    public function labour(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = FatCostSettings::today();
        $month = CarbonImmutable::parse($today)->subMonthNoOverflow();
        $values = LabourRequest::read($request);
        $wages = (array) FatProfitSettings::get('labour');
        $wages = (array) ($wages[ChartTemplates::templateFor($business->type)] ?? $wages['general'] ?? []);

        return view('fat_costs::costs.labour', [
            'today' => $today, 'from' => $values['from'] ?? $month->startOfMonth()->toDateString(), 'to' => $values['to'] ?? $month->endOfMonth()->toDateString(), 'values' => $values,
            'shares' => $values === null ? null : LabourShares::of($business, $values['from'], $values['to'], $values['amount_paisa']),
            // Seed, fertiliser and the like are not for animals; animals are bought one by one.
            'accounts' => array_filter(CategoryVouchers::categoryOptions('expense'), fn (string $name) => ! preg_match('/^(5100|5110|5120|5130|5160|5980)\b/', $name)), 'wage' => Account::query()->whereIn('code', $wages)->value('id'),
            'payments' => $pays = MoneyAccounts::options(), 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function labourStore(LabourRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            LabourShares::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fat_costs.index')->with('success', __('fat_costs.labour.done'));
        });
    }
}
