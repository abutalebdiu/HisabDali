<?php

namespace App\Modules\DairyCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CarePlans\Controllers\CareRefuses;
use App\Modules\CarePlans\Support\CareSettings;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\DairyCosts\Requests\TreatmentRequest;
use App\Modules\DairyCosts\Support\DairyCostSettings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Ramsey\Uuid\Uuid;

/** M58.04 Cows that are treated, whose milk may not be sold, vaccines that are due, and what was given before. Added by hand (batch 35); FatCosts uses it with its own routes and pages (batch 36). */
class DairyHealthController extends Controller
{
    use CareRefuses;

    /** Names of the routes and folder of the views. */
    protected const PAGE = 'panel.dairy_health';

    protected const VIEWS = 'dairy_costs::health';

    public const KINDS = ['treatment', 'vaccine', 'worming'];

    public function index(Request $request): View
    {
        $business = $this->business();
        $today = DairyCostSettings::today();
        $cows = Cows::all($business);
        $id = $request->query('cow');
        $cow = is_string($id) && Str::isUuid($id) ? Cows::find($business, $id) : null;
        $kind = in_array($request->query('kind'), self::KINDS, true) ? $request->query('kind') : null;
        $all = LivestockRecord::query()->standing()->whereIn('kind', self::KINDS)->whereNull('livestock_batch_id')->with(['unitRow.asset'])->orderByDesc('done_on')->orderByDesc('created_at');
        $seesPlan = Access::allows('agri.livestock.plan.view');

        return view(static::VIEWS.'.index', [
            'cows' => $cows, 'cow' => $cow, 'kind' => $kind, 'today' => $today, 'waiting' => $cow === null ? Records::waitingMany($cows->map(fn (LivestockUnit $u) => (string) $u->getKey())->all()) : [],
            'ill' => $cow !== null ? collect() : (clone $all)->where('kind', 'treatment')->where('done_on', '>=', CareWords::after($today, -(int) DairyCostSettings::get('ill_days'), 'day'))->whereIn('livestock_unit_id', $cows->map(fn (LivestockUnit $u) => $u->getKey()))->get()->unique('livestock_unit_id')->values(),
            'due' => $seesPlan && $cow === null ? CareTasks::due($business, CareWords::after($today, (int) CareSettings::get('week_days') - 1, 'day')) : collect(),
            'records' => $all->when($cow, fn ($q) => $q->where('livestock_unit_id', $cow->getKey()))->when($kind, fn ($q) => $q->where('kind', $kind))->paginate((int) DairyCostSettings::get('per_page'))->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $business = $this->business();
        $cows = Cows::all($business);
        $id = old('cow', $request->query('cow'));

        return view(static::VIEWS.'.create', ['cows' => $cows->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => $u->label()])->all(), 'cow' => is_string($id) && $cows->contains(fn (LivestockUnit $u) => (string) $u->getKey() === $id) ? $id : null, 'today' => DairyCostSettings::today(), 'formKey' => (string) Str::uuid()] + $this->costOptions($business));
    }

    public function store(TreatmentRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $cow = $this->animals($this->business(), [(string) $request->validated('cow')])->first();
            $data = $request->details();
            $by = (string) $request->user()->getKey();

            DB::transaction(function () use ($request, $cow, $data, $by) {
                Records::write($cow, null, 'treatment', $data, $by);
                $key = fn (string $what) => Uuid::uuid5($data['form_key'], $what)->toString();
                $more = (int) $request->validated('more_days');
                $first = max(CareWords::after((string) $data['done_on'], 1, 'day'), CareSettings::today());
                $more > 0 && CareTasks::add(collect([$cow]), null, ['form_key' => $key('course'), 'kind' => 'medicine', 'name' => (string) $data['name'], 'due_on' => $first, 'days' => $more, 'remind_days' => 0], $by);
                filled($request->validated('visit_on')) && CareTasks::add(collect([$cow]), null, ['form_key' => $key('visit'), 'kind' => 'other', 'name' => (string) __('dairy_costs.health.visit_task', [], 'bn'), 'due_on' => $request->validated('visit_on')], $by);
            });

            return redirect()->route(static::PAGE.'.index', ['cow' => $cow->getKey()])->with('success', __('dairy_costs.health.saved'));
        });
    }
}
