<?php

namespace App\Modules\FreeProjects\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeInvoices\Support\InvoiceList;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Requests\FreeClientRequest;
use App\Modules\FreeProjects\Support\Clients;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** M47.01 Clients: people and companies of M10 with what an invoice needs. Added by hand (batch 29). */
class FreeClientController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) (is_string($request->query('q')) ? $request->query('q') : ''));
        $clients = Clients::query($business)->when($search !== '', fn ($q) => $q->search($search))->orderBy('name')->orderBy('id')->paginate((int) FreeSettings::get('per_page'))->withQueryString();
        $ids = collect($clients->items())->map(fn (Party $p) => (string) $p->getKey())->all();
        $counts = Projects::seen($business)->whereIn('party_id', $ids)->groupBy('party_id')->toBase()->selectRaw("party_id, count(*) as every, count(*) filter (where state in ('planned', 'active', 'paused')) as running")->get()->keyBy('party_id');

        return view('free_projects::clients', ['clients' => $clients, 'details' => FreeClient::query()->whereIn('party_id', $ids)->get()->keyBy(fn (FreeClient $c) => (string) $c->party_id), 'counts' => $counts,
            'dues' => FreeProjectController::seesInvoices() ? self::dues() : [], 'search' => $search]);
    }

    public function create(): View
    {
        return $this->form(new Party, new FreeClient);
    }

    public function store(FreeClientRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $data = $request->validated();
            $party = DB::transaction(function () use ($data) {
                $party = Clients::find(CurrentBusiness::get(), $data);
                Clients::save($party, $data);

                return $party;
            });

            return $this->to($party);
        });
    }

    public function show(Party $freeParty): View
    {
        self::mine($freeParty);
        $business = CurrentBusiness::get();
        $projects = Projects::seen($business)->where('party_id', $freeParty->getKey())->with('operation')->orderByRaw("case state when 'active' then 0 when 'paused' then 1 when 'planned' then 2 when 'completed' then 3 else 4 end")->orderByDesc('starts_on')->limit(100)->get();

        return view('free_projects::client', ['party' => $freeParty, 'client' => FreeClient::of($freeParty), 'projects' => $projects, 'today' => FreeSettings::today(), 'seesPrice' => FreeProjectController::seesPrice(),
            'dues' => FreeProjectController::seesInvoices() ? (self::dues((string) $freeParty->getKey())[(string) $freeParty->getKey()] ?? []) : null]);
    }

    public function edit(Party $freeParty): View
    {
        self::mine($freeParty);

        return $this->form($freeParty, FreeClient::of($freeParty));
    }

    public function update(FreeClientRequest $request, Party $freeParty): RedirectResponse
    {
        self::mine($freeParty);

        return $this->trying(function () use ($request, $freeParty) {
            Clients::save($freeParty, $request->validated());

            return $this->to($freeParty);
        });
    }

    /** What clients owe on the invoices the member may see, by currency. @return array<string, array<string, int>> party id => currency => minor units */
    private static function dues(?string $partyId = null): array
    {
        return InvoiceList::due(CurrentBusiness::get(), $partyId)->groupBy(fn ($i) => (string) $i->party_id)->map(fn ($rows) => $rows->groupBy('currency')->map(fn ($r) => (int) $r->sum('due_minor'))->all())->all();
    }

    /** A customer of M10 of this business; another one is no client here until a project or a row is written. */
    private static function mine(Party $party): void
    {
        abort_unless(Clients::query(CurrentBusiness::get())->whereKey($party->getKey())->exists(), 404);
    }

    private function form(Party $party, FreeClient $client): View
    {
        return view('free_projects::client_form', ['party' => $party, 'client' => $client, 'currencies' => Fx::options()]);
    }

    private function to(Party $party): RedirectResponse
    {
        return redirect()->route('panel.free_clients.show', $party)->with('success', __('free_projects.done.client', ['name' => $party->name]));
    }
}
