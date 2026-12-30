<?php

namespace App\Modules\Livestock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\BatchRequest;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\UnitFigures;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M30.02 A batch of birds or animals, a cycle of fish: starting it, its page, more of them, counting, opening it again. Ending it is a page of LivestockBooks. Added by hand (batch 25). */
class BatchController extends Controller
{
    use Refuses;

    public function create(LivestockUnit $unit): View
    {
        abort_if($unit->isAnimal() || ! $unit->load('asset')->asset->isActive(), 404);

        return view('livestock::batches.create', ['unit' => $unit, 'running' => $unit->batches()->running()->with('operation')->first(), 'today' => LivestockSettings::today(), 'formKey' => (string) Str::uuid(), 'rows' => $unit->isPond() ? (int) LivestockSettings::get('fish_rows') : 1]);
    }

    public function store(BatchRequest $request, LivestockUnit $unit): RedirectResponse
    {
        return $this->doing(function () use ($request, $unit) {
            $data = $request->validated();
            $title = filled($data['title'] ?? null) ? $data['title'] : strtr(CarbonImmutable::parse($data['starts_on'])->locale('bn')->isoFormat('MMMM YYYY'), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
            $batch = Batches::open($unit, ['title' => $title, 'rows' => $request->headRows()] + $data, (string) $request->user()->getKey());

            return redirect()->route('panel.livestock.batches.show', $batch)->with('success', __('livestock.done.batch'));
        });
    }

    public function show(LivestockBatch $batch): View
    {
        $batch->load(['unit.asset', 'operation', 'kinds', 'creator:id,name']);
        $id = (string) $batch->getKey();

        return view('livestock::batches.show', [
            'batch' => $batch, 'unit' => $batch->unit, 'heads' => Heads::of($batch), 'figures' => UnitFigures::many([(string) $batch->livestock_unit_id])['b-'.$id] ?? null, 'waiting' => Records::waiting($batch->unit, $batch), 'next' => Care::next('livestock_batch_id', [$id]),
            'weights' => UnitFigures::weights($batch->unit, $batch), 'deaths' => Records::manyDeaths($batch), 'records' => $batch->unit->records()->where('livestock_batch_id', $id)->with(['batchKind'])->limit((int) LivestockSettings::get('last_records'))->get(),
            'cost' => Access::allows('agri.livestock.profit.view') ? (UnitFigures::costs($this->business(), [], [$batch])['b-'.$id] ?? 0) : null, 'kinds' => $batch->isRunning() ? Records::kindsFor($batch->unit, $batch) : ($batch->unit->isPond() || $batch->operation->status !== 'completed' ? [] : Records::LATE), 'today' => LivestockSettings::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function update(BatchRequest $request, LivestockBatch $batch): RedirectResponse
    {
        return $this->doing(function () use ($request, $batch) {
            Batches::update($batch, $request->validated());

            return redirect()->route('panel.livestock.batches.show', $batch)->with('success', __('livestock.done.batch_updated'));
        });
    }

    /** More chicks or fry came into the same batch. */
    public function add(BatchRequest $request, LivestockBatch $batch): RedirectResponse
    {
        return $this->doing(function () use ($request, $batch) {
            $v = $request->validated();
            DB::transaction(function () use ($request, $batch, $v) {
                foreach ($request->headRows() as $i => $row) {
                    Heads::put($batch, $row['heads'], (string) $v['why'], (string) $v['done_on'], (string) $request->user()->getKey(), ['kind_name' => $row['name'], 'kg' => $row['kg'], 'note' => $v['note'] ?? null, 'form_key' => $v['form_key'], 'line_no' => $i]);
                }
            });

            return redirect()->route('panel.livestock.batches.show', $batch)->with('success', __('livestock.done.added'));
        });
    }

    public function recount(Request $request, LivestockBatch $batch): RedirectResponse
    {
        $request->merge(['found' => BanglaInput::number($request->input('found'))]);
        $v = $request->validate(['found' => ['required', ...FieldRules::count(0, (int) LivestockSettings::get('heads_max'))], 'kind_id' => [$batch->unit->isPond() && $batch->kinds()->count() > 1 ? 'required' : 'nullable', 'uuid']], attributes: (array) __('livestock.fields'));

        return $this->doing(function () use ($request, $batch, $v) {
            $row = Heads::recount($batch, (int) $v['found'], LivestockSettings::today(), (string) $request->user()->getKey(), ['kind_id' => $v['kind_id'] ?? null]);

            return redirect()->route('panel.livestock.batches.show', $batch)->with('success', __('livestock.done.'.($row === null ? 'count_right' : 'counted')));
        });
    }

    public function reopen(ReasonRequest $request, LivestockBatch $batch): RedirectResponse
    {
        return $this->doing(function () use ($request, $batch) {
            Batches::reopen($batch, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.livestock.batches.show', $batch)->with('success', __('livestock.done.reopened'));
        });
    }
}
