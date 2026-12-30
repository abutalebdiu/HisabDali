<?php

namespace App\Modules\SafeDeals\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealOpinion;
use App\Modules\SafeDeals\Requests\SafeDealGateRequest;
use App\Modules\SafeDeals\Requests\SafeDealSettingsRequest;
use App\Modules\SafeDeals\Support\SafeDealException;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDealGates;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M80.18 /admin/safe_deals/gate and /settings: the lawyer's opinion without which nobody makes a safe deal, and the switch behind it. Written by hand: a process, no list with forms. Added by hand (batch 48). */
class SafeDealGateController extends Controller
{
    public function gate(): View
    {
        return view('safe_deals::admin.gate', [
            'gate' => SafeDealGate::row(), 'past' => SafeDealOpinion::query()->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(),
            'running' => SafeDeal::query()->whereIn('state', SafeDeal::WITH_MONEY)->count(), 'open' => SafeDealGate::open(), 'today' => CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'may' => Access::allows('admin.safe_deal.update'),
        ]);
    }

    public function open(SafeDealGateRequest $request): RedirectResponse
    {
        return $this->trying(fn () => SafeDealGates::open($request->validated(), self::admin()), 'opened');
    }

    public function shut(Request $request, string $gate): RedirectResponse
    {
        $row = SafeDealOpinion::query()->findOrFail($gate);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('safe_deals_admin.gate.fields.reason')])['reason'];

        return $this->trying(fn () => SafeDealGates::shut($row, $reason, self::admin()), 'shut');
    }

    public function settings(): View
    {
        return view('safe_deals::admin.settings', ['settings' => SafeDealSettings::all(), 'defaults' => SafeDealSettings::defaults(), 'missing' => SafeDealGate::missing(), 'open' => SafeDealGate::open(),
            'mains' => AdCategory::query()->whereNull('parent_id')->orderBy('sort')->get()->mapWithKeys(fn (AdCategory $c) => [$c->key => $c->label()])->all(), 'may' => Access::allows('admin.safe_deal.update')]);
    }

    public function save(SafeDealSettingsRequest $request): RedirectResponse
    {
        SafeDealSettings::save($request->values(), (string) $request->validated('change_reason'));

        return redirect()->route('admin.safe_deals.settings')->with('success', __('safe_deals_admin.done.settings'));
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    /** @param Closure(): SafeDealOpinion $do */
    private function trying(Closure $do, string $done): RedirectResponse
    {
        $to = redirect()->route('admin.safe_deals.gate');

        try {
            $do();
        } catch (SafeDealException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('safe_deals_admin.done.'.$done));
    }
}
