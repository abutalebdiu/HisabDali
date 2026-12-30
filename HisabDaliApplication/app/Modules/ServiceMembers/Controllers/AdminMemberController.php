<?php

namespace App\Modules\ServiceMembers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceMembers\Models\MembershipPayment;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceMembers\Requests\MemberDecisionRequest;
use App\Modules\ServiceMembers\Requests\MemberSettingsRequest;
use App\Modules\ServiceMembers\Support\MemberException;
use App\Modules\ServiceMembers\Support\MemberOrders;
use App\Modules\ServiceMembers\Support\MemberSavings;
use App\Modules\ServiceMembers\Support\MemberSettings;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M81.16 Members of services for the admins (/admin/service_members): transaction IDs to compare, who is a member, money to give back by hand, and the rules of the membership. Added by hand (batch 48). */
class AdminMemberController extends Controller
{
    public const TABS = ['check', 'back', 'running', 'open', 'over', 'all'];

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        $tab = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : ($search === '' ? 'check' : 'all');

        return view('service_members::admin.index', [
            'rows' => $this->of($tab)->search($search)->with(['user', 'payments'])->orderBy('created_at', in_array($tab, ['check', 'back'], true) ? 'asc' : 'desc')->orderBy('id')->paginate((int) MemberSettings::get('per_page'))->withQueryString(),
            'tab' => $tab, 'search' => $search, 'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(), 'selling' => MemberSettings::selling(),
        ]);
    }

    public function show(string $membership): View
    {
        $row = ServiceMembership::query()->with(['user', 'payments.decider', 'payments.onlinePayment.refunds', 'backBy'])->findOrFail($membership);

        return view('service_members::admin.show', ['order' => $row, 'pending' => $row->waiting(), 'unused' => $row->isPaid() && $row->back_state === null ? MemberOrders::unused($row) : null, 'saved' => $row->isPaid() ? MemberSavings::sum($row) : null]);
    }

    public function approve(MemberDecisionRequest $request, string $membership): RedirectResponse
    {
        $data = $request->validated();

        return $this->act($membership, 'approved', fn (ServiceMembership $row) => MemberOrders::approve($this->pending($row), Money::toPaisa((string) $data['amount_received']), $data['note'] ?? null, $data['txn_id_corrected'] ?? null, (string) $request->user('admin')->getKey()));
    }

    public function reject(MemberDecisionRequest $request, string $membership): RedirectResponse
    {
        return $this->act($membership, 'rejected', fn (ServiceMembership $row) => MemberOrders::reject($this->pending($row), (string) $request->validated('reject_reason'), (string) $request->user('admin')->getKey()));
    }

    public function end(MemberDecisionRequest $request, string $membership): RedirectResponse
    {
        return $this->act($membership, 'ended', fn (ServiceMembership $row) => MemberOrders::end($row, (string) $request->validated('end_reason'), (int) $request->validated('seen'), (string) $request->user('admin')->getKey()));
    }

    public function giveBack(MemberDecisionRequest $request, string $membership): RedirectResponse
    {
        return $this->act($membership, 'back_done', fn (ServiceMembership $row) => MemberOrders::gaveBack($row, (string) $request->validated('reference'), (string) $request->user('admin')->getKey()));
    }

    public function settings(): View
    {
        return view('service_members::admin.settings', ['settings' => MemberSettings::all(), 'fee' => MemberSettings::feePaisa(), 'providers' => MemberSettings::providers(), 'selling' => MemberSettings::selling()]);
    }

    public function saveSettings(MemberSettingsRequest $request): RedirectResponse
    {
        MemberSettings::save($request->values());

        return redirect()->route('admin.service_members.settings')->with('success', __('service_members.settings.saved'));
    }

    // -------------------------------------------------------------- inside

    /** @throws MemberException decided */
    private function pending(ServiceMembership $row): MembershipPayment
    {
        return $row->waiting() ?? throw new MemberException('decided');
    }

    private function act(string $id, string $done, Closure $step): RedirectResponse
    {
        $row = ServiceMembership::query()->with('payments')->findOrFail($id);
        $to = redirect()->route('admin.service_members.show', $row);

        try {
            $step($row);
        } catch (MemberException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('service_members.done.'.$done));
    }

    /** @return Builder<ServiceMembership> */
    private function of(string $tab): Builder
    {
        $waits = fn ($q) => $q->where('status', MembershipPayment::PENDING);
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        return match ($tab) {
            'check' => ServiceMembership::query()->where('state', ServiceMembership::OPEN)->whereHas('payments', $waits),
            'back' => ServiceMembership::query()->where('back_state', ServiceMembership::DUE),
            // Also one that was bought ahead.
            'running' => ServiceMembership::query()->where('state', ServiceMembership::PAID)->whereRaw('coalesce(ended_on, ends_on) >= greatest(starts_on, ?::date)', [$today]),
            'open' => ServiceMembership::query()->where('state', ServiceMembership::OPEN)->whereDoesntHave('payments', $waits),
            'over' => ServiceMembership::query()->where(fn ($q) => $q->where('state', ServiceMembership::CANCELLED)->orWhere(fn ($w) => $w->where('state', ServiceMembership::PAID)->whereRaw('coalesce(ended_on, ends_on) < greatest(starts_on, ?::date)', [$today]))),
            default => ServiceMembership::query(),
        };
    }
}
