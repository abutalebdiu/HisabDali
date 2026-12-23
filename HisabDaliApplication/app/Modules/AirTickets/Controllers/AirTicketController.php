<?php

namespace App\Modules\AirTickets\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Requests\AirTicketSaleRequest;
use App\Modules\AirTickets\Support\TicketBook;
use App\Modules\AirTickets\Support\TicketChanges;
use App\Modules\AirTickets\Support\TicketMoney;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M44.04 Air tickets: the lists, selling them, one sale with all that happened to its tickets, and the receipt. Added by hand (batch 27). */
class AirTicketController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $text = fn (string $key) => is_string($request->query($key)) ? trim((string) $request->query($key)) : '';
        $filters = [
            'show' => in_array($text('show'), TicketBook::SHOW, true) ? $text('show') : 'recent', 'day' => ReportPeriod::date($text('day')) ?? TicketMoney::today(),
            'airline' => Str::isUuid($text('airline')) ? $text('airline') : null, 'q' => mb_substr($text('q'), 0, 60),
        ];
        $open = $filters['show'] === 'unpaid' ? TicketBook::open($business) : [];
        $sales = TicketBook::sales($business, $filters, $open);
        $open = $open ?: TicketBook::open($business, $sales->pluck('party_id')->filter()->unique()->values()->all());

        return view('air_tickets::index', ['sales' => $sales, 'open' => $open, 'filters' => $filters, 'airlines' => TicketBook::airlines($business, $filters['airline']), 'warnings' => TravelSettings::warnings($business)]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $party = Str::isUuid($request->query('party')) ? Party::query()->find($request->query('party')) : null;
        $names = Access::allows('service.travel.traveller.view');

        return view('air_tickets::create', [
            'party' => $party, 'parties' => Buyers::options($business), 'suppliers' => Suppliers::options()['suppliers'], 'airlines' => TicketBook::airlines($business),
            // Of the picked customer first; whoever may not see travellers types the name.
            'travellers' => $names ? Traveller::query()->active()->orderBy('name')->limit(500)->get()->sortBy(fn (Traveller $t) => $party !== null && $t->party_id === $party->getKey() ? 0 : 1)->mapWithKeys(fn (Traveller $t) => [(string) $t->getKey() => $t->label()])->all() : [],
            'groups' => TravelGroup::query()->inState(TravelGroup::PLANNED, TravelGroup::ACTIVE, TravelGroup::TRAVELLING)->orderBy('departs_on')->get()->mapWithKeys(fn (TravelGroup $g) => [(string) $g->getKey() => $g->label()])->all(),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid()), 'today' => TicketMoney::today(),
            'rows' => min(TicketBook::maxRows(), max(1, count((array) old('tickets', [])))), 'max' => TicketBook::maxRows(), 'warnings' => TravelSettings::warnings($business),
        ]);
    }

    /** One more traveller on the form, with all that was typed; nothing is saved. */
    public function more(Request $request): RedirectResponse
    {
        $rows = array_values(array_filter((array) $request->input('tickets'), 'is_array'));
        count($rows) < TicketBook::maxRows() && $rows[] = ['name' => ''];

        return redirect()->route('panel.air_tickets.create', array_filter(['party' => $request->input('party_id')], Str::isUuid(...)))->withInput(['tickets' => $rows] + $request->except(['_token', 'tickets']));
    }

    public function store(AirTicketSaleRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $business = CurrentBusiness::get();
            $userId = (string) $request->user()->getKey();
            $data = $request->details();

            $done = DB::transaction(function () use ($business, $data, $userId) {
                // New names only for a form that is not here yet: pressed twice it makes nobody twice (the lock Tickets::sell() takes too).
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['air.sale:'.strtolower($data['form_key'])]);
                $known = AirTicketSale::query()->where('form_key', strtolower($data['form_key']))->exists();
                $party = Buyers::of($business, $data);
                $data['supplier_id'] = $data['supplier_id'] ?? ($known ? null : self::supplier($business, $data));
                $data['airline_id'] = $data['airline_id'] ?? ($known ? null : (string) (Airline::query()->whereRaw('lower(name) = ?', [mb_strtolower($data['airline_name'])])->first() ?? Airline::create(['name' => $data['airline_name']]))->getKey());

                return Tickets::sell($business, $party, $data, $userId);
            });
            $change = $done['change_paisa'] > 0 ? ' '.__('pos.change_line', ['change' => Money::show($done['change_paisa'])]) : '';

            return redirect()->route('panel.air_tickets.show', $done['sale'])->with('success', __('air_tickets.done.sold').$change);
        });
    }

    public function show(AirTicketSale $airTicketSale): View
    {
        $business = CurrentBusiness::get();
        $airTicketSale->load(['party', 'supplier', 'airline', 'group', 'voucher', 'creator:id,name', 'tickets.traveller', 'tickets.events' => fn ($q) => $q->with(['voucher', 'creator:id,name'])]);
        $money = self::money($business, $airTicketSale);

        return view('air_tickets::show', [
            'sale' => $airTicketSale, 'money' => $money, 'sums' => $airTicketSale->tickets->mapWithKeys(fn ($t) => [(string) $t->getKey() => TicketChanges::sums($t)])->all(),
            'cost' => Access::allows('service.travel.ticket.cost'), 'text' => TicketBook::text($business, $airTicketSale, $money), 'warnings' => TravelSettings::warnings($business), 'today' => TicketMoney::today(),
        ]);
    }

    /** What the customer takes home: who sells, the registration, the way and the real price. */
    public function print(AirTicketSale $airTicketSale): View
    {
        $business = CurrentBusiness::get();
        $layout = PrintLayout::for($business, 'receipt');
        $airTicketSale->load(['party', 'airline', 'voucher', 'tickets.events']);

        return view('air_tickets::print', ['layout' => $layout, 'sale' => $airTicketSale, 'money' => self::money($business, $airTicketSale), 'licence' => TravelSettings::licenceText($business, 'agency'),
            'title' => __('air_tickets.receipt.title', [], $layout['language']), 'docNumber' => (string) $airTicketSale->voucher?->number, 'docDate' => PrintLayout::num($layout, $airTicketSale->issued_on->format('d-m-Y'))]);
    }

    /** What the customer pays for the tickets that stand, what he got back, and what is still owed for them. @return array{price: int, back: int, due: int} */
    private static function money(Business $business, AirTicketSale $sale): array
    {
        $sums = $sale->tickets->reject->isVoid()->map(fn ($t) => TicketChanges::sums($t));

        return ['price' => (int) $sums->sum('price'), 'back' => (int) $sums->sum('customer'), 'due' => $sale->party_id === null ? 0 : (TicketBook::open($business, [(string) $sale->party_id])[(string) $sale->getKey()] ?? 0)];
    }

    /** Somebody new to buy from; one with the same name is taken, not made again. @param array<string, mixed> $data */
    private static function supplier(Business $business, array $data): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['air.supplier:'.$business->getKey()]);
        $have = Party::query()->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($data['supplier_name'])])->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->first();

        return (string) ($have ?? Suppliers::quickAdd($business, $data['supplier_name'], $data['supplier_mobile'] ?? null))->getKey();
    }
}
