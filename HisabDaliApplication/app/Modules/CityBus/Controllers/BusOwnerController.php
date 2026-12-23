<?php

namespace App\Modules\CityBus\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusTerms;
use App\Modules\CityBus\Requests\PayRequest;
use App\Modules\CityBus\Requests\ReasonRequest;
use App\Modules\CityBus\Requests\TermsRequest;
use App\Modules\CityBus\Support\BusPeople;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\CityBus\Support\OwnerMoney;
use App\Modules\CityBus\Support\Owners;
use App\Modules\DriverLedger\Support\LedgerReports;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Trips\Support\TripPeople;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M40.03 Whose the buses are, what each owner is owed, his statement, and money given to him. Added by hand (batch 26). */
class BusOwnerController extends Controller
{
    use Refuses;

    public function index(): View
    {
        $business = self::business();
        $id = (string) $business->getKey();
        $terms = Owners::all($id);
        $buses = BusPeople::buses($business);

        return view('city_bus::owners.index', [
            // Buses first; one with owners stays here also when it is gone.
            'buses' => $buses->concat($terms->map(fn ($of) => $of->first()->asset)->filter()->reject(fn (Asset $a) => $buses->contains('id', $a->getKey())))->unique('id')->values(), 'terms' => $terms, 'owners' => OwnerMoney::all($id),
            'last' => BusShare::query()->standing()->selectRaw('asset_id, max(to_on) as day')->groupBy('asset_id')->pluck('day', 'asset_id')->map(fn ($d) => CarbonImmutable::parse($d))->all(), 'today' => BusSettings::today(),
        ]);
    }

    public function terms(Asset $asset): View
    {
        abort_unless($asset->asset_type === 'vehicle', 404);
        $business = self::business();
        $last = Owners::lastShared((string) $asset->getKey());
        $now = BusTerms::query()->where('asset_id', $asset->getKey())->orderByDesc('from_on')->with('owners.party')->first();

        return view('city_bus::owners.terms', ['asset' => $asset, 'now' => $now, 'all' => BusTerms::query()->where('asset_id', $asset->getKey())->orderByDesc('from_on')->with('owners.party')->get(), 'last' => $last,
            'from' => $last !== null ? CarbonImmutable::parse($last)->addDay()->toDateString() : ($now === null ? CarbonImmutable::parse(BusSettings::today())->startOfMonth()->toDateString() : BusSettings::today()),
            'parties' => TripPeople::options((string) $business->getKey(), 'supplier'), 'rows' => min((int) BusSettings::get('owners_max'), max(4, ($now?->owners->count() ?? 0) + 2))]);
    }

    public function saveTerms(TermsRequest $request, Asset $asset): RedirectResponse
    {
        return $this->doing(function () use ($request, $asset) {
            Owners::set(self::business(), (string) $asset->getKey(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.bus_owners.terms', $asset)->with('success', __('bus_shares.done.terms'));
        }, 'owners');
    }

    public function dropTerms(BusTerms $busTerms): RedirectResponse
    {
        return $this->doing(function () use ($busTerms) {
            Owners::drop($busTerms);

            return redirect()->route('panel.bus_owners.terms', $busTerms->asset_id)->with('success', __('bus_shares.done.terms_gone'));
        }, 'terms');
    }

    public function show(Request $request, Party $party): View|Response
    {
        $business = self::business();
        $id = (string) $business->getKey();
        abort_unless(OwnerMoney::isOwner($id, (string) $party->getKey()), 404);
        [$from, $to] = LedgerReports::span($request->query('from'), $request->query('to'));
        $book = OwnerMoney::statement($business, $party, $from, $to);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return OwnerMoney::export($business, $request->user(), $party, $book, $format);
        }

        if ($request->query('print') === 'a4') {
            $layout = ['show_signature' => false] + PrintLayout::for($business, 'receipt', null, 'a4');

            return view('city_bus::owners.print', ['layout' => $layout, 'title' => __('bus_shares.statement', [], $layout['language']), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d/m/Y'), 'party' => $party, 'book' => $book]);
        }

        return view('city_bus::owners.show', [
            'party' => $party, 'book' => $book, 'owed' => OwnerMoney::owed($id, [(string) $party->getKey()])[(string) $party->getKey()], 'accounts' => MoneyAccounts::options(), 'today' => BusSettings::today(), 'key' => (string) Str::uuid(),
            'pays' => Voucher::query()->where('voucher_type', 'bus_owner_pay')->where('party_id', $party->getKey())->where('status', Voucher::POSTED)->orderByDesc('voucher_date')->orderByDesc('created_at')->limit(10)->get(),
            'formats' => ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(OwnerMoney::STATEMENT)), 'blocked' => self::blocked(), 'reason' => VoucherSettings::range('reason'),
        ]);
    }

    public function pay(PayRequest $request, Party $party): RedirectResponse
    {
        return $this->doing(function () use ($request, $party) {
            $voucher = OwnerMoney::pay(self::business(), $party, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.bus_owners.show', $party)->with('success', __('bus_shares.done.paid', ['amount' => Money::show((int) $voucher->total_paisa), 'name' => $party->name]));
        }, 'amount', 'pay');
    }

    public function takeBack(ReasonRequest $request, Party $party, Voucher $voucher): RedirectResponse
    {
        if (($why = self::blocked()) !== null) {
            return back()->with('error', $why);
        }

        return $this->doing(function () use ($request, $party, $voucher) {
            OwnerMoney::takeBack($party, $voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.bus_owners.show', $party)->with('success', __('bus_shares.done.taken_back'));
        }, 'reason', 'pays');
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }
}
