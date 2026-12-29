<?php

namespace App\Modules\EventCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Models\EventBuyRow;
use App\Modules\EventCosts\Models\EventHire;
use App\Modules\EventCosts\Requests\EventCostRequest;
use App\Modules\EventCosts\Support\BuyList;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\CostSettings;
use App\Modules\EventCosts\Support\EventCostReport;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventCosts\Support\Uses;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\EventTeams\Support\Teams;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M68.04 Costs of events: all events, one event, a new cost, own goods, the list to buy, hired things, one cost, the report. Added by hand (batch 40). */
class EventCostController extends Controller
{
    use CostPages;

    private const WHEN = ['now', 'over', 'all'];

    /** ?when=now|over|all */
    public function index(Request $request): View
    {
        $when = in_array($request->query('when'), self::WHEN, true) ? (string) $request->query('when') : 'now';
        $own = EventSums::own();
        // "now" is what is to come and what was in the last days: bills come in after the event.
        $edge = CarbonImmutable::parse(CostSettings::today())->subDays(14)->toDateString();
        $events = EventBooking::query()->with(['operation', 'party', 'hall', 'shift'])->when($when === 'now', fn ($q) => $q->standing()->where('event_on', '>=', $edge)->orderBy('event_on'))->when($when === 'over', fn ($q) => $q->where('event_on', '<', CostSettings::today()))
            ->when($when !== 'now', fn ($q) => $q->orderByDesc('event_on'))->orderBy('id')->paginate((int) CostSettings::get('per_page'))->withQueryString();
        $ids = $events->getCollection()->map(fn (EventBooking $b) => (string) $b->operation_id)->all();

        return view('event_costs::index', ['events' => $events, 'when' => $when, 'tabs' => self::WHEN, 'own' => $own !== null, 'sums' => EventSums::sums((string) self::business()->getKey(), $ids, $own), 'agreed' => $own === null ? EventSums::agreed($ids) : [], 'record' => Access::allows('service.events.cost.record')]);
    }

    public function event(string $event): View
    {
        $booking = self::bookingOf($event);
        $own = EventSums::own();
        $id = (string) $booking->operation_id;
        $sums = EventSums::sums((string) self::business()->getKey(), [$id], $own)[$id];
        $jobs = $own !== null ? collect() : EventTeamJob::query()->where('operation_id', $id)->with(['team.party', 'voucher'])->orderBy('created_at')->get()->each->setRelation('booking', $booking);
        $lines = EventSums::lines($booking, $own);

        return view('event_costs::event', [
            'booking' => $booking, 'own' => $own !== null, 'sums' => $sums, 'accounts' => EventSums::accounts($booking, $own), 'lines' => $lines, 'owed' => (int) $lines->unique('number')->sum('owed'), 'agreed' => $own === null ? (EventSums::agreed([$id])[$id] ?? 0) : 0,
            'jobs' => $jobs, 'twice' => Teams::twice($jobs), 'teams' => $own === null ? Teams::options(self::business()) : [], 'hires' => EventHire::query()->where('operation_id', $id)->standing()->when($own !== null, fn ($q) => $q->whereHas('voucher', fn ($v) => $v->withoutGlobalScope('business')->where('created_by', $own)))->orderByRaw('returned_at is not null')->orderBy('back_on')->get(),
            'buy' => EventBuyRow::query()->where('operation_id', $id)->selectRaw('count(*) as n, count(bought_at) as got')->toBase()->first(), 'record' => Access::allows('service.events.cost.record'), 'today' => CostSettings::today(),
        ]);
    }

