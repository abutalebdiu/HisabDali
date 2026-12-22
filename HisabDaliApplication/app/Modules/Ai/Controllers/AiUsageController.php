<?php

namespace App\Modules\Ai\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Support\AiKeys;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\AiCredits\Support\AiCreditWallet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M36.07 The owner's AI usage page (/panel/ai/usage; PG-A63 card and the
 * PG-A58 header figure). Added by hand: this month's used / limit,
 * "এই মাসে বাকি {n}টি" (amber at 10% or less, red at 0), the reset date, the
 * user's own count today against the daily limit, and — with
 * ai.assistant.usage.view_members — the drafts per member (counts only,
 * FR-M36.07-14). When the module is off it says so instead. Batch 11
 * (M32.07): the AI credit left and the drafts paid with it, with the way to
 * buy more.
 *
 * json(): the same figures for the app (GET /panel/ai/usage.json; the
 * stand-in for GET /businesses/{b}/ai/usage, FR-M36.07-07).
 */
class AiUsageController extends Controller
{
    public function show(Request $request): View
    {
        return view('ai::ai_usage.show', $this->figures($request));
    }

    public function json(Request $request): JsonResponse
    {
        $f = $this->figures($request);

        if (! $f['moduleOn']) {
            return response()->json(['error' => ['code' => 'MODULE_DISABLED', 'message' => __('ai_gateway.errors.module_disabled')]], 403);
        }

        $t = $f['totals'];
        $out = [
            'month' => $t['month'], 'used' => (string) $t['used'], 'limit' => (string) $t['limit'], 'remaining' => (string) $t['remaining'],
            'resets_on' => $t['resets_on'], 'state' => $t['state'],
            'credits' => (string) $f['credits'], 'credit_drafts' => (string) $t['credit_drafts'],
            'my_today' => (string) $f['myToday'], 'my_daily_limit' => (string) $f['dailyLimit'],
        ];

        if ($f['members'] !== null) {
            $out['members'] = array_map(fn ($m) => ['user_id' => $m['user_id'], 'name' => $m['name'], 'drafts' => (string) $m['calls']], $f['members']);
        }

        return response()->json($out);
    }

    private function figures(Request $request): array
    {
        $business = CurrentBusiness::get();
        abort_if($business === null, 404);

        $moduleOn = AiUsage::moduleOn($business);

        return [
            'business' => $business,
            'moduleOn' => $moduleOn,
            'enabled' => AiSettings::enabled(),
            'totals' => AiUsage::monthTotals($business),
            'credits' => AiCreditWallet::balance($business),
            'myToday' => $request->user() ? AiUsage::today($request->user()) : 0,
            'dailyLimit' => (int) AiSettings::get('max_requests_per_user_day'),
            'members' => Access::allows(AiKeys::USAGE_MEMBERS) ? AiUsage::members($business) : null,
        ];
    }
}
