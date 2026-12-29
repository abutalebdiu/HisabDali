<?php

namespace App\Modules\EduFees\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Requests\FeeRequest;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduFees\Support\Terms;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Groups;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M73.02, M74.02 The fees of one student: what was asked and paid, discounts and what he takes, letting off, another sum, dues from before. Written by hand: a process, no list-and-form page (batch 43). */
class EduStudentFeeController extends Controller
{
    use FeePages;

    /** ?all=1 also what is long paid. */
    public function show(Request $request, string $student): View
    {
        [$business, $house] = [self::business(), self::house()];
        $student = self::student($student);
        $state = Charges::state($business, $house, [(string) $student->getKey()])[(string) $student->getKey()];
        $rows = array_reverse($state['rows']);
        $all = $request->query('all') === '1';
        $shown = $all ? $rows : array_values(array_filter($rows, fn (array $r, int $i) => $r['owed'] > 0 || $i < 13, ARRAY_FILTER_USE_BOTH));
        $heads = Heads::of($business, $house, true);

        return self::page('student', 'index', ['student' => $student, 'state' => $state, 'rows' => $shown, 'more' => count($rows) - count($shown), 'astray' => array_column(Charges::astray($student, $state), 'id'), 'terms' => Terms::of($student), 'places' => Groups::all($business, $house)->mapWithKeys(fn ($g) => [(string) $g->getKey() => $g->label()])->all(), 'month' => substr(Charges::today(), 0, 7),
            'heads' => $heads->mapWithKeys(fn (EduFeeHead $h) => [(string) $h->getKey() => $h->name])->all(), 'optional' => $heads->reject(fn (EduFeeHead $h) => $h->for_all)->mapWithKeys(fn (EduFeeHead $h) => [(string) $h->getKey() => $h->name])->all(),
            'opening' => collect($state['rows'])->firstWhere('head_id', null), 'receipts' => Receipts::query($business, $house)->where('party_id', $student->party_id)->whereHas('lines.charge', fn ($q) => $q->where('student_id', $student->getKey()))->with('voucher')->orderByDesc('day')->orderByDesc('created_at')->limit(5)->get()]);
    }

    public function addTerm(FeeRequest $request, string $student): RedirectResponse
    {
        $student = self::student($student);

        return $this->doing(function () use ($request, $student) {
            $v = $request->validated();
            Terms::add($student, ['head_id' => $v['head_id'], 'kind' => $v['kind'], 'percent' => isset($v['percent']) ? (int) $v['percent'] : null, 'paisa' => $request->paisa('taka'), 'from' => $request->month('from'), 'until' => $request->month('until'), 'why' => $v['why'] ?? null], (string) $request->user()->getKey());

            return self::back($student, 'term');
        });
    }

    public function endTerm(FeeRequest $request, string $student, string $term): RedirectResponse
    {
        $student = self::student($student);
        $row = Terms::find($student, $term) ?? abort(404);

        return $this->doing(function () use ($request, $student, $row) {
            Terms::end($row, (string) $request->month('month'));

            return self::back($student, 'term_ended');
        });
    }

    public function opening(FeeRequest $request, string $student): RedirectResponse
    {
        $student = self::student($student);

        return $this->doing(function () use ($request, $student) {
            Charges::opening($student, (int) $request->paisa('opening'), (string) $request->user()->getKey());

            return self::back($student, 'opening');
        });
    }

    public function letOff(FeeRequest $request, string $charge): RedirectResponse
    {
        return $this->onRow($charge, 'let_off', fn (EduCharge $row) => Charges::letOff($row, $request->paisa('sum'), (string) $request->validated('why'), (string) $request->user()->getKey()));
    }

    public function letOffBack(FeeRequest $request, string $charge): RedirectResponse
    {
        return $this->onRow($charge, 'let_off_back', fn (EduCharge $row) => Charges::letOffBack($row, (string) $request->user()->getKey()));
    }

    public function change(FeeRequest $request, string $charge): RedirectResponse
    {
        return $this->onRow($charge, 'changed', fn (EduCharge $row) => Charges::change($row, (int) $request->paisa('sum'), (string) $request->validated('why'), (string) $request->user()->getKey()));
    }

    /** @param Closure(EduCharge): mixed $do */
    private function onRow(string $id, string $done, Closure $do): RedirectResponse
    {
        $row = Charges::find(self::business(), self::house(), $id) ?? abort(404);

        return $this->doing(function () use ($row, $done, $do) {
            $do($row);

            return self::back($row->student()->firstOrFail(), $done);
        });
    }

    private static function back(EduStudent $student, string $done): RedirectResponse
    {
        return redirect()->to(self::to('fees.student', $student))->with('success', __('edu_fees.done.'.$done));
    }
}
