<?php

namespace App\Modules\EduTutor\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\BatchDues;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduTutor\Requests\EduTuitionRequest;
use App\Modules\EduTutor\Support\Tuitions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M75.01, M75.02 The places of a tutor: the list, a new one with its first
 * student in one press, one more student, fee date, another fee, a month
 * without lessons, the end. The list started from "php artisan hisab:crud
 * tutor_tuitions"; the rest is by hand (batch 44): Support\Tuitions does it.
 */
class EduTuitionController extends Controller
{
    use TutorPages;

    /** ?over=1: the places that are over. */
    public function index(Request $request): View
    {
        $b = self::business();
        $over = $request->query('over') === '1';
        $places = Tuitions::query($b)->whereIn('state', $over ? [EduBatch::FINISHED, EduBatch::CANCELLED] : [EduBatch::RUNNING, EduBatch::PLANNED])->orderByDesc($over ? 'closed_on' : 'starts_on')->orderBy('id')->paginate(30)->withQueryString();
        $head = self::may('fee.view') ? Tuitions::head($b) : null;

        return view('edu_tutor::tutor_tuitions.index', [
            'places' => $places, 'over' => $over, 'sizes' => Groups::sizes($b, Houses::TUTOR), 'manage' => self::may('student.manage') && self::may('fee.manage'),
            'times' => $over ? collect() : Lessons::query($b)->whereIn('operation_id', $places->pluck('operation_id'))->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', Lessons::today()))->orderBy('starts_on')->get()->groupBy('operation_id'),
            'fees' => $head === null ? [] : $places->mapWithKeys(fn (EduBatch $p) => [(string) $p->getKey() => $head->sum((string) $p->group_id, self::month($p))])->all(),
        ]);
    }

    /** ?guardian=: another child of somebody who is written already. */
    public function create(Request $request): View
    {
        return view('edu_tutor::tutor_tuitions.create', $this->guardian($request) + ['months' => EduTuitionRequest::firstMonths(), 'today' => Lessons::today(), 'key' => (string) Str::uuid()] + self::forStudent());
    }

    public function store(EduTuitionRequest $request): RedirectResponse
    {
        return $this->doing(fn () => redirect()->route('panel.tutor_tuitions.show', Tuitions::create(self::business(), $request->facts(), (string) $request->user()->getKey()))->with('success', __('tutor_tuitions.done.created')));
    }

    public function show(string $tuition): View
    {
        $b = self::business();
        $row = self::own($tuition);
        $here = Tuitions::here($row);
        $fees = self::may('fee.view');
        $head = $fees ? Tuitions::head($b) : null;
        $month = self::month($row);
        $months = $row->isOpen() ? array_filter(EduTuitionRequest::firstMonths(), fn (string $m) => $m >= substr($row->starts_on->toDateString(), 0, 7), ARRAY_FILTER_USE_KEY) : [];

        return view('edu_tutor::tutor_tuitions.show', [
            'place' => $row, 'here' => $here, 'times' => $row->isOpen() ? Lessons::of($row) : collect(), 'today' => Lessons::today(), 'fees' => $fees, 'fee' => $head?->sum((string) $row->group_id, $month), 'next' => $head === null ? null : self::next($row, $head, $month),
            'own' => $head === null ? [] : $here->mapWithKeys(fn (EduEnrolment $e) => [(string) $e->student_id => Tuitions::ownSum($e->student, $head, (string) $row->group_id, $month)])->all(),
            'dues' => $fees ? BatchDues::of($b, $row) : null, 'months' => $months, 'paused' => $fees ? Tuitions::paused($row, array_map(fn (string $m) => $m.'-01', array_keys($months))) : [],
            'manage' => self::may('student.manage'), 'mayFee' => self::may('fee.manage'), 'take' => self::may('fee.take'),
        ]);
    }

    public function student(Request $request, string $tuition): View
    {
        $row = self::open($tuition);

        return view('edu_tutor::tutor_tuitions.student', $this->guardian($request) + ['place' => $row, 'fee' => Tuitions::sum(self::business(), $row, self::month($row)), 'months' => EduTuitionRequest::firstMonths(), 'today' => max(Lessons::today(), $row->starts_on->toDateString()), 'key' => (string) Str::uuid()] + self::forStudent());
    }

    public function studentSave(EduTuitionRequest $request, string $tuition): RedirectResponse
    {
        $row = self::open($tuition);

        return $this->doing(function () use ($request, $row) {
            Tuitions::addStudent($row, $request->facts(), (string) $request->user()->getKey());

            return self::back($row, 'student');
        });
    }

    public function edit(string $tuition): View
    {
        return view('edu_tutor::tutor_tuitions.edit', ['place' => self::open($tuition)]);
    }

