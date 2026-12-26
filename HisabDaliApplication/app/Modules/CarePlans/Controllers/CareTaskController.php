<?php

namespace App\Modules\CarePlans\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CarePlans\Models\CarePlan;
use App\Modules\CarePlans\Models\CarePlanStep;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\CarePlans\Requests\CareTaskRequest;
use App\Modules\CarePlans\Requests\GiveRequest;
use App\Modules\CarePlans\Support\CareException;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\CarePlans\Support\CareSettings;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M57.03, M58.04 What is due, of all and of one flock or cow; writing that it was given; other days. Added by hand (batch 35). */
class CareTaskController extends Controller
{
    use CareRefuses;

    /** Late, this week, and the days after it. */
    public function index(): View
    {
        $business = $this->business();
        $today = CareSettings::today();
        $week = CareWords::after($today, (int) CareSettings::get('week_days') - 1, 'day');
        $until = CareWords::after($today, (int) CareSettings::get('ahead_days'), 'day');
        $rows = CareTasks::due($business, $until);

        return view('care_plans::tasks.index', [
            'parts' => $rows->groupBy(fn (object $r) => $r->late ? 'late' : ($r->due_on <= $week ? 'week' : 'later')), 'typed' => CareTasks::typed($business, $until), 'herd' => $this->herd($business), 'plans' => CarePlan::query()->count(), 'today' => $today,
        ]);
    }

    /** Everything of one flock or cow: what comes, what was given. */
    public function of(string $key): View
    {
        [$unit, $batch] = $this->one($this->business(), $key) ?? abort(404);

        return view('care_plans::tasks.of', $this->about($unit, $batch) + ['today' => CareSettings::today(), 'options' => CarePlans::options($this->business(), CarePlans::kindOf($batch ?? $unit)), 'runs' => $batch?->isRunning() ?? $unit->asset->isActive()]);
    }

    /** The same on paper, with room to sign. */
    public function paper(string $key): View
    {
        [$unit, $batch] = $this->one($this->business(), $key) ?? abort(404);

        return view('care_plans::tasks.print', $this->about($unit, $batch) + ['business' => $this->business()]);
    }

    public function show(CareTask $careTask): View
    {
        $careTask->load(['unit.asset', 'batch.operation', 'record', 'plan']);

        return view('care_plans::tasks.show', [
            'task' => $careTask, 'key' => Units::key($careTask->unit, $careTask->batch), 'today' => CareSettings::today(), 'mayUndo' => $careTask->state === CareTask::DONE && $this->mayTakeBack($careTask->record), 'least' => ReasonRequest::least($careTask->record),
            'later' => $careTask->isOpen() ? CareTasks::of($careTask->batch ?? $careTask->unit)->where('due_on', '>=', $careTask->due_on->toDateString())->count() : 0,
        ]);
    }

    /** "It was given": for tasks he pressed on, for one flock or cow, or for all cows. */
    public function giveForm(Request $request): View|RedirectResponse
    {
        $business = $this->business();
        $ids = array_filter((array) (old('tasks') ?? $request->query('tasks', [])), fn ($id) => is_string($id) && Str::isUuid($id));
        $tasks = $ids === [] ? collect() : CareTask::query()->waiting()->whereIn('id', array_slice($ids, 0, (int) LivestockSettings::get('group_max')))->with(['unit.asset', 'batch.operation'])->get()->sortBy(fn (CareTask $t) => $t->who())->values();
        $first = $tasks->first();
        // Only the same thing goes on one form; the rest stays for another press.
        $tasks = $first === null ? $tasks : $tasks->filter(fn (CareTask $t) => $t->kind === $first->kind && CareWords::key($t->name) === CareWords::key($first->name) && ($first->livestock_batch_id === null ? $t->livestock_batch_id === null : $t->is($first)))->unique('livestock_unit_id')->values();

        if ($ids !== [] && $first === null) {
            return redirect()->route('panel.care_plans.index')->with('error', __('care_plans.errors.not_open'));
        }

        $of = $first === null ? $this->one($business, old('of', $request->query('of'))) : ($first->batch !== null ? [$first->unit, $first->batch] : null);
        $herd = $first === null && $of === null ? $this->herd($business) : ['flocks' => [], 'animals' => collect()];
        $units = $of !== null ? collect([$of[0]]) : ($first !== null ? $tasks->map(fn (CareTask $t) => $t->unit) : $herd['animals']);
        $kind = old('kind', $first?->kind ?? $request->query('kind'));

        return view('care_plans::tasks.give', [
            'tasks' => $tasks, 'first' => $first, 'of' => $of, 'key' => $of === null ? null : Units::key(...$of), 'herd' => $herd, 'kind' => in_array($kind, CarePlanStep::KINDS, true) ? $kind : 'vaccine', 'today' => CareSettings::today(), 'formKey' => (string) Str::uuid(),
            'waits' => $units->isEmpty() ? ['eggs', 'meat'] : $units->flatMap(fn (LivestockUnit $u) => Records::waitsFor($u))->unique()->values()->all(), 'back' => $of === null ? route('panel.care_plans.index') : route('panel.care_plans.of', Units::key(...$of)),
        ] + $this->costOptions($business));
    }

