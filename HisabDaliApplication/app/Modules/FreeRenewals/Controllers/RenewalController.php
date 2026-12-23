<?php

namespace App\Modules\FreeRenewals\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Document;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\FreeProjects\Models\FreeClient;
use App\Modules\FreeProjects\Support\Clients;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\FreeRenewals\Models\FreeRenewalStep;
use App\Modules\FreeRenewals\Requests\RenewalRequest;
use App\Modules\FreeRenewals\Support\ClientText;
use App\Modules\FreeRenewals\Support\Renewals;
use App\Modules\FreeRenewals\Support\RenewalSettings;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.05 Domains, hosting and the like of clients: what ends soon, renewing it, its history. Added by hand (batch 29). */
class RenewalController extends Controller
{
    /** soon: over, or over soon; ended: not renewed any more. */
    private const VIEWS = ['soon', 'all', 'over', 'ended'];

    public function index(Request $request): View
    {
        $business = self::business();
        $view = in_array($request->query('view'), self::VIEWS, true) ? (string) $request->query('view') : 'soon';
        $kind = in_array($request->query('kind'), RenewalSettings::kinds(), true) ? (string) $request->query('kind') : null;
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? Party::query()->find($request->query('party')) : null;
        $today = FreeSettings::today();
        $soon = \Carbon\CarbonImmutable::parse($today)->addDays((int) RenewalSettings::get('soon_days'))->toDateString();
        $all = Renewals::seen($business);

        return view('free_renewals::index', [
            'renewals' => (clone $all)->with(['party', 'project'])->when($view === 'ended', fn ($q) => $q->where('state', FreeRenewal::ENDED), fn ($q) => $q->active())->when($view === 'soon' && $search === '' && $party === null, fn ($q) => $q->where('ends_on', '<=', $soon))->when($view === 'over', fn ($q) => $q->where('ends_on', '<', $today))
                ->when($kind, fn ($q) => $q->where('kind', $kind))->when($party, fn ($q) => $q->where('party_id', $party->getKey()))->search($search)->orderBy('ends_on')->orderBy('name')->orderBy('id')->paginate((int) RenewalSettings::get('per_page'))->withQueryString(),
            'counts' => ['soon' => (clone $all)->active()->where('ends_on', '<=', $soon)->count(), 'over' => (clone $all)->active()->where('ends_on', '<', $today)->count(), 'all' => (clone $all)->active()->count(), 'ended' => (clone $all)->where('state', FreeRenewal::ENDED)->count()],
            'view' => $view, 'kind' => $kind, 'search' => $search, 'party' => $party, 'kinds' => self::kinds(), 'today' => $today, 'notice' => RenewalSettings::notice($business), 'days' => RenewalSettings::days($business), 'daysText' => ExpiryMath::daysText(RenewalSettings::days($business)),
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;
        $project = is_string($request->query('project')) && Str::isUuid($request->query('project')) ? Projects::seen($business)->find($request->query('project')) : null;

        return view('free_renewals::form', ['renewal' => null, 'party' => $project === null ? $party : (string) $project->party_id, 'project' => $project === null ? null : (string) $project->getKey(), 'formKey' => (string) Str::uuid()] + $this->pickers($business));
    }

    public function store(RenewalRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $renewal = Renewals::add(self::business(), $this->data($request) + ['form_key' => strtolower((string) $request->validated('form_key'))], (string) $request->user()->getKey());
            $renewal->wasRecentlyCreated && $this->paper($request, $renewal);

            return redirect()->route('panel.free_renewals.show', $renewal)->with('success', __('free_renewals.done.added', ['name' => $renewal->name]));
        }, route('panel.free_renewals.create'));
    }

