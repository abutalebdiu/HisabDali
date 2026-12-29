<?php

namespace App\Modules\VetVisits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\VetAnimals\Controllers\VetPages;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Requests\VetVisitRequest;
use App\Modules\VetVisits\Support\VetSettings;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M78.02 Visits: the day, who is booked, a new one, what was found and advised, the paper for the owner. Written by hand (batch 45): Support\Visits does the work. */
class VetVisitController extends Controller
{
    use VetPages;

    /** ?day=2027-01-12 */
    public function index(Request $request): View
    {
        $business = self::business();
        $today = Animals::today();
        $day = self::dayAsked($request) ?? $today;
        $visits = Visits::ofDay($business, $day);
        $at = CarbonImmutable::parse($day);

        return view('vet_visits::index', [
            'visits' => $visits, 'day' => $day, 'today' => $today, 'before' => $at->subDay()->toDateString(), 'after' => $at->addDay()->toDateString(), 'money' => VisitBills::figures($business, $visits),
            'again' => $day === $today ? Visits::comingAgain($business, $at->subDays(7)->toDateString(), $today) : collect(), 'old' => $day === $today ? Visits::query($business)->whereIn('state', [VetVisit::BOOKED, VetVisit::HERE])->where('day', '<', $today)->with(['party:id,name,village', 'animals'])->orderByDesc('day')->limit(20)->get() : collect(),
        ]);
    }

    /** Booked for the next days, and who was asked to come again. */
    public function coming(): View
    {
        $business = self::business();
        $from = CarbonImmutable::parse(Animals::today())->addDay();
        $to = $from->addDays((int) VetSettings::get('coming_days'))->toDateString();

        return view('vet_visits::coming', ['visits' => Visits::query($business)->where('state', VetVisit::BOOKED)->where('day', '>=', $from->toDateString())->with(['party:id,name,village', 'animals'])->orderBy('day')->orderBy('serial')->paginate(50), 'again' => Visits::comingAgain($business, $from->toDateString(), $to)]);
    }

    /** First whose animal it is (?q=, a page load), then ?owner=…&animal=…; ?day= and ?after= (a visit after which it was asked to come again). */
    public function create(Request $request): View
    {
        $business = self::business();
        $after = Str::isUuid($request->query('after')) ? Visits::query($business)->with('animals')->find($request->query('after')) : null;
        $asked = array_filter((array) old('animals', $after?->animals->modelKeys() ?? [$request->query('animal')]), 'is_string');
        $owner = self::party($request->query('owner', $after?->party_id)) ?? self::party(Str::isUuid($asked[0] ?? null) ? Animals::query($business)->whereKey($asked[0])->value('party_id') : null);
        $words = self::word($request);

        return view('vet_visits::create', [
            'visit' => (new VetVisit)->forceFill(['day' => self::dayAsked($request) ?? Animals::today(), 'vet_name' => VetSettings::of($business)['vet_name'], 'vet_reg' => VetSettings::of($business)['vet_reg'], 'place' => $after->place ?? VetVisit::CLINIC])->setRelation('animals', collect())->setRelation('medicines', collect()),
            'owner' => $owner, 'animals' => $owner === null ? collect() : Animals::ofOwner($business, (string) $owner->getKey()), 'picked' => $asked, 'words' => $words, 'key' => self::formKey(),
            'found' => $words === '' ? null : Animals::search($business, ['q' => $words, 'state' => VetAnimal::HERE])->orderByDesc('created_at')->limit(60)->get()->groupBy('party_id'),
        ] + $this->choices());
    }

