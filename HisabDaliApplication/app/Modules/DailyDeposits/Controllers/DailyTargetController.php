<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Modules\DailyDeposits\Requests\ManyTargetsRequest;
use App\Modules\DailyDeposits\Requests\RaiseRequest;
use App\Modules\DailyDeposits\Requests\TargetRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayList;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M38.01 What each driver has to bring a day: first amounts, a change from a day on, for many at once, stopping, and what it was before. Added by hand (batch 21). */
class DailyTargetController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $all = DayList::targets(CurrentBusiness::get());
        $kinds = collect($all['rows'])->merge($all['missing'])->countBy('kind')->sortDesc()->all();
        $kind = is_string($request->query('kind')) && isset($kinds[$request->query('kind')]) ? (string) $request->query('kind') : null;
        $only = fn (array $rows) => $kind === null ? $rows : array_values(array_filter($rows, fn ($r) => $r['kind'] === $kind));

        return view('daily_deposits::targets.index', [
            'missing' => $only($all['missing']), 'rows' => $only($all['rows']), 'kinds' => $kinds, 'kind' => $kind, 'today' => DailySettings::today(), 'tomorrow' => CarbonImmutable::parse(DailySettings::today())->addDay()->toDateString(),
        ]);
    }

    /** First amounts of drivers without one, all from the same day. */
    public function store(ManyTargetsRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $chosen = $request->chosen();
            $rows = Roster::current((string) $business->getKey(), DailySettings::today())->filter(fn (VehicleDuty $d) => isset($chosen[(string) $d->getKey()]))
                ->map(fn (VehicleDuty $d) => self::rowOf($d) + $chosen[(string) $d->getKey()])->values()->all();
            $made = Targets::set($business, $rows, (string) $request->validated('from'), (string) $request->user()->getKey());

            return redirect()->route('panel.daily_targets.index')->with('success', __('daily_targets.done.set', ['count' => Display::number(count($made))]));
        }, 'rows');
    }

    public function create(Request $request): View|RedirectResponse
    {
        $duty = is_string($request->query('duty')) ? Roster::current((string) CurrentBusiness::id(), DailySettings::today())->first(fn (VehicleDuty $d) => (string) $d->getKey() === $request->query('duty')) : null;

        return $duty === null ? redirect()->route('panel.daily_targets.index')
            : view('daily_deposits::targets.create', ['duty' => $duty, 'label' => Roster::label($duty->vehicle), 'today' => DailySettings::today()]);
    }

    /** One target with its weekdays. */
    public function storeOne(TargetRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $duty = Roster::current((string) $business->getKey(), DailySettings::today())->first(fn (VehicleDuty $d) => (string) $d->getKey() === $request->validated('duty'));

            if ($duty === null) {
                return redirect()->route('panel.daily_targets.index')->withErrors(['rows' => __('daily_deposits.errors.gone')]);
            }

            [$target] = Targets::set($business, [self::rowOf($duty) + $request->values()], (string) $request->validated('from'), (string) $request->user()->getKey());

            return redirect()->route('panel.daily_targets.show', $target)->with('success', __('daily_targets.done.set', ['count' => Display::number(1)]));
        }, 'amount');
    }

    /** "All CNGs 100 taka more from Friday." */
    public function raise(RaiseRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $kind = $request->validated('kind');
            $chosen = (array) ($request->validated('targets') ?? []);
            $targets = collect(DayList::targets($business)['rows'])->filter(fn ($r) => $request->boolean('all') ? (blank($kind) || $r['kind'] === $kind) : in_array((string) $r['target']->getKey(), $chosen, true))->pluck('target');
            $n = Targets::raise($business, $targets, (string) $request->validated('how'), $request->paisa(), (string) $request->validated('from'), (string) $request->user()->getKey());

            return redirect()->route('panel.daily_targets.index', array_filter(['kind' => $kind]))->with('success', __('daily_targets.done.raised', ['count' => Display::number($n), 'from' => Display::date(CarbonImmutable::parse($request->validated('from')))]));
        }, 'by');
    }

    public function show(string $target): View
    {
        $target = $this->find($target);
        $target->load(['asset', 'party']);

        return view('daily_deposits::targets.show', ['target' => $target, 'history' => Targets::history($target), 'label' => Roster::label($target->asset), 'today' => DailySettings::today(), 'tomorrow' => CarbonImmutable::parse(DailySettings::today())->addDay()->toDateString()]);
    }

    public function update(TargetRequest $request, string $target): RedirectResponse
    {
        return $this->doing(function () use ($request, $target) {
            [$new] = Targets::set(CurrentBusiness::get(), [$request->values() + Targets::rowOf($this->find($target))], (string) $request->validated('from'), (string) $request->user()->getKey());

            return redirect()->route('panel.daily_targets.show', $new)->with('success', __('daily_targets.done.changed', ['from' => Display::date($new->starts_on)]));
        }, 'amount');
    }

    public function stop(Request $request, string $target): RedirectResponse
    {
        $target = $this->find($target);
        $from = BanglaInput::digits($request->input('stop_from'));

        return $this->doing(function () use ($request, $target, $from) {
            if (! is_string($from) || preg_match('/^20\d{2}-\d{2}-\d{2}$/', $from) !== 1 || ! checkdate((int) substr($from, 5, 2), (int) substr($from, 8, 2), (int) substr($from, 0, 4))) {
                return back()->withErrors(['stop_from' => __('daily_targets.errors.day')]);
            }

            Targets::stop(CurrentBusiness::get(), $target, $from, (string) $request->user()->getKey());

            return redirect()->route('panel.daily_targets.index')->with('success', __('daily_targets.done.stopped', ['name' => $target->title, 'from' => Display::date(CarbonImmutable::parse($from))]));
        }, 'from');
    }

    private function find(string $id): Schedule
    {
        return Targets::query((string) CurrentBusiness::id())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private static function rowOf(VehicleDuty $duty): array
    {
        return ['asset_id' => (string) $duty->asset_id, 'party_id' => (string) $duty->driver->party_id, 'shift' => (string) $duty->shift, 'duty_id' => (string) $duty->getKey(), 'driver_id' => (string) $duty->driver_id,
            'title' => $duty->driver->displayName().', '.Vehicles::label($duty->vehicle)];
    }
}
