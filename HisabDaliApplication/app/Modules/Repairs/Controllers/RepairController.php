<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Repairs\Models\RepairBill;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Requests\RepairMoneyRequest;
use App\Modules\Repairs\Requests\RepairSettingsRequest;
use App\Modules\Repairs\Requests\RepairTicketRequest;
use App\Modules\Repairs\Support\Faults;
use App\Modules\Repairs\Support\RepairForm;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\Repairs\Support\RepairReport;
use App\Modules\Repairs\Support\RepairSettings;
use App\Modules\Repairs\Support\Steps;
use App\Modules\Repairs\Support\Tickets;
use App\Modules\RepairSms\Support\Consents;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M63.03 Things taken in for repair (/panel/repairs): the list, a new ticket, one ticket with its price, yes and money, handing back with the bill, the slip and the tag, the figures and the settings. Written by hand: a ticket is a process, not a list with a form. Added by hand (batch 38). */
class RepairController extends Controller
{
    use Refuses;

    public const TABS = ['open', 'ready', 'waiting', 'today', 'delivered', 'cancelled'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = $this->words($request);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'open';
        $query = $words !== '' ? Tickets::search($business, $words)->orderByDesc('serial') : match ($tab) {
            'open' => Tickets::query($business)->whereIn('state', [RepairTicket::PLANNED, RepairTicket::ACTIVE])->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('serial'),
            'ready' => Tickets::query($business)->where('state', RepairTicket::READY)->orderBy('ready_at')->orderBy('serial'),
            'waiting' => Tickets::waiting($business),
            'today' => Tickets::query($business)->where('taken_on', Tickets::today())->orderByDesc('serial'),
            default => Tickets::query($business)->where('state', $tab)->orderByDesc('serial'),
        };
        $tickets = $query->with(['party', 'faultKind'])->paginate((int) RepairSettings::get('per_page'))->withQueryString();

        return view('repairs::index', ['tickets' => $tickets, 'money' => RepairMoney::figuresOf($business, $tickets->items()), 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS, 'late' => $tab === 'waiting' && $words === '' ? 0 : Tickets::waiting($business)->count()]);
    }

    /** ?party=… a customer, ?q=… to look for one, ?again=… a thing that came back */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $again = old('parent_id', $request->query('again'));
        $parent = Str::isUuid($again) ? Tickets::query($business)->where('state', RepairTicket::DELIVERED)->with('party')->find($again) : null;
        $id = old('party_id', $request->query('party'));
        $party = $parent?->party ?? (Str::isUuid($id) ? Party::query()->where('status', Party::ACTIVE)->find($id) : null);
        $words = $this->words($request);
        $number = preg_match('/^\D*\d[\d\s+\-]{9,}$/', (string) BanglaInput::digits($words)) === 1;

