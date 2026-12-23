<?php

namespace App\Modules\IdentityChecks\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Models\IdentityPaper;
use App\Modules\IdentityChecks\Requests\IdentityReasonRequest;
use App\Modules\IdentityChecks\Requests\IdentitySettingsRequest;
use App\Modules\IdentityChecks\Requests\IdentityVerifyRequest;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\IdentityChecks\Support\IdentityException;
use App\Modules\IdentityChecks\Support\IdentityPapers;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M80.13 HisabDali looks at NID and face and gives, refuses or ends the mark. Each opened check and each picture is in the change log. Added by hand (batch 22). */
class IdentityCheckController extends Controller
{
    /** The tabs: the four states, those whose account changed since, and those whose NID is on another account's mark. */
    private const TABS = [...IdentityCheck::STATES, 'changed', 'nid_used'];

    public function index(Request $request): View
    {
        $counts = IdentityCheck::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $counts = array_map(fn ($s) => (int) ($counts[$s] ?? 0), array_combine(IdentityCheck::STATES, IdentityCheck::STATES))
            + ['changed' => $this->under('changed')->count(), 'nid_used' => $this->under('nid_used')->count()];
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : IdentityCheck::WAITING;
        $search = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $checks = $this->find($this->under($tab), $search)->with('user')->orderBy('sent_at', $tab === IdentityCheck::WAITING ? 'asc' : 'desc')->orderBy('number')->paginate((int) IdentitySettings::get('per_page'))->withQueryString();

        return view('identity_checks::admin.index', ['checks' => $checks, 'tab' => $tab, 'counts' => $counts, 'search' => $search]);
    }

    public function show(IdentityCheck $check): Response
    {
        $check->load(['user', 'papers', 'decider']);
        // Name and birth date stand on the page: whoever opens it is written down.
        $check->name !== null && Audit::record('admin.identity_check.viewed', $check, summary: __('identity_checks.audit.viewed', ['number' => $check->number], 'bn'), business: false);

        return response()->view('identity_checks::admin.show', [
            'check' => $check, 'same' => IdentityChecks::sameNid($check), 'changed' => IdentityChecks::changed($check), 'own' => (string) $check->user_id === (string) request()->user('admin')->getKey(),
            'papers' => $check->papers->keyBy('kind'),
            'before' => IdentityCheck::query()->where('user_id', $check->user_id)->whereKeyNot($check->getKey())->orderByDesc('sent_at')->limit(20)->get(),
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function paper(IdentityCheck $check, string $kind): Response
    {
        $paper = IdentityPaper::query()->where('identity_check_id', $check->getKey())->where('kind', $kind)->first();
        $paper !== null && Audit::record('admin.identity_check.paper_viewed', $check, summary: __('identity_checks.audit.paper_viewed', ['number' => $check->number, 'paper' => __('identity_checks.papers.'.$kind, [], 'bn')], 'bn'), meta: ['kind' => $kind], business: false);

        return IdentityPapers::show($paper);
    }

    public function verify(IdentityVerifyRequest $request, IdentityCheck $check): RedirectResponse
    {
        return $this->decide($check, 'verified', fn (string $admin) => IdentityChecks::verify($check, (string) $request->validated('nid_no'), $admin));
    }

    public function refuse(IdentityReasonRequest $request, IdentityCheck $check): RedirectResponse
    {
        return $this->decide($check, 'refused', fn (string $admin) => IdentityChecks::refuse($check, (string) $request->validated('reason'), $request->validated('note') ?: null, $admin));
    }

    public function end(IdentityReasonRequest $request, IdentityCheck $check): RedirectResponse
    {
        return $this->decide($check, 'ended', fn (string $admin) => IdentityChecks::end($check, (string) $request->validated('reason'), $request->validated('note') ?: null, $admin));
    }

    public function settings(): View
    {
        return view('identity_checks::admin.settings', ['settings' => IdentitySettings::all(), 'defaults' => IdentitySettings::defaults()]);
    }

    public function saveSettings(IdentitySettingsRequest $request): RedirectResponse
    {
        IdentitySettings::save($request->values());

        return redirect()->route('admin.identity_checks.settings')->with('success', __('identity_checks.settings.saved'));
    }

    /** @param Closure(string): mixed $do */
    private function decide(IdentityCheck $check, string $done, Closure $do): RedirectResponse
    {
        try {
            $do((string) request()->user('admin')->getKey());
        } catch (IdentityException $e) {
            $back = redirect()->route('admin.identity_checks.show', $check);

            return $e->field === 'nid_no' ? $back->withErrors(['nid_no' => $e->userMessage()]) : $back->with('error', $e->userMessage());
        }

        return redirect()->route('admin.identity_checks.show', $check)->with('success', __('identity_checks.done.'.$done));
    }

    private function under(string $tab): Builder
    {
        return match ($tab) {
            // The mark stands, and the name or the number of the account is not what it was.
            'changed' => IdentityCheck::query()->where('identity_checks.state', IdentityCheck::VERIFIED)->whereHas('user', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereColumn('users.name', '!=', 'identity_checks.account_name')->orWhereRaw('right(users.mobile, 4) <> identity_checks.account_mobile_last4'))),
            'nid_used' => IdentityCheck::query()->where('identity_checks.reason', 'nid_used'),
            default => IdentityCheck::query()->where('identity_checks.state', $tab),
        };
    }

    /** By number of the check, the account's name, or the last digits of its mobile; never by NID. */
    private function find(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        $like = fn (string $v) => '%'.addcslashes(mb_strtolower($v), '%_\\').'%';
        $plain = (string) BanglaInput::digits($search);
        $digits = (string) preg_replace('/\D/', '', $plain);

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(identity_checks.number) like ?', [$like($plain)])
            ->orWhereIn('identity_checks.user_id', User::query()->select('id')->where(fn (Builder $u) => $u->whereRaw('lower(name) like ?', [$like($search)])->when(strlen($digits) >= 4, fn (Builder $w) => $w->orWhere('mobile', 'like', '%'.$digits)))));
    }
}
