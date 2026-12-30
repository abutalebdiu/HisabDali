<?php

namespace App\Modules\Ai\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Support\AiPersonUsage;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M36.07 AI usage and cost (admin, PG-D18 "ব্যবহার"). Added by hand:
 * month picker (last ai.usage_months), group by business, day or feature,
 * totals (businesses, drafts, failed, refused, tokens, cost in USD and in
 * taka when the dollar rate is set, average cost per draft), the budget bar
 * (month-to-date cost against ai.platform_monthly_budget_usd).
 * By business reads the month rows (one per business, cheap); by day and
 * feature read ai_calls of the month. The CSV export and the latency p50/p90
 * columns are not built yet (batch report).
 */
class AiUsageAdminController extends Controller
{
    public const GROUPS = ['business', 'day', 'feature'];

    public function index(Request $request): View
    {
        $months = $this->months();
        $month = in_array($request->query('month'), array_keys($months), true) ? (string) $request->query('month') : array_key_first($months);
        $group = in_array($request->query('group_by'), self::GROUPS, true) ? (string) $request->query('group_by') : 'business';
        $start = AiUsage::monthStart($month);

        $monthRows = AiUsageMonth::query()->whereDate('month', $start)->with('business:id,name')->orderByDesc('requests')->get();
        $totals = [
            'businesses' => $monthRows->where('requests', '>', 0)->count(),
            'drafts' => (int) $monthRows->sum('requests') + (int) $monthRows->sum('credit_requests'),
            'failed' => (int) $monthRows->sum('requests_failed'),
            'blocked' => (int) $monthRows->sum('requests_blocked'),
            'input_tokens' => (int) $monthRows->sum('input_tokens'),
            'output_tokens' => (int) $monthRows->sum('output_tokens'),
            'cost_usd' => (float) $monthRows->sum(fn ($r) => (float) $r->cost_usd),
        ];
        // What HisabDali paid for people without a business (batch 48, M80.17).
        $people = AiPersonUsage::month($start);
        $totals = ['drafts' => $totals['drafts'] + (int) $people->requests, 'failed' => $totals['failed'] + (int) $people->requests_failed, 'blocked' => $totals['blocked'] + (int) $people->requests_blocked,
            'input_tokens' => $totals['input_tokens'] + (int) $people->input_tokens, 'output_tokens' => $totals['output_tokens'] + (int) $people->output_tokens, 'cost_usd' => $totals['cost_usd'] + (float) $people->cost_usd] + $totals;
        $totals['avg_usd'] = $totals['drafts'] > 0 ? $totals['cost_usd'] / $totals['drafts'] : 0.0;

        $rows = match ($group) {
            'business' => $monthRows->map(fn (AiUsageMonth $r) => [
                'label' => $r->business?->name ?? '—', 'business_id' => (string) $r->business_id,
                'drafts' => (int) $r->requests + (int) $r->credit_requests, 'failed' => $r->requests_failed, 'blocked' => $r->requests_blocked,
                'limit' => $r->limit_requests, 'tokens' => $r->input_tokens + $r->output_tokens, 'cost_usd' => (float) $r->cost_usd,
            ])->when((int) $people->requests + (int) $people->requests_failed + (int) $people->requests_blocked > 0, fn ($rows) => $rows->push([
                'label' => __('ai_usage.people'), 'business_id' => null, 'drafts' => (int) $people->requests, 'failed' => (int) $people->requests_failed, 'blocked' => (int) $people->requests_blocked,
                'limit' => null, 'tokens' => (int) $people->input_tokens + (int) $people->output_tokens, 'cost_usd' => (float) $people->cost_usd,
            ]))->all(),
            default => $this->fromCalls($start, $group),
        };

        return view('ai::ai_usage_admin.index', [
            'months' => $months,
            'month' => $month,
            'group' => $group,
            'rows' => $rows,
            'totals' => $totals,
            'rate' => AiSettings::rate(),
            'budget' => AiSettings::budget(),
            'spent' => AiUsage::platformCost($start),
            'budgetState' => AiUsage::budgetState($start),
            'default' => (int) AiSettings::get('default_monthly_requests'),
        ]);
    }

    /** Rows grouped by day or feature from the month's calls. */
    private function fromCalls(string $start, string $group): array
    {
        $column = $group === 'day' ? DB::raw("to_char(created_at at time zone 'UTC' at time zone '".AiSettings::get('timezone')."', 'YYYY-MM-DD') as label") : 'feature as label';

        return AiCall::query()->whereDate('month', $start)
            ->select($column)
            ->selectRaw("sum(case when status = 'ok' then 1 else 0 end) as drafts")
            ->selectRaw("sum(case when status = 'failed' then 1 else 0 end) as failed")
            ->selectRaw("sum(case when status = 'blocked_limit' then 1 else 0 end) as blocked")
            ->selectRaw('sum(input_tokens + output_tokens) as tokens')
            ->selectRaw('coalesce(sum(cost_usd), 0) as cost_usd')
            ->groupBy('label')->orderBy('label')
            ->get()
            ->map(fn ($r) => [
                'label' => (string) $r->label, 'business_id' => null, 'drafts' => (int) $r->drafts, 'failed' => (int) $r->failed,
                'blocked' => (int) $r->blocked, 'limit' => null, 'tokens' => (int) $r->tokens, 'cost_usd' => (float) $r->cost_usd,
            ])->all();
    }

    /** @return array<string, string> 'YYYY-MM' => label, newest first */
    private function months(): array
    {
        $out = [];
        $now = AiSettings::now()->startOfMonth();

        for ($i = 0; $i < (int) AiSettings::get('usage_months'); $i++) {
            $m = $now->subMonthsNoOverflow($i);
            $out[$m->format('Y-m')] = $m->locale(app()->getLocale())->translatedFormat('F Y');
        }

        return $out;
    }
}
