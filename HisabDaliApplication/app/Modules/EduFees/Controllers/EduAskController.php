<?php

namespace App\Modules\EduFees\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Requests\FeeRequest;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Plan;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\FlatCharges\Support\ChargeReport;
use App\Modules\FlatCharges\Support\Rates as Months;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M73.02, M74.02 Asking for fees: the monthly ones of a month (with a look first), and a single one of classes or of one student. Written by hand: a process, no list-and-form page (batch 43). */
class EduAskController extends Controller
{
    use FeePages;

    /** ?month=2027-01: what would be written, by class. */
    public function month(Request $request): View
    {
        [$business, $house, $month] = [self::business(), self::house(), self::monthAsked($request)];
        $plan = collect(Plan::month($business, $house, $month));
        $groups = Groups::all($business, $house)->mapWithKeys(fn ($g) => [(string) $g->getKey() => $g->label()])->all();
        $by = $plan->groupBy('group_id')->map(fn ($c, $id) => (object) ['label' => $groups[$id] ?? '', 'students' => $c->pluck('student_id')->unique()->count(), 'gross' => (int) $c->sum('gross_paisa'), 'discount' => (int) $c->sum('discount_paisa'),
            'heads' => $c->groupBy('title')->map(fn ($h) => $h->count())->all()])->sortBy(fn ($r, $id) => array_search($id, array_keys($groups), true));
        $there = Charges::query($business, $house)->where('month', $month);

        return self::page('month', 'month', ['month' => $month, 'words' => Months::month($month), 'options' => ChargeReport::months(Charges::today(), 6), 'by' => $by, 'plan' => $plan, 'run' => Charges::monthOf($business, $house, $month), 'there' => (clone $there)->count(), 'hasRate' => Heads::hasMonthly($business, $house, $month),
            'none' => Plan::places($business, $house, $month)->pluck('student_id')->unique()->diff($plan->pluck('student_id'))->diff((clone $there)->pluck('student_id')->map(strval(...)))->count(), 'auto' => FeeSettings::of($business, $house)['auto']]);
    }

    public function openMonth(FeeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $n = Charges::openMonth(self::business(), self::house(), (string) $request->validated('month'), (string) $request->user()->getKey());

            return redirect()->to(self::to('fees.month', ['month' => $request->validated('month')]))->with('success', __('edu_fees.done.month', ['n' => Display::number($n), 'month' => Months::month((string) $request->validated('month'))]));
        });
    }

    public function monthBack(FeeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $n = Charges::monthBack(self::business(), self::house(), (string) $request->validated('month'), (string) $request->user()->getKey());

            return redirect()->to(self::to('fees.month', ['month' => $request->validated('month')]))->with('success', __('edu_fees.done.back', ['n' => Display::number($n)]));
        });
    }

    /** ?student=… asks one student only. */
    public function create(Request $request): View
    {
        [$business, $house] = [self::business(), self::house()];
        $student = ($id = self::asked($request, 'student')) === null ? null : self::student($id);
        $heads = Heads::of($business, $house, true)->where('kind', '!=', EduFeeHead::MONTHLY);
        // What single forms asked lately, so that a slip can go again in one press.
        $last = DB::table('edu_charges')->where('business_id', $business->getKey())->where('house', $house)->whereNull('voided_at')->whereNotNull('ask_key')->whereNotNull('created_by')->groupBy('ask_key', 'title')->selectRaw('ask_key, title, count(*) as n, min(due_on) as due_on, max(created_at) as at, sum(gross_paisa - discount_paisa - let_off_paisa) as paisa')->orderByRaw('max(created_at) desc')->limit(6)->get();

        return self::page('ask', 'ask', ['student' => $student, 'heads' => $heads->mapWithKeys(fn (EduFeeHead $h) => [(string) $h->getKey() => $h->name.' ('.$h->kindLabel().')'])->all(), 'groups' => Groups::options($business, $house), 'today' => Charges::today(), 'key' => (string) Str::uuid(), 'last' => $last]);
    }

    public function store(FeeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            [$business, $house, $v] = [self::business(), self::house(), $request->validated()];
            $head = Heads::find($business, $house, $v['head_id']) ?? throw Charges::no('not_head', [], 'head_id');
            $student = blank($v['student'] ?? null) ? null : self::student($v['student']);
            $groups = $student === null ? array_values(array_intersect(array_map(strtolower(...), $v['groups'] ?? []), array_keys(Groups::options($business, $house)))) : null;
            $ids = $student !== null ? [(string) $student->getKey()] : DB::table('edu_enrolments')->where('business_id', $business->getKey())->where('house', $house)->whereIn('group_id', $groups)->whereNull('until_on')->distinct()->limit((int) FeeSettings::get('ask_max'))->pluck('student_id')->all();
            $n = Charges::ask($business, $house, $head, $ids, $request->paisa('sum'), $v['due_on'], (string) ($v['title'] ?? ''), (string) $request->user()->getKey(), strtolower($v['form_key']), $groups);

            return redirect()->to($student === null ? self::to('fees.ask') : self::to('fees.student', $student))->with('success', __('edu_fees.done.asked', ['n' => Display::number($n)]));
        });
    }

    public function back(FeeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $n = Charges::askBack(self::business(), self::house(), strtolower((string) $request->validated('key')));

            return redirect()->to(self::to('fees.ask'))->with('success', __('edu_fees.done.back', ['n' => Display::number($n)]));
        });
    }
}