    public function store(VetVisitRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $visit = Visits::save(self::business(), null, $request->values(), (string) $request->user()->getKey());

            return $this->next($request, $visit)->with('success', __('vet_visits.done.'.($visit->state === VetVisit::BOOKED ? 'booked' : 'saved'), ['visit' => $visit->label()]));
        });
    }

    public function show(VetVisit $vetVisit): View
    {
        $visit = $vetVisit->load(['party', 'animals', 'medicines', 'bills.voucher', 'creator:id,name']);

        return view('vet_visits::show', ['visit' => $visit, 'money' => VisitBills::figures(self::business(), [$visit])[(string) $visit->getKey()] ?? null, 'mayUndo' => self::mayCancel($visit)]);
    }

    public function edit(VetVisit $vetVisit): View|RedirectResponse
    {
        if ($vetVisit->state === VetVisit::CANCELLED) {
            return redirect()->route('panel.vet_visits.show', $vetVisit)->with('error', __('vet_visits.errors.state', ['state' => __('vet_visits.states.cancelled')]));
        }

        $visit = $vetVisit->load(['party', 'animals', 'medicines']);

        return view('vet_visits::edit', ['visit' => $visit, 'animals' => $visit->animals->concat(Animals::ofOwner(self::business(), (string) $visit->party_id))->unique(fn (VetAnimal $a) => (string) $a->getKey())->values(), 'picked' => array_filter((array) old('animals', $visit->animals->modelKeys()), 'is_string'), 'billed' => VisitBills::of($visit) !== null] + $this->choices());
    }

    public function update(VetVisitRequest $request, VetVisit $vetVisit): RedirectResponse
    {
        return $this->doing(function () use ($request, $vetVisit) {
            $visit = Visits::save(self::business(), $vetVisit, $request->values(), (string) $request->user()->getKey());

            return $this->next($request, $visit)->with('success', __('vet_visits.done.saved', ['visit' => $visit->label()]));
        });
    }

    /** to = here | done */
    public function step(Request $request, VetVisit $vetVisit): RedirectResponse
    {
        return $this->doing(function () use ($request, $vetVisit) {
            $to = $request->input('to') === VetVisit::DONE ? VetVisit::DONE : VetVisit::HERE;
            $visit = Visits::step($vetVisit, $to);

            return redirect()->back(fallback: route('panel.vet_visits.show', $visit))->with('success', __('vet_visits.done.'.$to, ['visit' => $visit->label()]));
        });
    }

    public function free(VetVisit $vetVisit): RedirectResponse
    {
        return $this->doing(fn () => redirect()->route('panel.vet_visits.show', Visits::free($vetVisit))->with('success', __('vet_visits.done.free', ['visit' => $vetVisit->label()])));
    }

    /** Who records may call off a booking; one that has begun is taken back by who sets the fees. */
    public function cancel(VetVisitRequest $request, VetVisit $vetVisit): RedirectResponse
    {
        abort_unless(self::mayCancel($vetVisit), 403);

        return $this->doing(fn () => redirect()->route('panel.vet_visits.show', Visits::cancel($vetVisit, $request->validated('cancel_why')))->with('success', __('vet_visits.done.cancelled', ['visit' => $vetVisit->label()])));
    }

    public function settings(): View
    {
        return view('vet_visits::settings', ['set' => VetSettings::of(self::business())]);
    }

    public function saveSettings(VetVisitRequest $request): RedirectResponse
    {
        VetSettings::save(self::business(), array_map(strval(...), $request->validated()));

        return redirect()->route('panel.vet_visits.settings')->with('success', __('vet_visits.done.settings'));
    }

    /** "চিকিৎসার কাগজ" */
    public function paper(VetVisit $vetVisit): View|RedirectResponse
    {
        if ($vetVisit->state === VetVisit::CANCELLED) {
            return redirect()->route('panel.vet_visits.show', $vetVisit);
        }

        return view('vet_visits::paper', ['business' => self::business(), 'visit' => $vetVisit->load(['party', 'animals', 'medicines']), 'set' => VetSettings::of(self::business())]);
    }

    private static function mayCancel(VetVisit $visit): bool
    {
        return $visit->state === VetVisit::BOOKED ? Access::allows('health.vet.visit.record') : Access::allows('health.vet.fee.manage');
    }

    private function next(Request $request, VetVisit $visit): RedirectResponse
    {
        return match (true) {
            $request->input('then') === 'bill' && $visit->state !== VetVisit::BOOKED && VisitBills::of($visit) === null && Access::allows('core.sales.sale.create') => redirect()->route('panel.vet_visits.bill', $visit),
            default => redirect()->route('panel.vet_visits.show', $visit),
        };
    }

    /** Names to pick from while typing; whatever is typed stays the vet's own words. @return array{goods: list<string>, vets: list<string>} */
    private function choices(): array
    {
        return [
            'goods' => Item::query()->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->orderBy('name')->limit(500)->pluck('name')->all(),
            'vets' => VetVisit::query()->whereNotNull('vet_name')->distinct()->orderBy('vet_name')->limit(20)->pluck('vet_name')->all(),
        ];
    }
}
