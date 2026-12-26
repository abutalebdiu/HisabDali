<?php

namespace App\Modules\ColdRents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdLots\Support\Farmers;
use App\Modules\ColdRents\Requests\ColdRentRequest;
use App\Modules\ColdRents\Support\RentBook;
use App\Modules\ColdRents\Support\Rents;
use App\Modules\ColdRents\Support\StorageReport;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\ColdRooms\Support\SaysNo;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M61.03 Rent of the sacks: who has what here and who owes, the bill of the season, money before the bill, and the report by farmer and by room. Written by hand: Rents and RentBook do the work. Added by hand (batch 37). */
class ColdRentController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $season = $this->season($request);
        $rows = $season === null ? [] : RentBook::farmers($b, $season);
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $today = ColdLots::today();
        $over = $season !== null && $season->ends_on->toDateString() < $today;

        return view('cold_rents::index', [
            'season' => $season, 'seasons' => Seasons::all($b)->pluck('name', 'id')->all(), 'q' => $q, 'rows' => $q === '' ? $rows : array_values(array_filter($rows, fn (array $r) => str_contains(mb_strtolower($r['name']), mb_strtolower($q)))), 'sums' => StorageReport::sums($rows, StorageReport::FARMER),
            'over' => $over ? (int) CarbonImmutable::parse($season->ends_on->toDateString())->diffInDays(CarbonImmutable::parse($today)) : 0, 'waits' => collect($rows)->where('open_paisa', '>', 0)->count(), 'noRate' => (int) collect($rows)->sum('no_rate'),
            'mayManage' => Access::allows('agri.rice_mill.rent.manage'), 'today' => $today, 'formKey' => (string) Str::uuid(),
        ]);
    }

    /** One press for the season, or for one farmer. */
    public function bill(ColdRentRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = CurrentBusiness::get();
            $v = $request->validated();
            $done = Rents::season($b, Seasons::find($b, $v['season_id']), $v['form_key'], $v['day'], (string) $request->user()->getKey(), $v['party_id'] ?? null);
            $to = redirect()->back(fallback: route('panel.cold_rents.index'));

            if ($done['refused'] !== []) {
                return $to->with('error', __('cold_rents.done.refused', ['n' => Display::number($done['bills'])]).' '.implode(' ', array_slice($done['refused'], 0, 5)));
            }

            return $to->with('success', $done['bills'] === 0 ? __('cold_rents.done.none') : __('cold_rents.done.'.($done['more'] ? 'more' : 'billed'), ['n' => Display::number($done['bills'])]));
        });
    }

    public function advances(Request $request): View
    {
        $b = CurrentBusiness::get();
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;
        $rows = Rents::money($b)->with('party:id,name')->get(['id', 'party_id', 'number', 'voucher_date', 'meta', 'total_paisa'])->map(fn ($v) => ['voucher' => $v, 'rest' => Rents::rest($v)])->filter(fn (array $r) => $r['rest'] > 0)->groupBy(fn (array $r) => (string) $r['voucher']->party_id);

        return view('cold_rents::advances', ['rows' => $rows, 'party' => $party, 'parties' => Farmers::options(), 'payments' => SalesBook::paymentAccounts($b), 'payment' => SalesBook::cashAccountId($b), 'today' => ColdLots::today(), 'formKey' => (string) Str::uuid(), 'mayManage' => Access::allows('agri.rice_mill.rent.manage')]);
    }

    public function advance(ColdRentRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            Rents::advance(CurrentBusiness::get(), $v['party_id'], ['amount_paisa' => Money::toPaisa((string) $v['amount'])] + $v, (string) $request->user()->getKey());

            return redirect()->route('panel.cold_rents.advances')->with('success', __('cold_rents.done.advance'));
        });
    }

    public function back(ColdRentRequest $request, string $party): RedirectResponse
    {
        return $this->doing(function () use ($request, $party) {
            Party::query()->findOrFail($party);
            $sum = Rents::giveBack(CurrentBusiness::get(), $party, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.cold_rents.advances')->with('success', __('cold_rents.done.back', ['n' => Money::show($sum)]));
        });
    }

    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $season = $this->season($request);
        $by = $request->query('by') === 'room' ? 'room' : 'farmer';
        $rows = $season === null ? [] : ($by === 'room' ? RentBook::rooms($b, $season) : RentBook::farmers($b, $season));
        $keys = $by === 'room' ? StorageReport::ROOM : StorageReport::FARMER;

        if ($season !== null && is_string($format = $request->query('export')) && $format !== '') {
            return StorageReport::one($b, $request->user(), $season, $by, $rows, $format);
        }

        return view('cold_rents::report', ['season' => $season, 'seasons' => Seasons::all($b)->pluck('name', 'id')->all(), 'by' => $by, 'rows' => $rows, 'keys' => $keys, 'sums' => StorageReport::sums($rows, $keys), 'formats' => $rows === [] ? [] : ReportAccess::exportFormats($b, $request->user(), ReportRegistry::find(StorageReport::KEY))]);
    }

    private function season(Request $request): ?ColdSeason
    {
        $b = CurrentBusiness::get();

        return is_string($request->query('season')) && $request->query('season') !== '' ? Seasons::find($b, $request->query('season')) : Seasons::current($b);
    }
}
