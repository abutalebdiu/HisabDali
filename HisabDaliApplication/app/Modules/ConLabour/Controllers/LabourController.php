<?php

namespace App\Modules\ConLabour\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConLabour\Models\ConLabourSheet;
use App\Modules\ConLabour\Requests\LabourRequest;
use App\Modules\ConLabour\Requests\SheetRequest;
use App\Modules\ConLabour\Support\ConLabourSettings;
use App\Modules\ConLabour\Support\Rates;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConLabour\Support\SheetWarnings;
use App\Modules\ConLabour\Support\Wages;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.03 The days written, the sheet of a site and day, and one row of it. Added by hand (batch 28). */
class LabourController extends Controller
{
    use LabourPages;

    /** Days written of a time, by site. */
    public function index(Request $request): View
    {
        $business = self::business();
        [$from, $to] = $this->days($request);
        $project = $this->chosen($request);
        $ids = $this->operations($project);
        $rows = Attendance::query()->done()->whereIn('operation_id', $ids)->whereBetween('worked_on', [$from, $to]);
        $sums = (clone $rows)->selectRaw('coalesce(sum(qty), 0) as days, coalesce(sum(amount_paisa), 0) as wage')->first();
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        return view('con_labour::index', [
            'days' => (clone $rows)->groupBy('worked_on', 'operation_id')->selectRaw("worked_on, operation_id, sum(case when pay_basis = 'day' then headcount else 0 end) as people, coalesce(sum(qty), 0) as days, sum(amount_paisa) as wage")->orderByDesc('worked_on')->orderBy('operation_id')->paginate((int) ConLabourSettings::get('per_page'))->withQueryString(),
            'names' => Projects::seen($business)->with('party')->get()->keyBy(fn ($p) => (string) $p->operation_id), 'sums' => ['days' => (float) $sums->days, 'wage' => (int) $sums->wage],
            'here' => (int) Attendance::query()->done()->whereIn('operation_id', $ids)->where('worked_on', $today)->where('pay_basis', 'day')->sum('headcount'),
            'owed' => (int) array_sum(array_column(Wages::all((string) $business->getKey(), $ids), 'owed')), 'from' => $from, 'to' => $to, 'project' => $project, 'projects' => Projects::options($business, $project === null ? null : (string) $project->getKey()), 'people' => Worker::query()->active()->exists(),
        ]);
    }

    /** What is written of one site and day. */
    public function day(string $project, string $day): View
    {
        $site = $this->project($project);
        $rows = Sheets::rows($site)->where('worked_on', Carbon::parse($day)->toDateString())->with(['party', 'creator:id,name'])->orderBy('created_at')->get()->sortBy(fn (Attendance $r) => $r->party?->name)->values();

        return view('con_labour::day', ['project' => $site, 'day' => $day, 'rows' => $rows, 'details' => Sheets::details($rows)]);
    }