        return view('repairs::create', [
            'parent' => $parent, 'covered' => $parent !== null && Tickets::covered($parent), 'party' => $party, 'words' => $words, 'found' => $words === '' ? null : Buyers::search($business, $words)->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => Buyers::shown($p)])->all(),
            'key' => $this->key(), 'name' => $number ? null : $words, 'mobile' => $number ? $words : null, 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'faults' => Faults::ready($business), 'names' => Steps::names($business), 'set' => RepairSettings::of($business),
        ]);
    }

    public function store(RepairTicketRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $userId = (string) $request->user()->getKey();
            $ticket = Tickets::create($business, $request->details(), $userId);
            // Asked once, kept with the customer.
            $request->boolean('sms_ok') && Consents::set($business, (string) $ticket->party_id, true, $userId);

            return redirect()->route('panel.repairs.show', $ticket)->with('success', __('repairs.done.created', ['n' => $ticket->number()]));
        });
    }

    public function show(RepairTicket $repairTicket): View
    {
        $business = CurrentBusiness::get();
        $ticket = $repairTicket->load(['operation', 'party', 'faultKind', 'parts.item.baseUnit', 'moves.maker:id,name', 'bills.voucher', 'earlier', 'again', 'creator:id,name']);
        $money = RepairMoney::figures($ticket);

        return view('repairs::show', ['ticket' => $ticket, 'money' => $money, 'waits' => Steps::waitsYes($ticket, $business), 'papers' => RepairMoney::papers($ticket), 'known' => RepairForm::known($business, $ticket), 'text' => RepairForm::words($business, $ticket, $money), 'covered' => Tickets::covered($ticket), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()]);
    }

    public function edit(RepairTicket $repairTicket): View|RedirectResponse
    {
        if (! $repairTicket->isOpen()) {
            return redirect()->route('panel.repairs.show', $repairTicket)->with('error', __('repairs.errors.state', ['state' => __('repairs.states.'.$repairTicket->state)]));
        }

        $business = CurrentBusiness::get();

        return view('repairs::edit', ['ticket' => $repairTicket->load('party'), 'faults' => Faults::ready($business)->when($repairTicket->faultKind !== null, fn ($f) => $f->push($repairTicket->faultKind)->unique('id')), 'set' => RepairSettings::of($business)]);
    }

    public function update(RepairTicketRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            Tickets::change($repairTicket, $request->details());

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.changed'));
        });
    }

    public function price(RepairMoneyRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            Steps::tell($repairTicket, $request->paisa('price'), (string) $request->user()->getKey());

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.price'));
        });
    }

    /** yes=1 with day and how, or yes=0: he does not want it. */
    public function yes(RepairMoneyRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            $userId = (string) $request->user()->getKey();
            $yes = $request->boolean('yes');
            $yes ? Steps::agree($repairTicket, $request->validated('agreed_on'), $request->validated('agreed_how'), $userId) : Steps::fail($repairTicket, $request->validated('why') ?: (string) __('repairs.show.no_reason', [], 'bn'), $userId);

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.'.($yes ? 'agreed' : 'failed'), ['n' => $repairTicket->number()]));
        });
    }

    public function pay(RepairMoneyRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            $voucher = RepairMoney::take($repairTicket, ['form_key' => $request->validated('form_key'), 'amount' => $request->validated('paid'), 'account_id' => $request->validated('account_id')], (string) $request->user()->getKey());

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.paid', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    public function told(RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($repairTicket) {
            Tickets::told($repairTicket);

            return back()->with('success', __('repairs.done.told'));
        });
    }

    public function give(RepairTicket $repairTicket): View|RedirectResponse
    {
        if ($repairTicket->state !== RepairTicket::READY) {
            return redirect()->route('panel.repairs.show', $repairTicket)->with('error', __('repairs.errors.not_ready'));
        }

        $business = CurrentBusiness::get();
        $ticket = $repairTicket->load(['party', 'faultKind', 'parts.item.baseUnit']);

        return view('repairs::give', ['ticket' => $ticket, 'money' => RepairMoney::figures($ticket), 'plan' => RepairMoney::proposal($ticket), 'days' => $ticket->warranty_days ?? (int) RepairSettings::of($business)['warranty_days'], 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()]);
    }

    public function handBack(RepairMoneyRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            RepairMoney::handBack($repairTicket, $request->handing(), (string) $request->user()->getKey());

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.given', ['n' => $repairTicket->number()]));
        });
    }

    public function undo(RepairMoneyRequest $request, RepairBill $repairBill): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairBill) {
            RepairMoney::undo($repairBill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.repairs.show', $repairBill->ticket_id)->with('success', __('repairs.done.undone'));
        });
    }

    public function cancelForm(RepairTicket $repairTicket): View|RedirectResponse
    {
        if (! $repairTicket->isOpen()) {
            return redirect()->route('panel.repairs.show', $repairTicket);
        }

        $business = CurrentBusiness::get();

        return view('repairs::cancel', ['ticket' => $repairTicket->load('party'), 'money' => RepairMoney::figures($repairTicket), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business)]);
    }

    public function cancel(RepairMoneyRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            Tickets::cancel($repairTicket, ['reason' => $request->validated('reason'), 'rest' => $request->rest(), 'account_id' => $request->validated('account_id')], (string) $request->user()->getKey());

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.cancelled', ['n' => $repairTicket->number()]));
        });
    }

    /** Money that is over on a ticket that is closed: given back, or kept. */
    public function settle(RepairMoneyRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            $rest = $request->rest() === 'keep' ? 'keep' : 'back';
            $over = RepairMoney::figures($repairTicket)['over'];
            $userId = (string) $request->user()->getKey();
            $rest === 'keep' ? RepairMoney::keep($repairTicket, $over, $userId) : RepairMoney::giveBack($repairTicket, $over, $request->validated('account_id'), $userId);

            return redirect()->route('panel.repairs.show', $repairTicket)->with('success', __('repairs.done.'.($rest === 'keep' ? 'kept' : 'back')));
        });
    }

    /** What the customer takes home when he leaves the thing here. */
    public function slip(Request $request, RepairTicket $repairTicket): View
    {
        [$layout, $paper] = $this->paper($request);

        return view('repairs::slip', ['layout' => $layout, 'paper' => $paper, 'title' => __('repairs.slip.title', [], $layout['language']), 'docNumber' => (string) $repairTicket->serial, 'docDate' => PrintLayout::num($layout, $repairTicket->taken_on->format('d-m-Y')),
            'ticket' => $repairTicket->load(['party', 'faultKind', 'operation']), 'money' => RepairMoney::figures($repairTicket), 'set' => RepairSettings::of(CurrentBusiness::get())]);
    }

    /** The small paper that sticks to the thing: no name of the customer. */
    public function tag(RepairTicket $repairTicket): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, 'thermal80');

        return view('repairs::tag', ['layout' => $layout, 'ticket' => $repairTicket->load('faultKind')]);
    }

    /** What the customer takes home with the thing. */
    public function receipt(Request $request, RepairBill $repairBill): View
    {
        [$layout, $paper] = $this->paper($request);
        $ticket = $repairBill->ticket->load(['party', 'faultKind', 'operation']);

        return view('repairs::receipt', ['layout' => $layout, 'paper' => $paper, 'title' => __('repairs.receipt.title', [], $layout['language']), 'docNumber' => (string) ($repairBill->voucher?->number ?? $ticket->serial), 'docDate' => PrintLayout::num($layout, $repairBill->given_on->format('d-m-Y')),
            'bill' => $repairBill, 'lines' => $repairBill->voucher === null ? collect() : SalesBook::lines($repairBill->voucher, 'item'), 'ticket' => $ticket, 'money' => RepairMoney::figures($ticket)]);
    }

    /** ?by=day|worker|fault|state, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), RepairReport::BY, true) ? (string) $request->query('by') : RepairReport::BY[0];
        $cost = RepairReport::seesCost();
        $entry = ReportRegistry::find(RepairReport::REPORT);
        $report = RepairReport::report($business, $period, $by, $cost);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return RepairReport::respond($business, $request->user(), $entry, $period, $by, $cost, $report, $format);
        }

        return view('repairs::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'cost' => $cost, 'columns' => RepairReport::columns($by, $cost), 'rows' => array_map(fn (array $r) => RepairReport::cells($r, $by, $cost), $report['rows']), 'totals' => $report['sums'] === null ? null : RepairReport::cells($report['sums'], $by, $cost)]);
    }

    public function settings(): View
    {
        return view('repairs::settings', ['set' => RepairSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(RepairSettingsRequest $request): RedirectResponse
    {
        RepairSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.repairs.settings')->with('success', __('repairs.done.settings'));
    }

    /** @return array{0: array<string, mixed>, 1: string} */
    private function paper(Request $request): array
    {
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';

        return [PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper), $paper];
    }

    private function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }

    private function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
    }
}
