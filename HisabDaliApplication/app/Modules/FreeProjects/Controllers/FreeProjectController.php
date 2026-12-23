<?php

namespace App\Modules\FreeProjects\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Requests\FreeProjectRequest;
use App\Modules\FreeProjects\Support\Clients;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeProjects\Support\ToBill;
use App\Modules\FreeTime\Models\FreeTime;
use App\Modules\FreeTime\Support\Time;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.01 The projects of a freelancer: lists, one project, form, steps, price, and the draft of an invoice. Added by hand (batch 29). */
class FreeProjectController extends Controller
{
    use SaysNo;

    /** The lists of the first page. */
    public const LISTS = ['running', 'late', 'bill', 'planned', 'handed', 'cancelled'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = FreeSettings::today();
        $lists = self::seesPrice() ? self::LISTS : array_values(array_diff(self::LISTS, ['bill']));
        $show = in_array($request->query('show'), $lists, true) ? (string) $request->query('show') : 'running';
        $search = trim((string) (is_string($request->query('q')) ? $request->query('q') : ''));
        // A search looks through all of them.
        $projects = Projects::seen($business)->with(['party', 'operation'])->when($search !== '', fn (Builder $q) => $q->search($search), fn (Builder $q) => self::inList($q, $show, $business, $today))
            ->orderByRaw(in_array($show, ['handed', 'cancelled'], true) ? 'free_projects.updated_at desc' : 'free_projects.ends_on asc nulls last')->orderBy('free_projects.name')->orderBy('free_projects.id')->paginate((int) FreeSettings::get('per_page'))->withQueryString();

        return view('free_projects::index', ['projects' => $projects, 'sums' => self::seesInvoices() ? Invoices::figuresMany($projects->items()) : [], 'lists' => $lists, 'show' => $show, 'search' => $search, 'today' => $today,
            'counts' => self::counts($business, $today, $lists), 'any' => FreeProject::query()->exists(), 'seesPrice' => self::seesPrice()]);
    }

    public function create(Request $request): View
    {
        $project = (new FreeProject)->forceFill(['kind' => FreeProject::FIXED, 'currency' => Fx::TAKA, 'starts_on' => FreeSettings::today()]);

        // From the page of a client: his own currency is proposed.
        if (Str::isUuid($id = $request->query('client')) && ($party = Clients::query(CurrentBusiness::get())->find($id)) !== null) {
            $project->forceFill(['party_id' => $party->getKey(), 'currency' => FreeClient::of($party)->currency]);
        } elseif (($last = FreeProject::query()->latest('created_at')->value('currency')) !== null) {
            $project->currency = $last;
        }

        return $this->form($project);
    }