    /** The sheet to fill: ?project=…&day=…, &copy=1 for the last sheet as it was. */
    public function sheet(Request $request): View
    {
        $business = self::business();
        $projects = Projects::options($business);
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $day = is_string($request->query('day')) ? (string) BanglaInput::digits($request->query('day')) : '';
        $day = preg_match('/^20\d\d-\d\d-\d\d$/', $day) === 1 && strtotime($day) !== false && $day <= $today ? $day : $today;
        $chosen = $this->chosen($request);
        $last = ConLabourSheet::query()->where('created_by', $request->user()->getKey())->latest()->value('project_id');
        $id = collect([$chosen?->getKey(), $last, array_key_first($projects)])->map(strval(...))->first(fn (string $id) => isset($projects[$id]));
        $project = $id === null ? null : $this->project($id);
        $workers = Workers::active($business);
        $before = $project === null ? ['people' => [], 'gangs' => [], 'day' => null] : Sheets::before($project, $day, $request->boolean('copy'));
        $there = $project === null ? collect() : Sheets::rows($project)->where('worked_on', $day)->with('party')->get();
        // Who is written already is not ticked again.
        $marks = array_diff_key($before['people'], $there->where('pay_basis', 'day')->where('headcount', 1)->keyBy(fn ($r) => (string) $r->party_id)->all());
        [$first, $others] = $workers->partition(fn (Worker $w, string $partyId) => isset($marks[$partyId]) || $request->query('worker') === $partyId);

        return view('con_labour::sheet', [
            'projects' => $projects, 'project' => $project, 'day' => $day, 'today' => $today, 'first' => $first, 'others' => $others, 'marks' => $marks, 'there' => $there, 'before' => $before, 'copy' => $request->boolean('copy'),
            'elsewhere' => Attendance::query()->done()->where('worked_on', $day)->where('pay_basis', 'day')->when($project, fn ($q) => $q->where(fn ($w) => $w->whereNull('operation_id')->orWhere('operation_id', '!=', $project->operation_id)))->pluck('party_id')->map(strval(...))->flip(),
            'rates' => Rates::of($business, $workers->keys()->all()), 'leaders' => Workers::options($business), 'trades' => ConLabourSettings::tradeOptions(), 'mayRate' => Access::allows('service.contractor.labour.manage'), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(SheetRequest $request): RedirectResponse
    {
        $project = $this->project($request->validated('project_id'));
        $day = (string) $request->validated('worked_on');
        $back = route('panel.con_labour.sheet', ['project' => $project->getKey(), 'day' => $day]);

        return $this->doing(function () use ($request, $project, $day, $back) {
            try {
                ['rows' => $rows] = Sheets::save($project, $day, $request->people(), $request->gangs(), $request->form(), (string) $request->user()->getKey());
            } catch (SheetWarnings $e) {
                return redirect()->to($back)->withInput()->with('sheet_warnings', $e->words);
            }

            return redirect()->route('panel.con_labour.day', [$project->getKey(), $day])
                ->with('success', __('con_labour.done.sheet', ['count' => Display::number((int) $rows->sum('headcount')), 'sum' => Money::show((int) $rows->sum('amount_paisa'))]));
        }, $back);
    }

    public function edit(Attendance $attendance): View
    {
        $site = $this->siteOf($attendance);
        $attendance->load('party');

        return view('con_labour::row', ['row' => $attendance, 'detail' => Sheets::details([$attendance])[(string) $attendance->getKey()] ?? null, 'site' => $site, 'projects' => Projects::options(self::business(), (string) $site->getKey()),
            'owed' => WageBook::shown((string) $attendance->business_id, [(string) $attendance->party_id])[(string) $attendance->party_id] ?? 0, 'mayUndo' => VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse()]);
    }

    public function update(LabourRequest $request, Attendance $attendance): RedirectResponse
    {
        $this->siteOf($attendance);
        $v = $request->validated();
        $project = $this->project($v['project_id']);

        return $this->doing(function () use ($request, $attendance, $v, $project) {
            $row = Sheets::change($attendance, ['project' => $project, 'day' => $v['day'], 'mark' => $v['mark'], 'headcount' => (int) ($v['headcount'] ?? 1), 'rate' => (int) $request->paisa('rate'), 'overtime' => $v['overtime'] ?? null, 'overtime_rate' => $request->paisa('overtime_rate'), 'trade' => $v['trade'] ?? null, 'work' => $v['work'] ?? null]);

            return redirect()->route('panel.con_labour.day', [$project->getKey(), $row->worked_on->toDateString()])->with('success', __('con_labour.done.changed'));
        }, route('panel.con_labour.row', $attendance));
    }

    public function cancel(LabourRequest $request, Attendance $attendance): RedirectResponse
    {
        $site = $this->siteOf($attendance);
        $job = \App\Modules\ConLabour\Models\ConGangWork::query()->where('attendance_id', $attendance->getKey())->value('job_id');

        return $this->doing(function () use ($request, $attendance, $site, $job) {
            VoucherAccess::assertMayTakeBack();
            Sheets::cancel($attendance, (string) $request->validated('reason'));

            return redirect()->to($job !== null ? route('panel.con_labour.job', $job) : route('panel.con_labour.day', [$site->getKey(), $attendance->worked_on->toDateString()]))->with('success', __('con_labour.done.cancelled'));
        }, $job !== null ? route('panel.con_labour.job', $job) : route('panel.con_labour.row', $attendance));
    }
}
