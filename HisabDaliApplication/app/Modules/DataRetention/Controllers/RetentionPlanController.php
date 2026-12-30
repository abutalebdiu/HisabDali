<?php

namespace App\Modules\DataRetention\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DataRetention\Models\RetentionRun;
use App\Modules\DataRetention\Models\RetentionRunLine;
use App\Modules\DataRetention\Requests\RetentionModeRequest;
use App\Modules\DataRetention\Support\ClosedBusinesses;
use App\Modules\DataRetention\Support\RetentionException;
use App\Modules\DataRetention\Support\RetentionJob;
use App\Modules\DataRetention\Support\RetentionMode;
use App\Modules\DataRetention\Support\RetentionPlan;
use App\Modules\SystemHealth\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M26.06 /admin/data-retention/plan: what is kept how long and what then, table by table, with the counts of the last run; "count now";
 * the switch between counting only and deleting; the runs with a CSV. Written by hand (batch 49): it is no list of records.
 */
class RetentionPlanController extends Controller
{
    public function index(): View
    {
        return view('data_retention::plan.index', RetentionPlan::page() + [
            'mode' => RetentionMode::row(),
            'runs' => RetentionRun::query()->orderByDesc('started_at')->orderByDesc('id')->limit(30)->get(),
            'closed' => ClosedBusinesses::due(),
        ]);
    }

    public function count(): RedirectResponse
    {
        $run = RetentionJob::count((string) Auth::guard('admin')->id());

        return redirect()->route('admin.data_retention.plan')->with($run === null ? 'error' : 'success', __($run === null ? 'retention_plan.errors.busy' : 'retention_plan.counted'));
    }

    public function mode(RetentionModeRequest $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        $back = redirect()->route('admin.data_retention.plan');

        if (! StepUp::verify($admin, (string) $request->validated('code'))) {
            return $back->withErrors(['code' => __('system_health.restore_errors.step_up')])->withInput($request->except('code'));
        }

        try {
            RetentionMode::set((string) $request->validated('mode'), (string) $request->validated('reason'), (string) $admin->getKey(), (string) $admin->name, $request->validated('run'));
        } catch (RetentionException $e) {
            return $back->with('error', $e->userMessage())->withInput($request->except('code'));
        }

        return $back->with('success', __('retention_plan.switched.'.$request->validated('mode')));
    }

    public function csv(RetentionRun $run): StreamedResponse
    {
        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, ['class', 'table', 'kind', 'older_than', 'past_period', 'on_hold', 'oldest_day', 'next_days', 'removed', 'error'], escape: '');
            $run->lines()->each(fn (RetentionRunLine $l) => \App\Support\Csv::put($out, [$l->class_key, $l->table_name, $l->kind, $l->cutoff?->timezone('Asia/Dhaka')->format('Y-m-d H:i'), $l->due, $l->held, $l->oldest?->toDateString(), $l->soon, $l->removed, $l->error], escape: ''));
            fclose($out);
        }, 'retention-'.$run->mode.'-'.$run->started_at->timezone('Asia/Dhaka')->format('Ymd-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
