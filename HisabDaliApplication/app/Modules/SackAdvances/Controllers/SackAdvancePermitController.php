<?php

namespace App\Modules\SackAdvances\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Modules\SackAdvances\Models\SackAdvancePermit;
use App\Modules\SackAdvances\Requests\PermitRequest;
use App\Modules\SackAdvances\Support\AdvanceException;
use App\Modules\SackAdvances\Support\AdvanceGate;
use App\Modules\SackAdvances\Support\AdvancePermits;
use App\Modules\SackAdvances\Support\AdvanceSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M61.04 /admin/sack_advances: the lawyer's opinion and the licences of lenders, without which no advance against sacks is written. No name of a farmer and no sum is shown here. On the pattern of CoopLoanPermitController. Added by hand (batch 37). */
class SackAdvancePermitController extends Controller
{
    private const FILTERS = ['all', 'open', 'ended', 'none'];

    public function index(Request $request): View
    {
        $today = AdvanceSettings::today();
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $filter = in_array($request->query('show'), self::FILTERS, true) ? (string) $request->query('show') : 'all';
        $open = fn ($q) => $q->from('sack_advance_permits')->whereColumn('sack_advance_permits.business_id', 'businesses.id')->whereNull('shut_at')->selectRaw('1');
        $valid = fn ($q) => $open($q)->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', $today));

        $rows = self::storages()->when($words !== '', fn ($q) => $q->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%']))
            ->when($filter === 'open', fn ($q) => $q->whereExists($valid))
            ->when($filter === 'ended', fn ($q) => $q->whereExists($open)->whereNotExists($valid))
            ->when($filter === 'none', fn ($q) => $q->whereNotExists($open))
            ->orderBy('name')->orderBy('id')->paginate(50)->withQueryString();
        $ids = collect($rows->items())->map(fn (Business $b) => (string) $b->getKey())->all();

        return view('sack_advances::admin.index', [
            'platform' => AdvancePermits::platform(), 'past' => SackAdvancePermit::query()->whereNull('business_id')->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(), 'rows' => $rows, 'words' => $words, 'filter' => $filter, 'filters' => self::FILTERS, 'today' => $today, 'may' => self::may(),
            'papers' => SackAdvancePermit::query()->notShut()->whereIn('business_id', $ids)->with('lender')->orderBy('created_at')->get()->groupBy('business_id'),
        ]);
    }

    public function show(string $business): View
    {
        $row = self::storages()->findOrFail($business);
        $all = SackAdvancePermit::query()->where('business_id', $row->getKey())->with(['lender', 'opener:id,name', 'shutter:id,name'])->latest()->latest('id')->get();

        return view('sack_advances::admin.show', [
            'business' => $row, 'platform' => AdvancePermits::platform(), 'permits' => $all->whereNull('shut_at'), 'history' => $all->whereNotNull('shut_at'), 'open' => AdvanceGate::open($row), 'today' => AdvanceSettings::today(), 'may' => self::may(),
            'running' => SackAdvance::query()->withoutGlobalScope('business')->where('business_id', $row->getKey())->whereNull('undone_at')->whereNull('closed_on')->count(),
        ]);
    }

    public function openPlatform(PermitRequest $request): RedirectResponse
    {
        // An opinion names no last day of its own; it counts until it is shut.
        return $this->trying(fn () => AdvancePermits::open(null, $request->validated() + ['no_end' => true], self::admin()), redirect()->route('admin.sack_advances.index'), 'opened');
    }

    public function open(PermitRequest $request, string $business): RedirectResponse
    {
        $row = self::storages()->findOrFail($business);

        return $this->trying(fn () => AdvancePermits::open($row, $request->validated(), self::admin()), redirect()->route('admin.sack_advances.show', $row), 'opened');
    }

    public function shut(Request $request, string $permit): RedirectResponse
    {
        $row = SackAdvancePermit::query()->findOrFail($permit);
        $to = $row->business_id === null ? redirect()->route('admin.sack_advances.index') : redirect()->route('admin.sack_advances.show', $row->business_id);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('sack_advance_permits.fields.reason')])['reason'];

        return $this->trying(fn () => AdvancePermits::shut($row, $reason, self::admin()), $to, 'shut');
    }

    /** Businesses with the module of a rice mill and cold storage on. @return \Illuminate\Database\Eloquent\Builder<Business> */
    private static function storages(): \Illuminate\Database\Eloquent\Builder
    {
        return Business::query()->whereHas('modules', fn ($q) => $q->where('module', 'M61')->where('enabled', true));
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    private static function may(): bool
    {
        return Access::allows('admin.sack_advance.update');
    }

    /** @param Closure(): SackAdvancePermit $do */
    private function trying(Closure $do, RedirectResponse $to, string $done): RedirectResponse
    {
        try {
            $do();
        } catch (AdvanceException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('sack_advance_permits.done.'.$done));
    }
}