    public function show(FreeRenewal $renewal): View
    {
        $business = self::business();
        $this->mine($renewal)->load(['party', 'project']);
        $lang = FreeClient::of($renewal->party)->paperLang();
        $accounts = $this->mayExpense($renewal) ? MoneyAccounts::options() : [];

        return view('free_renewals::show', [
            'renewal' => $renewal, 'steps' => $renewal->steps()->with(['voucher', 'invoice', 'creator'])->orderByDesc('until_on')->orderByDesc('created_at')->limit(50)->get(), 'next' => Renewals::next($renewal), 'today' => FreeSettings::today(), 'formKey' => (string) Str::uuid(),
            'accounts' => $accounts, 'account' => $accounts === [] ? null : WageBook::defaultPaymentAccount($accounts), 'mayDraft' => $renewal->price_minor !== null && Access::allows('service.freelance.invoice.create'), 'mayPaper' => $this->mayPaper($renewal), 'papersOn' => ModuleSwitch::on($business, 'core.document'),
            'texts' => [$lang => ClientText::of($renewal, $business, $lang), $lang === 'bn' ? 'en' : 'bn' => ClientText::of($renewal, $business, $lang === 'bn' ? 'en' : 'bn')], 'twice' => $this->remindedTwice($renewal), 'notice' => RenewalSettings::notice($business), 'days' => RenewalSettings::days($business),
            'mayUndo' => Access::allows('service.freelance.renewal.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse()),
        ]);
    }

    public function edit(FreeRenewal $renewal): View
    {
        $this->mine($renewal);

        return view('free_renewals::form', ['renewal' => $renewal, 'party' => (string) $renewal->party_id, 'project' => $renewal->project_id, 'formKey' => null] + $this->pickers(self::business(), $renewal));
    }

    public function update(RenewalRequest $request, FreeRenewal $renewal): RedirectResponse
    {
        $this->mine($renewal);

        return $this->doing(function () use ($request, $renewal) {
            Renewals::change($renewal, $this->data($request, $renewal));

            return redirect()->route('panel.free_renewals.show', $renewal)->with('success', __('free_renewals.done.saved'));
        }, route('panel.free_renewals.edit', $renewal));
    }

    /** Renewed, in one press: the new last day, and on wish the cost and a draft invoice. */
    public function renew(RenewalRequest $request, FreeRenewal $renewal): RedirectResponse
    {
        $this->mine($renewal);

        return $this->doing(function () use ($request, $renewal) {
            $v = $request->validated();
            $paisa = (int) $request->minor('cost');
            abort_if($paisa > 0 && ! Access::allows('core.ledger.expense.create'), 403);
            abort_if($request->boolean('draft') && ! Access::allows('service.freelance.invoice.create'), 403);
            $step = Renewals::renew($renewal, ['until' => $v['until'], 'day' => $v['day'], 'key' => strtolower((string) $v['form_key']), 'note' => $v['note'] ?? null], $paisa > 0 ? ['paisa' => $paisa, 'account_id' => (string) $v['account_id']] : null, $request->boolean('draft'), (string) $request->user()->getKey());
            $step->wasRecentlyCreated && $this->paper($request, $renewal);

            return redirect()->route('panel.free_renewals.show', $renewal)->with('success', __('free_renewals.done.renewed', ['name' => $renewal->name, 'date' => Display::date($step->until_on)]));
        }, route('panel.free_renewals.show', $renewal).'#renew');
    }

    public function undo(RenewalRequest $request, FreeRenewalStep $step): RedirectResponse
    {
        $renewal = $this->mine($step->renewal);

        return $this->doing(function () use ($request, $step, $renewal) {
            VoucherAccess::assertMayTakeBack();
            $done = Renewals::undo($step, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.free_renewals.show', $renewal)->with('success', __('free_renewals.done.'.($done->invoice_id === null ? 'undone' : 'undone_invoice')));
        }, route('panel.free_renewals.show', $renewal).'#history');
    }

    public function end(RenewalRequest $request, FreeRenewal $renewal): RedirectResponse
    {
        $this->mine($renewal);
        $end = $request->boolean('end');
        Renewals::end($renewal, $end, $request->validated('reason'));

        return redirect()->route('panel.free_renewals.show', $renewal)->with('success', __('free_renewals.done.'.($end ? 'ended' : 'reopened'), ['name' => $renewal->name]));
    }

    public function settings(RenewalRequest $request): RedirectResponse
    {
        FreeSettings::save(self::business(), ['renewal_notice' => $request->boolean('renewal_notice'), 'renewal_days' => $request->reminderDays()]);

        return redirect()->route('panel.free_renewals.index')->with('success', __('free_renewals.done.saved'));
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, string $back): RedirectResponse
    {
        try {
            return $do();
        } catch (FreeException|PostingException|VoucherException $e) {
            [$field, $words] = $e instanceof FreeException ? [$e->field, $e->userMessage()] : ['form', (string) Vouchers::message($e)];

            return redirect()->to($back)->withInput()->withErrors([$field => $words]);
        }
    }

    /** One the member may see, else 404. */
    private function mine(FreeRenewal $renewal): FreeRenewal
    {
        Renewals::seen(self::business())->findOrFail($renewal->getKey());

        return $renewal;
    }

    /** @return array<string, string> */
    private static function kinds(): array
    {
        return collect(RenewalSettings::kinds())->mapWithKeys(fn (string $k) => [$k => (string) __('free_renewals.kinds.'.$k)])->all();
    }

    /** @return array<string, mixed> */
    private function pickers(Business $business, ?FreeRenewal $keep = null): array
    {
        return ['clients' => Clients::options($business, $keep === null ? null : (string) $keep->party_id), 'projects' => Projects::options($business, $keep?->project_id === null ? null : (string) $keep->project_id), 'kinds' => self::kinds(),
            'mayPaper' => $keep === null && ModuleSwitch::on($business, 'core.document') && Access::allows('core.document.document.create') && Access::allows('core.party.party.view')];
    }

    /** @return array<string, mixed> */
    private function data(RenewalRequest $request, ?FreeRenewal $renewal = null): array
    {
        // A project the member may not see is not taken, unless it stands there already.
        $project = $request->validated('project_id');
        filled($project) && $project !== $renewal?->project_id && Projects::seen(self::business())->findOrFail($project);

        return $request->safe()->only(['party_id', 'project_id', 'kind', 'name', 'provider', 'payer', 'ends_on', 'months', 'cost_currency', 'price_currency', 'notes']) + ['auto_renew' => $request->boolean('auto_renew'), 'cost_minor' => $request->minor('cost'), 'price_minor' => $request->minor('price')];
    }

    private function mayExpense(FreeRenewal $renewal): bool
    {
        return $renewal->isActive() && $renewal->payer === FreeRenewal::US && Access::allows('service.freelance.renewal.manage') && Access::allows('core.ledger.expense.create');
    }

    private function mayPaper(FreeRenewal $renewal): bool
    {
        return ModuleSwitch::on(self::business(), 'core.document') && Access::allows('core.document.document.create') && DocumentOwners::canView($renewal->party) && DocumentOwners::acceptsNew($renewal->party);
    }

    private function paper(RenewalRequest $request, FreeRenewal $renewal): void
    {
        $file = $request->file('paper');
        $file instanceof UploadedFile && $this->mayPaper($renewal->loadMissing('party')) && Renewals::paper($renewal, $file, (string) ($request->validated('day') ?? FreeSettings::today()));
    }

    /** A paper of the same client in M34 with a last day of its own and this name: it would remind too. */
    private function remindedTwice(FreeRenewal $renewal): ?Document
    {
        if (! ModuleSwitch::on(self::business(), 'core.document') || ! DocumentOwners::canView($renewal->party)) {
            return null;
        }

        $like = '%'.addcslashes(mb_strtolower($renewal->name), '%_\\').'%';

        return Document::forOwner($renewal->party)->current()->where('expiry_watch', true)->whereNotNull('expires_on')->where(fn ($q) => $q->whereRaw('lower(title) like ?', [$like])->orWhereRaw('lower(number) like ?', [$like]))->first();
    }
}