    /** ?event=…&kind=…&list=1 (what is ticked on the list to buy) */
    public function create(Request $request): View
    {
        $business = self::business();
        [$events, $chosen] = $this->events($request);
        $kind = isset(Costs::KINDS[(string) (is_string($request->query('kind')) ? $request->query('kind') : '')]) ? (string) $request->query('kind') : Costs::BAZAR;
        $list = $request->boolean('list') && $chosen !== null ? BuyList::of($chosen)->whereNotNull('bought_at')->map(fn (EventBuyRow $r) => ['words' => $r->words, 'qty' => $r->qty])->values()->all() : [];

        return view('event_costs::create', self::money() + [
            'events' => $events, 'chosen' => $chosen, 'kind' => old('kind', $kind), 'rows' => old('rows', $list), 'n' => max((int) CostSettings::get('bazar_rows'), count($list) + 2), 'suppliers' => Costs::suppliers($business),
            'people' => Makers::options($business), 'hrOn' => Makers::hrOn($business), 'today' => CostSettings::today(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    public function store(EventCostRequest $request): RedirectResponse
    {
        $booking = self::bookingOf($request->validated('event'));

        return $this->doing(function () use ($request, $booking) {
            $voucher = Costs::write(self::business(), $booking, $request->cost(), (string) $request->user()->getKey(), $request->file('photo'));

            return redirect()->route('panel.event_costs.event', $booking)->with('success', __('event_costs.done.saved', ['number' => $voucher->number]));
        });
    }

    /** Own goods out of the stock. */
    public function use(Request $request): View
    {
        [$events, $chosen] = $this->events($request);

        return view('event_costs::use', ['events' => $events, 'chosen' => $chosen, 'goods' => Uses::goods(self::business()), 'n' => (int) CostSettings::get('use_rows'), 'today' => CostSettings::today(), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid()]);
    }

    public function storeUse(EventCostRequest $request): RedirectResponse
    {
        $booking = self::bookingOf($request->validated('event'));

        return $this->doing(function () use ($request, $booking) {
            $voucher = Uses::take(self::business(), $booking, ['rows' => $request->goods()] + $request->safe()->only(['day', 'note', 'form_key']), (string) $request->user()->getKey());

            return redirect()->route('panel.event_costs.event', $booking)->with('success', __('event_costs.done.used', ['number' => $voucher->number]));
        });
    }

    public function buy(string $event): View
    {
        $booking = self::bookingOf($event);

        return view('event_costs::buy', ['booking' => $booking, 'rows' => BuyList::of($booking), 'older' => BuyList::older(self::business(), $booking), 'n' => (int) CostSettings::get('buy_rows')]);
    }

    public function storeBuy(EventCostRequest $request, string $event): RedirectResponse
    {
        $booking = self::bookingOf($event);

        return $this->doing(function () use ($request, $booking) {
            BuyList::save($booking, (array) $request->validated('list', []), array_values((array) $request->validated('new', [])), (string) $request->user()->getKey());

            return redirect()->route('panel.event_costs.buy', $booking)->with('success', __('event_costs.done.list'));
        });
    }

    public function copyBuy(EventCostRequest $request, string $event): RedirectResponse
    {
        $booking = self::bookingOf($event);
        $from = self::bookingOf($request->validated('from'));

        return $this->doing(function () use ($booking, $from) {
            $n = BuyList::copy($from, $booking);

            return redirect()->route('panel.event_costs.buy', $booking)->with('success', __('event_costs.done.copied', ['n' => Display::number($n)]));
        });
    }

    /** Hired things went back. */
    public function hire(EventCostRequest $request, EventHire $eventHire): RedirectResponse
    {
        // Who sees only his own costs ticks only what he hired.
        abort_unless(($own = EventSums::own()) === null || (string) $eventHire->voucher?->created_by === $own, 404);
        Costs::returned($eventHire, $request->boolean('back'), (string) $request->user()->getKey());

        return redirect()->route('panel.event_costs.event', $eventHire->operation_id)->with('success', __('event_costs.done.'.($request->boolean('back') ? 'hire_back' : 'hire_out')));
    }

    public function show(Request $request, Voucher $voucher): View
    {
        $booking = $this->mine($voucher);
        $voucher->load(['lines.account', 'lines.item', 'lines.unit', 'party:id,name', 'creator:id,name', 'reverser:id,name']);

        return view('event_costs::show', ['voucher' => $voucher, 'booking' => $booking, 'hire' => EventHire::query()->where('voucher_id', $voucher->getKey())->first(), 'photo' => Receipts::has($voucher), 'mayUndo' => Costs::mayUndo($voucher, (string) $request->user()->getKey())]);
    }

    public function receipt(Voucher $voucher): Response
    {
        $this->mine($voucher);

        return Receipts::show($voucher);
    }

    public function undo(EventCostRequest $request, Voucher $voucher): RedirectResponse
    {
        $booking = $this->mine($voucher);

        return $this->doing(function () use ($request, $voucher, $booking) {
            Costs::undo($voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.event_costs.event', $booking)->with('success', __('event_costs.done.undone', ['number' => $voucher->number]));
        });
    }

    /** Some of the own goods came back unused. */
    public function back(EventCostRequest $request, Voucher $voucher): RedirectResponse
    {
        $booking = $this->mine($voucher);
        abort_unless($voucher->voucher_type === 'event_use', 404);

        return $this->doing(function () use ($request, $voucher, $booking) {
            Uses::less($voucher, array_filter((array) $request->validated('back'), filled(...)), (string) $request->user()->getKey());

            return redirect()->route('panel.event_costs.event', $booking)->with('success', __('event_costs.done.back'));
        });
    }

    /** ?by=month|event, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), EventCostReport::BY, true) ? (string) $request->query('by') : EventCostReport::BY[0];
        $entry = ReportRegistry::find(EventCostReport::REPORT);
        $report = EventCostReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return EventCostReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('event_costs::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => EventCostReport::columns($by), 'rows' => array_map(EventCostReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : EventCostReport::cells(['name' => (string) __('reports.total')] + $report['sums'])]);
    }

    // ------------------------------------------------------------------ steps

    /** The event of a cost that this person may see, or 404. */
    private function mine(Voucher $voucher): EventBooking
    {
        abort_unless((string) $voucher->business_id === (string) self::business()->getKey() && in_array($voucher->voucher_type, ['expense', 'event_use'], true), 404);
        $own = EventSums::own();
        abort_unless($own === null || (string) $voucher->created_by === $own, 404);

        return self::bookingOf($voucher->operation_id);
    }

    /** Events to choose from, the nearest first, and the one that is chosen. @return array{0: array<string, string>, 1: ?EventBooking} */
    private function events(Request $request): array
    {
        $wanted = old('event', $request->query('event'));
        $chosen = is_string($wanted) && Str::isUuid($wanted) ? EventBooking::query()->find($wanted) : null;
        $today = CarbonImmutable::parse(CostSettings::today());
        $near = EventBooking::query()->standing()->whereBetween('event_on', [$today->subDays((int) CostSettings::get('back_days'))->toDateString(), $today->addDays((int) CostSettings::get('ahead_days'))->toDateString()])->orderByRaw('abs(event_on - ?::date)', [$today->toDateString()])->limit(200)->get();
        $chosen !== null && ! $near->contains($chosen) && $near->prepend($chosen);

        return [$near->mapWithKeys(fn (EventBooking $b) => [(string) $b->getKey() => Display::date($b->event_on).' · '.$b->title])->all(), $chosen];
    }
}
