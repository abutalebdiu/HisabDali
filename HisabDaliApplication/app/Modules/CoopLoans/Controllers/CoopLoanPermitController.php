<?php

namespace App\Modules\CoopLoans\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopLoans\Requests\PermitRequest;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\CoopLoans\Support\LoanPermits;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M49.03 /admin/coop_loans: the legal papers without which no association lends to its members. No name of a member and no sum is shown here. Added by hand (batch 30). */
class CoopLoanPermitController extends Controller
{
    private const FILTERS = ['all', 'open', 'ended', 'shut', 'none'];

    public function index(Request $request): View
    {
        $today = CoopSettings::today();
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $filter = in_array($request->query('show'), self::FILTERS, true) ? (string) $request->query('show') : 'all';
        $open = fn ($q) => $q->from('coop_loan_permits')->whereColumn('coop_loan_permits.business_id', 'businesses.id')->whereNull('shut_at')->selectRaw('1');
        $valid = fn ($q) => $open($q)->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', $today));
        $any = fn ($q) => $q->from('coop_loan_permits')->whereColumn('coop_loan_permits.business_id', 'businesses.id')->selectRaw('1');

        $rows = Business::query()->whereHas('modules', fn ($q) => $q->where('module', 'M49')->where('enabled', true))
            ->when($words !== '', fn ($q) => $q->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%']))
            ->when($filter === 'open', fn ($q) => $q->whereExists($valid))
            ->when($filter === 'ended', fn ($q) => $q->whereExists($open)->whereNotExists($valid))
            ->when($filter === 'shut', fn ($q) => $q->whereExists($any)->whereNotExists($open))
            ->when($filter === 'none', fn ($q) => $q->whereNotExists($any))
            ->orderBy('name')->orderBy('id')->paginate(50)->withQueryString();
        $ids = collect($rows->items())->map(fn (Business $b) => (string) $b->getKey())->all();

        return view('coop_loans::admin.index', [
            'platform' => LoanPermits::current(null), 'past' => CoopLoanPermit::query()->whereNull('business_id')->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(), 'rows' => $rows, 'words' => $words, 'filter' => $filter, 'filters' => self::FILTERS, 'today' => $today, 'may' => self::may(),
            // The newest paper of each: the open one, or the last that was shut.
            'papers' => CoopLoanPermit::query()->whereIn('business_id', $ids)->orderByRaw('shut_at IS NOT NULL DESC')->orderBy('created_at')->get()->keyBy('business_id'),
        ]);
    }

    public function show(string $business): View
    {
        $row = self::association($business);

        return view('coop_loans::admin.show', [
            'business' => $row, 'platform' => LoanPermits::current(null), 'permit' => LoanPermits::current((string) $row->getKey()), 'history' => CoopLoanPermit::query()->where('business_id', $row->getKey())->with(['opener:id,name', 'shutter:id,name'])->latest()->latest('id')->get(),
            'open' => LoanGate::open($row), 'set' => CoopSettings::of($row), 'today' => CoopSettings::today(), 'may' => self::may(),
            'running' => CoopLoan::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->whereHas('loan', fn ($q) => $q->where('status', 'active'))->count(),
        ]);
    }

    public function openPlatform(PermitRequest $request): RedirectResponse
    {
        // An opinion names no last day of its own; it counts until it is shut.
        return $this->trying(fn () => LoanPermits::open(null, $request->validated() + ['no_end' => true], self::admin()), redirect()->route('admin.coop_loans.index'), 'opened');
    }

    public function open(PermitRequest $request, string $business): RedirectResponse
    {
        $row = self::association($business);

        return $this->trying(fn () => LoanPermits::open($row, $request->validated(), self::admin()), redirect()->route('admin.coop_loans.show', $row), 'opened');
    }

    public function shut(Request $request, string $permit): RedirectResponse
    {
        $row = CoopLoanPermit::query()->findOrFail($permit);
        $to = $row->business_id === null ? redirect()->route('admin.coop_loans.index') : redirect()->route('admin.coop_loans.show', $row->business_id);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('coop_loan_permits.fields.reason')])['reason'];

        return $this->trying(fn () => LoanPermits::shut($row, $reason, self::admin()), $to, 'shut');
    }

    private static function association(string $id): Business
    {
        return Business::query()->whereHas('modules', fn ($q) => $q->where('module', 'M49')->where('enabled', true))->findOrFail($id);
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    private static function may(): bool
    {
        return Access::allows('admin.coop_loan.update');
    }

    /** @param Closure(): CoopLoanPermit $do */
    private function trying(Closure $do, RedirectResponse $to, string $done): RedirectResponse
    {
        try {
            $do();
        } catch (CoopException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('coop_loan_permits.done.'.$done));
    }
}