    public function store(FreeProjectRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $project = Projects::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return $this->to($project, 'created', ['name' => $project->name]);
        });
    }

    public function show(FreeProject $freeProject): View
    {
        self::mine($freeProject);
        $freeProject->load(['party', 'operation', 'milestones', 'people.membership', 'people.party']);
        $manage = Access::allows(Projects::MANAGE);
        $minutes = (int) FreeTime::query()->where('project_id', $freeProject->getKey())->when($freeProject->kind === FreeProject::MONTHLY, fn ($q) => $q->where('on_day', '>=', substr(FreeSettings::today(), 0, 8).'01'))->sum('minutes');

        return view('free_projects::show', [
            'project' => $freeProject, 'toBill' => self::seesPrice() && $freeProject->isOpen() ? ToBill::of($freeProject) : null, 'minutes' => $minutes,
            'byPerson' => Access::allows(Time::MANAGE) ? FreeTime::query()->where('project_id', $freeProject->getKey())->groupBy('person_name')->orderByRaw('sum(minutes) desc')->selectRaw('person_name, sum(minutes) as minutes')->pluck('minutes', 'person_name') : null,
            'changes' => self::seesPrice() ? $freeProject->priceChanges : collect(), 'steps' => $manage ? Projects::steps($freeProject) : [], 'booked' => $manage && Projects::isBooked($freeProject), 'manage' => $manage, 'seesPrice' => self::seesPrice(), 'today' => FreeSettings::today(), 'milestoneKey' => (string) Str::uuid(),
        ]);
    }

    public function edit(FreeProject $freeProject): View|RedirectResponse
    {
        self::mine($freeProject);

        if (! $freeProject->isOpen()) {
            return redirect()->route('panel.free_projects.show', $freeProject)->with('error', __('free_projects.errors.over', ['state' => $freeProject->stateLabel()]));
        }

        return $this->form($freeProject->load(['party', 'operation', 'people']));
    }

    public function update(FreeProjectRequest $request, FreeProject $freeProject): RedirectResponse
    {
        self::mine($freeProject);

        return $this->trying(function () use ($request, $freeProject) {
            $project = Projects::update($freeProject, $request->details(), (string) $request->user()->getKey());

            return $this->to($project, 'updated', ['name' => $project->name]);
        });
    }

    public function move(Request $request, FreeProject $freeProject): RedirectResponse
    {
        self::mine($freeProject);
        $data = $request->validate(['to' => ['required', 'string', 'in:'.implode(',', FreeProject::STATES)], 'on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'], 'reason' => ['nullable', 'string', 'max:250'], 'sure' => ['nullable', 'boolean']], attributes: (array) __('free_projects.move.fields'));
        $data['reason'] = BanglaInput::text($data['reason'] ?? null);

        return $this->trying(function () use ($request, $freeProject, $data) {
            $project = Projects::move($freeProject, $data['to'], $data, (string) $request->user()->getKey());

            return $this->to($project, 'moved', ['name' => $project->name, 'state' => $project->stateLabel()]);
        });
    }

    public function reprice(Request $request, FreeProject $freeProject): RedirectResponse
    {
        self::mine($freeProject);
        $request->merge(['new_price' => BanglaInput::number($request->input('new_price')), 'price_reason' => BanglaInput::text($request->input('price_reason'))]);
        $data = $request->validate(['new_price' => ['required', ...FieldRules::money(), 'max:999999999'], 'price_reason' => ['nullable', 'string', 'max:250']], attributes: ['new_price' => __('free_projects.fields.price'), 'price_reason' => __('free_projects.price.reason')]);

        return $this->trying(function () use ($request, $freeProject, $data) {
            Projects::reprice($freeProject, ['minor' => Fx::minor($data['new_price']), 'reason' => $data['price_reason'] ?? null], (string) $request->user()->getKey());

            return $this->to($freeProject, 'price', []);
        });
    }

    /** What stands on no invoice yet. */
    public function bill(Request $request, FreeProject $freeProject): View|RedirectResponse
    {
        self::mine($freeProject);
        $until = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('until')) === 1 && strtotime((string) $request->query('until')) !== false ? (string) $request->query('until') : FreeSettings::today();
        $freeProject->load(['party', 'operation']);
        $settings = FreeSettings::of(CurrentBusiness::get());

        return view('free_projects::bill', ['project' => $freeProject, 'ready' => ToBill::of($freeProject, $until), 'until' => $until, 'today' => FreeSettings::today(), 'round' => (int) $settings['round_minutes'], 'formKey' => old('form_key', (string) Str::uuid()),
            'waiting' => $settings['approve_first'] ? (int) FreeTime::query()->where('project_id', $freeProject->getKey())->where('billable', true)->whereNull('invoice_id')->whereNull('approved_at')->sum('minutes') : 0]);
    }

    public function makeBill(Request $request, FreeProject $freeProject): RedirectResponse
    {
        self::mine($freeProject);
        $data = $request->validate(['form_key' => ['required', 'uuid'], 'milestones' => ['nullable', 'array', 'max:60'], 'milestones.*' => ['uuid'], 'months' => ['nullable', 'array', 'max:60'], 'months.*' => ['date_format:Y-m-d'], 'time' => ['nullable', 'boolean'],
            'until' => ['nullable', 'date_format:Y-m-d'], 'how' => ['nullable', 'in:one,day'], 'rest' => ['nullable', 'boolean']]);

        return $this->trying(function () use ($request, $freeProject, $data) {
            $invoice = ToBill::draft($freeProject, ['one_line' => ($data['how'] ?? 'one') === 'one'] + $data, (string) $request->user()->getKey());

            return redirect()->route('panel.free_invoices.show', $invoice)->with('success', __('free_projects.done.draft'));
        });
    }

    public function settings(): View
    {
        return view('free_projects::settings', ['settings' => FreeSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['round_minutes' => ['required', 'integer', 'in:'.implode(',', (array) FreeSettings::get('round_minutes'))]], attributes: ['round_minutes' => __('free_projects.settings.round_minutes')]);
        FreeSettings::save(CurrentBusiness::get(), ['own_projects' => $request->boolean('own_projects'), 'approve_first' => $request->boolean('approve_first'), 'round_minutes' => (int) $data['round_minutes']]);

        return redirect()->route('panel.free_projects.settings')->with('success', __('free_projects.done.settings'));
    }

    /** What was agreed with the client is seen by who keeps the projects, the invoices or the profit. */
    public static function seesPrice(): bool
    {
        return Access::allowsAny([Projects::MANAGE, 'service.freelance.invoice.view', 'service.freelance.profit.view']);
    }

    public static function seesInvoices(): bool
    {
        return Access::allows('service.freelance.invoice.view');
    }

    private static function mine(FreeProject $project): void
    {
        abort_unless(Projects::mayUse($project), 404);
    }

    private static function inList(Builder $query, string $list, Business $business, string $today): Builder
    {
        return match ($list) {
            'late' => $query->inState(...FreeProject::TO_DO)->where('free_projects.ends_on', '<', $today),
            'bill' => ToBill::scope($query, $business, $today),
            'planned' => $query->inState(FreeProject::PLANNED),
            'handed' => $query->inState(FreeProject::COMPLETED),
            'cancelled' => $query->inState(FreeProject::CANCELLED),
            default => $query->inState(FreeProject::ACTIVE, FreeProject::PAUSED),
        };
    }

    /** @param list<string> $lists @return array<string, int> */
    private static function counts(Business $business, string $today, array $lists): array
    {
        return array_map(fn (string $list) => self::inList(Projects::seen($business), $list, $business, $today)->count(), array_combine($lists, $lists));
    }

    private function form(FreeProject $project): View
    {
        $business = CurrentBusiness::get();
        [$members, $people] = $project->exists ? [$project->people->pluck('membership_id')->filter()->map(strval(...))->values()->all(), $project->people->pluck('party_id')->filter()->map(strval(...))->values()->all()] : [[], []];

        return view('free_projects::form', ['project' => $project, 'clients' => Clients::options($business, $project->party_id), 'members' => $members, 'memberList' => Projects::members($business, $members), 'people' => $people, 'peopleList' => Projects::teamPeople($business, $people), 'formKey' => old('form_key', (string) Str::uuid())]);
    }

    /** @param array<string, string> $values */
    private function to(FreeProject $project, string $message, array $values): RedirectResponse
    {
        return redirect()->route('panel.free_projects.show', $project)->with('success', __('free_projects.done.'.$message, $values));
    }
}