    public function give(GiveRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = $this->business();
            $ids = array_values((array) $request->validated('tasks', []));
            $tasks = $ids === [] ? collect() : CareTask::query()->whereIn('id', $ids)->with(['unit.asset', 'batch.operation'])->get();
            $batch = null;

            if ($tasks->count() !== count(array_unique($ids))) {
                throw new CareException('not_open', [], 'tasks');
            }

            if ($tasks->isNotEmpty()) {
                $batch = $tasks->first()->batch;
                $units = $tasks->map(fn (CareTask $t) => $t->unit)->values();

                // One flock, or animals that each stand here once.
                if (($batch !== null && $tasks->count() > 1) || $tasks->contains(fn (CareTask $t) => $batch === null && $t->livestock_batch_id !== null) || $units->unique(fn (LivestockUnit $u) => $u->getKey())->count() !== $units->count()) {
                    throw new CareException('one_flock', [], 'tasks');
                }
            } elseif (filled($request->validated('of'))) {
                [$unit, $batch] = $this->one($business, $request->validated('of')) ?? throw new CareException('gone', [], 'of');
                $units = collect([$unit]);
            } else {
                $units = $this->animals($business, (array) $request->validated('units', []));

                if ($units->isEmpty()) {
                    throw new CareException('nobody', [], 'units');
                }
            }

            $records = CareTasks::give($tasks, $units, $batch, $request->details(), (string) $request->user()->getKey());
            $to = $units->count() === 1 ? redirect()->route('panel.care_plans.of', Units::key($units->first(), $batch)) : redirect()->route('panel.care_plans.index');

            return $to->with('success', __('care_plans.done.given', ['n' => Display::number($records->count())]));
        });
    }

    /** A day by hand, or a course of so many days. */
    public function create(Request $request): View
    {
        $business = $this->business();
        $of = $this->one($business, old('of', $request->query('of')));

        return view('care_plans::tasks.create', ['of' => $of, 'key' => $of === null ? null : Units::key(...$of), 'herd' => $of === null ? $this->herd($business) : ['flocks' => [], 'animals' => collect()], 'today' => CareSettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(CareTaskRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $of = filled($request->validated('of')) ? ($this->one($this->business(), $request->validated('of')) ?? throw new CareException('gone', [], 'of')) : null;
            $units = $of !== null ? collect([$of[0]]) : $this->animals($this->business(), (array) $request->validated('units', []));

            if ($units->isEmpty()) {
                throw new CareException('nobody', [], 'units');
            }

            $n = CareTasks::add($units, $of[1] ?? null, $request->details(), (string) $request->user()->getKey());
            $to = $units->count() === 1 ? redirect()->route('panel.care_plans.of', Units::key($units->first(), $of[1] ?? null)) : redirect()->route('panel.care_plans.index');

            return $to->with('success', __('care_plans.done.added', ['n' => Display::number($n)]));
        });
    }

    /** Put a plan on a flock or on cows: first the plan, then the first day of each line. */
    public function startForm(Request $request): View
    {
        $business = $this->business();
        $of = $this->one($business, old('of', $request->query('of')));
        $id = old('plan', $request->query('plan'));
        $herd = $of === null ? $this->herd($business) : ['flocks' => [], 'animals' => collect()];
        $plan = is_string($id) && Str::isUuid($id) ? CarePlan::query()->with('steps')->find($id) : null;

        return view('care_plans::tasks.start', [
            'of' => $of, 'key' => $of === null ? null : Units::key(...$of), 'herd' => $herd, 'plan' => $plan, 'today' => CareSettings::today(),
            'plans' => $of !== null ? CarePlans::options($business, CarePlans::kindOf($of[1] ?? $of[0])) : ($herd['animals']->isNotEmpty() ? CarePlans::options($business, 'cow') + CarePlans::options($business, 'calf') : []) + ($herd['flocks'] !== [] ? CarePlans::options($business, 'flock') : []),
            'days' => $plan !== null && $of !== null ? CarePlans::firstDays($of[1] ?? $of[0], $plan) : [],
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $request->merge(['days' => array_map(fn ($d) => is_string($d) ? trim((string) BanglaInput::digits($d)) : $d, (array) $request->input('days', []))]);
        $today = CarbonImmutable::parse(CareSettings::today());
        $v = $request->validate([
            'plan' => ['required', 'uuid'], 'of' => ['nullable', 'string', 'max:40'], 'units' => ['nullable', 'array', 'max:'.(int) LivestockSettings::get('group_max')], 'units.*' => ['uuid'], 'set_days' => ['nullable', 'boolean'],
            'days' => ['nullable', 'array', 'max:'.(int) CareSettings::get('steps_max')], 'days.*' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays((int) CareSettings::get('due_max_days'))->toDateString()],
        ], [], ['plan' => __('care_plans.singular'), 'days.*' => __('care_plans.first_day'), 'units' => __('care_plans.to_whom')]);

        return $this->doing(function () use ($request, $v) {
            $business = $this->business();
            $of = filled($v['of'] ?? null) ? ($this->one($business, $v['of']) ?? throw new CareException('gone', [], 'of')) : null;
            $all = $of !== null ? collect([$of[1] ?? $of[0]]) : $this->animals($business, (array) ($v['units'] ?? []));

            if ($all->isEmpty()) {
                throw new CareException('nobody', [], 'units');
            }

            DB::transaction(fn () => $all->sortBy(fn ($one) => (string) $one->getKey())->each(fn ($one) => CarePlans::start($one, $v['plan'], (string) $request->user()->getKey(), null, ($v['set_days'] ?? false) ? (array) ($v['days'] ?? []) : null)));
            $to = $of !== null ? redirect()->route('panel.care_plans.of', Units::key(...$of)) : redirect()->route('panel.care_plans.index');

            return $to->with('success', __('care_plans.done.started'));
        });
    }

    public function move(Request $request, CareTask $careTask): RedirectResponse
    {
        is_string($request->input('due_on')) && $request->merge(['due_on' => trim((string) BanglaInput::digits($request->input('due_on')))]);
        $today = CarbonImmutable::parse(CareSettings::today());
        $v = $request->validate(['due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays((int) CareSettings::get('due_max_days'))->toDateString()], 'rest' => ['nullable', 'boolean']], [], ['due_on' => __('care_plans.due_on')]);

        return $this->doing(function () use ($careTask, $v) {
            $n = CareTasks::move($careTask, $v['due_on'], (bool) ($v['rest'] ?? false));

            return $this->backTo($careTask)->with('success', __('care_plans.done.moved', ['n' => Display::number($n)]));
        });
    }

    public function drop(Request $request, CareTask $careTask): RedirectResponse
    {
        return $this->doing(function () use ($request, $careTask) {
            CareTasks::drop($careTask, $request->boolean('stop'), (string) $request->user()->getKey());

            return $this->backTo($careTask)->with('success', __('care_plans.done.dropped'));
        });
    }

    public function restore(CareTask $careTask): RedirectResponse
    {
        CareTasks::restore($careTask);

        return redirect()->route('panel.care_plans.tasks.show', $careTask)->with('success', __('care_plans.done.restored'));
    }

    /** It was not given after all: the record goes back with its cost, and the day is open again. */
    public function undo(Request $request, CareTask $careTask): RedirectResponse
    {
        abort_unless($careTask->state === CareTask::DONE && $careTask->record !== null, 404);
        abort_unless($this->mayTakeBack($careTask->record), 403);
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $v = $request->validate(['reason' => ['required', 'string', 'min:'.ReasonRequest::least($careTask->record), 'max:200']], [], ['reason' => __('livestock.fields.reason')]);
        $to = $this->backTo($careTask);

        return $this->takeBack($careTask->record, $v['reason'], (string) $request->user()->getKey(), fn () => $to->with('success', __('care_plans.done.undone')));
    }

    private function backTo(CareTask $task): RedirectResponse
    {
        return redirect()->route('panel.care_plans.of', Units::key($task->unit, $task->batch));
    }

    /** @return array{unit: LivestockUnit, batch: ?\App\Modules\Livestock\Models\LivestockBatch, key: string, who: string, open: Collection<int, CareTask>, past: Collection<int, CareTask>} */
    private function about(LivestockUnit $unit, ?\App\Modules\Livestock\Models\LivestockBatch $batch): array
    {
        $of = $batch ?? $unit;
        $most = (int) CareSettings::get('print_rows');
        $mine = fn () => CareTask::query()->when($batch !== null, fn ($q) => $q->where('livestock_batch_id', $batch->getKey()), fn ($q) => $q->where('livestock_unit_id', $unit->getKey())->whereNull('livestock_batch_id'));

        return [
            'unit' => $unit, 'batch' => $batch, 'key' => Units::key($unit, $batch), 'who' => $batch !== null ? $unit->asset->name.': '.$batch->operation->title : $unit->label(), 'open' => CareTasks::of($of)->limit($most)->get(),
            'past' => $mine()->where('state', '!=', CareTask::OPEN)->with('record')->orderByDesc('due_on')->orderByDesc('created_at')->limit($most)->get(),
        ];
    }
}
