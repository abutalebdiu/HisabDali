<?php

namespace App\Modules\PriceBoard\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\PriceBoard\Support\Board;
use App\Modules\PriceBoard\Support\BoardReport;
use App\Modules\PriceBoard\Support\BoardSettings;
use App\Modules\PriceBoard\Support\Chart;
use App\Modules\PriceBoard\Support\HeldCrops;
use App\Modules\PriceBoard\Support\Place;
use App\Modules\PriceBoard\Support\Trend;
use App\Modules\PriceBoard\Support\Watches;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\Locations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M29.02 Prices around the business (/panel/market_prices): own things first, one thing with its markets and trend, and the own crop in store. Added by hand (batch 25). */
class BoardController extends Controller
{
    private const KINDS = ['wholesale', 'farm', 'retail'];

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $place = $this->place($request, $business);
        $weight = Board::weight($request->query('unit'));
        $subjects = PriceBook::subjects();
        $rows = Board::rows($subjects, $place, $weight, Board::own($business, (string) $request->user()->getKey(), $subjects));
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return BoardReport::board($business, $request->user(), $rows, $place, $format);
        }

        $told = array_filter($rows, fn ($r) => $r->now !== null);

        return view('price_board::panel.index', $this->shared($request, $place, $weight) + [
            'own' => array_values(array_filter($rows, fn ($r) => $r->own)), 'others' => array_values(array_filter($told, fn ($r) => ! $r->own)),
            'silent' => array_values(array_filter($rows, fn ($r) => ! $r->own && $r->now === null)),
            'empty' => $told === [], 'held' => $this->mayHeld() && HeldCrops::any($business),
            'formats' => $told === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(BoardReport::BOARD)),
        ]);
    }

    public function show(Request $request, string $subject): View|Response
    {
        $business = CurrentBusiness::get();
        $subject = PriceSubject::query()->active()->whereKey($subject)->firstOrFail();
        $place = $this->place($request, $business);
        $weight = Board::weight($request->query('unit'));
        $unit = Board::unit($subject, $weight);
        $id = (string) $subject->getKey();
        $asked = in_array($request->query('kind'), self::KINDS, true) ? (string) $request->query('kind') : null;
        $now = PriceBook::now($id, $place->districtId, $place->upazilaId, $asked);
        $changes = $now === null ? [] : PriceBook::changes([$id => $now])[$id];
        $kind = $now->kind ?? $asked;
        $market = $this->market($request);
        $area = $market !== null ? 'market' : ($now->area ?? 'country');
        $days = Trend::days($request->query('days'));
        $trend = Trend::of($id, $area, $market === null ? $place->idOf($area) : (string) $market->getKey(), $days, $kind);
        $where = $market === null ? $place->areaName($area) : $market->label().', '.$market->placeLabel();
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $trend->days !== []) {
            return BoardReport::trend($business, $request->user(), $subject, $trend, $unit, $where, (string) $kind, $format);
        }

        return view('price_board::panel.show', $this->shared($request, $place, $weight) + [
            'subject' => $subject, 'unit' => $unit, 'now' => $now, 'changes' => $changes, 'kind' => $kind, 'asked' => $asked, 'kinds' => self::KINDS, 'market' => $market, 'days' => $days, 'trend' => $trend, 'where' => $where,
            'chart' => Chart::of($trend->days, $trend->from, $trend->to, $unit, BoardSettings::get('join_days')), 'join' => BoardSettings::get('join_days'),
            'markets' => PriceBook::markets($id, $place->districtId, $place->upazilaId, $kind),
            'watches' => Watches::mine($request->user(), $business)->where('price_subject_id', $id), 'choices' => WatchController::markets($place)->when($market !== null, fn ($c) => $c->push($market)->unique('id')),
            'formats' => $trend->days === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(BoardReport::TREND)),
        ]);
    }

    /** The own crop in store at today's price. */
    public function held(Request $request): View
    {
        abort_unless($this->mayHeld(), 403);
        $business = CurrentBusiness::get();
        $place = Place::of($business);
        $weight = Board::weight($request->query('unit'));
        // What growing it cost is money of the books: the same right as in the report of crop cost and yield.
        $costs = Access::allowsAll(['core.ledger.ledger.view', 'agri.crop_cycle.cycle.view']);

        return view('price_board::panel.held', $this->shared($request, $place, $weight) + ['held' => HeldCrops::of($business, $place, $weight, $costs), 'costs' => $costs, 'months' => BoardSettings::get('cost_months')]);
    }

    private function mayHeld(): bool
    {
        return Access::allows('core.inventory.stock.view');
    }

    /** The own place; ?district=... looks at another one. */
    private function place(Request $request, Business $business): Place
    {
        $key = $request->query('district');

        return is_string($key) && Locations::district($key) !== null && $key !== $business->district ? Place::district($key) : Place::of($business);
    }

    private function market(Request $request): ?PriceMarket
    {
        $id = $request->query('market');

        return is_string($id) && Str::isUuid($id) ? PriceMarket::query()->active()->with(['upazila', 'district'])->find($id) : null;
    }

    /** @return array<string, mixed> */
    private function shared(Request $request, Place $place, ?string $weight): array
    {
        return ['place' => $place, 'weight' => $weight, 'keep' => array_filter(['district' => $place->own ? null : $place->district, 'unit' => $weight]), 'mayWatch' => Access::allows('agri.market.watch.manage'),
            'mayTell' => Access::allows('agri.market.price.create') && Route::has('panel.price_reports.create')];
    }
}