    public function update(EduTuitionRequest $request, string $tuition): RedirectResponse
    {
        $row = self::open($tuition);

        return $this->doing(function () use ($request, $row) {
            Tuitions::change($row, ['place' => (string) $request->validated('place'), 'due_day' => (int) $request->validated('due_day'), 'pays' => (string) $request->validated('pays'), 'remind' => $request->boolean('remind')]);

            return self::back($row, 'changed');
        });
    }

    public function fee(string $tuition): View
    {
        $row = self::open($tuition);
        $head = Tuitions::head(self::business());
        $month = self::month($row);

        return view('edu_tutor::tutor_tuitions.fee', ['place' => $row, 'here' => $here = Tuitions::here($row), 'fee' => $head?->sum((string) $row->group_id, $month), 'months' => EduTuitionRequest::feeMonths(),
            'own' => $head === null ? [] : $here->mapWithKeys(fn (EduEnrolment $e) => [(string) $e->student_id => Tuitions::ownSum($e->student, $head, (string) $row->group_id, $month)])->all()]);
    }

    public function feeSave(EduTuitionRequest $request, string $tuition): RedirectResponse
    {
        $row = self::open($tuition);

        return $this->doing(function () use ($request, $row) {
            Tuitions::fee($row, (int) $request->paisa($request->validated('fee')), $request->validated('month').'-01', $request->own(), (string) $request->user()->getKey());

            return self::back($row, 'fee');
        });
    }

    /** A month without lessons, or taught after all (back). */
    public function pause(EduTuitionRequest $request, string $tuition): RedirectResponse
    {
        $row = self::open($tuition);

        return $this->doing(function () use ($request, $row) {
            $with = [$row, $request->validated('month').'-01', (string) $request->user()->getKey()];
            $request->boolean('back') ? Tuitions::pauseBack(...$with) : Tuitions::pause(...$with);

            return self::back($row, $request->boolean('back') ? 'pause_back' : 'paused');
        });
    }

    public function end(EduTuitionRequest $request, string $tuition): RedirectResponse
    {
        $row = self::open($tuition);

        return $this->doing(function () use ($request, $row) {
            Tuitions::end($row, (string) $request->validated('day'), (string) $request->user()->getKey());

            return self::back($row, 'ended');
        });
    }

    public function goOn(Request $request, string $tuition): RedirectResponse
    {
        $row = self::own($tuition);

        return $this->doing(function () use ($request, $row) {
            Tuitions::goOn($row, (string) $request->user()->getKey());

            return self::back($row, 'goes_on');
        });
    }

    private static function open(string $id): EduBatch
    {
        $row = self::own($id);
        abort_unless($row->isOpen(), 404);

        return $row;
    }

    private static function back(EduBatch $row, string $done): RedirectResponse
    {
        return redirect()->route('panel.tutor_tuitions.show', $row)->with('success', __('tutor_tuitions.done.'.$done));
    }

    /** What the parts of the forms of EduStudents need. @return array<string, mixed> */
    private static function forStudent(): array
    {
        return ['house' => Houses::TUTOR, 'school' => false, 'to' => fn (string $page, mixed $with = []) => Houses::route(Houses::TUTOR, 'students.'.$page, $with), 'w' => fn (string $k, array $v = []) => Houses::say(Houses::TUTOR, $k, $v)];
    }

    /** @return array{guardian: ?\App\Modules\Parties\Models\Party, brothers: \Illuminate\Support\Collection<int, \App\Modules\EduStudents\Models\EduStudent>} */
    private function guardian(Request $request): array
    {
        $id = $request->query('guardian');
        $guardian = is_string($id) && Str::isUuid($id) ? Students::query(self::business(), Houses::TUTOR)->where('party_id', $id)->with('party')->first()?->party : null;

        return ['guardian' => $guardian, 'brothers' => $guardian === null ? collect() : Students::of($guardian, Houses::TUTOR)];
    }

    /** The month whose fee is shown: this one, or the first one of a place that is still to come. */
    private static function month(EduBatch $row): string
    {
        return max(Charges::thisMonth(), substr($row->starts_on->toDateString(), 0, 7).'-01');
    }

    /** Another fee that is written for the month after; null = none. @return ?array{month: string, sum: int} */
    private static function next(EduBatch $row, \App\Modules\EduFees\Models\EduFeeHead $head, string $month): ?array
    {
        $rate = $head->rates->where('group_id', $row->group_id)->filter(fn ($r) => $r->starts_on->toDateString() > $month)->sortBy('starts_on')->first();

        return $rate?->amount_paisa === null ? null : ['month' => $rate->starts_on->toDateString(), 'sum' => $rate->amount_paisa];
    }
}
