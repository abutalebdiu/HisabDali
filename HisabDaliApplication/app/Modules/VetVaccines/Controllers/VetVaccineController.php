<?php

namespace App\Modules\VetVaccines\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVaccines\Models\VetVaccineKind;
use App\Modules\VetVaccines\Requests\GiveVaccineRequest;
use App\Modules\VetVaccines\Requests\SellVaccineRequest;
use App\Modules\VetVaccines\Support\Sells;
use App\Modules\VetVaccines\Support\SmsRules;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVaccines\Support\VaccineSms;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VetSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M78.03 "টিকা": the days that wait by owner, a vaccine that was given, the
 * next day, the card for the owner, and the sale of one out of the goods.
 * Written by hand (batch 45): it is a process, not a list with a form.
 */
class VetVaccineController extends Controller
{
    private const AHEAD = [7, 30, 90];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = Vaccines::today();
        $ahead = in_array((int) $request->query('days'), self::AHEAD, true) ? (int) $request->query('days') : (int) SmsRules::get('ahead_days');
        $rows = Vaccines::due($business, CareWords::after($today, $ahead, 'day'))->groupBy(fn (VetVaccine $v) => match (true) {
            $v->due_on->toDateString() < $today => 'over', $v->due_on->toDateString() === $today => 'today', default => 'next'
        });
        $send = Access::allows('health.vet.message.send');

        return view('vet_vaccines::index', [
            'groups' => collect(['over', 'today', 'next'])->mapWithKeys(fn (string $k) => [$k => self::byOwner($rows->get($k, collect()))]), 'ahead' => $ahead, 'choices' => self::AHEAD, 'today' => $today,
            'any' => Vaccines::query($business)->exists(), 'waiting' => Sells::waiting($business), 'maySell' => Access::allows('core.sales.sale.create') && Access::allows('health.vet.vaccine.record'),
            'sms' => $send ? VaccineSms::days($business, $today, CareWords::after($today, $ahead, 'day'))->keyBy(fn ($d) => $d->party->getKey().$d->day) : null,
            'texts' => fn ($d) => VaccineSms::text($business, $d->day, $d->animals), 'set' => SmsRules::of($business), 'empty' => $send && SmsRules::of($business)['sms'] === 1 && SmsRules::emptySince($business) !== null,
        ]);
    }

    /** First the animal, then the form for it and the others of its owner. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? $request->query($key) : null;
        $planned = $id('planned') === null ? null : Vaccines::find($business, $id('planned'));
        $visit = $id('visit') === null ? null : (VetVisit::query()->with('animals')->find($id('visit')) ?? abort(404));
        $animal = $planned?->animal ?? ($id('animal') === null ? null : Animals::find($business, $id('animal'))) ?? $visit?->animals->first(fn (VetAnimal $a) => $a->isHere());

        if ($animal === null) {
            $q = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';

            return view('vet_vaccines::choose', ['q' => $q, 'animals' => Animals::search($business, ['q' => $q, 'state' => VetAnimal::HERE])->orderByDesc('vet_animals.created_at')->paginate(20)->withQueryString()]);
        }

        abort_if($planned !== null && $planned->state !== VetVaccine::PLANNED, 404);

        return view('vet_vaccines::create', [
            'animal' => $animal->loadMissing('party'), 'others' => Animals::ofOwner($business, (string) $animal->party_id), 'picked' => $visit !== null && $planned === null ? $visit->animals->map(fn (VetAnimal $a) => (string) $a->getKey())->all() : [(string) $animal->getKey()],
            'planned' => $planned, 'visit' => $visit, 'names' => Vaccines::names($business), 'stock' => Vaccines::stockOptions($business), 'today' => Vaccines::today(), 'formKey' => (string) Str::uuid(), 'byName' => VetSettings::of($business)['vet_name'],
            'listed' => VetVaccineKind::query()->where(fn ($w) => $w->whereNull('species')->orWhere('species', $animal->species))->orderBy('name')->limit(30)->get(),
        ]);
    }

    public function store(GiveVaccineRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $rows = Vaccines::give(CurrentBusiness::get(), $request->validated(), (string) $request->user()->getKey());
            $visit = $request->validated('visit_id');

            return redirect()->to($visit !== null && Route::has('panel.vet_visits.show') && Access::allows('health.vet.visit.view') ? route('panel.vet_visits.show', $visit) : route('panel.vet_vaccines.show', $rows->first()))->with('success', __('vet_vaccines.done.given'));
        });
    }

    public function show(string $vaccine): View
    {
        $row = Vaccines::find(CurrentBusiness::get(), $vaccine);
        // What was given with it in the same press.
        $with = $row->form_key === null ? collect() : Vaccines::query(CurrentBusiness::get())->where('form_key', $row->form_key)->whereKeyNot($row->getKey())->with('animal')->orderBy('line_no')->get();

        return view('vet_vaccines::show', ['row' => $row, 'with' => $with, 'sold' => Sells::sold([(string) $row->getKey()])[(string) $row->getKey()] ?? null, 'next' => Vaccines::query(CurrentBusiness::get())->where('after_id', $row->getKey())->first(), 'today' => Vaccines::today()]);
    }

    public function undo(string $vaccine): RedirectResponse
    {
        return $this->doing(function () use ($vaccine) {
            Vaccines::undo(Vaccines::find(CurrentBusiness::get(), $vaccine));

            return redirect()->route('panel.vet_vaccines.index')->with('success', __('vet_vaccines.done.undone'));
        });
    }

    public function move(Request $request, string $vaccine): RedirectResponse
    {
        is_string($request->input('due_on')) && $request->merge(['due_on' => trim((string) BanglaInput::digits($request->input('due_on')))]);
        $day = $request->validate(['due_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.Vaccines::today(), 'before_or_equal:'.CareWords::after(Vaccines::today(), (int) SmsRules::get('next_max_days'), 'day')]], attributes: ['due_on' => __('vet_vaccines.fields.next_on')])['due_on'];

        return $this->doing(function () use ($vaccine, $day) {
            Vaccines::move(Vaccines::find(CurrentBusiness::get(), $vaccine), $day);

            return redirect()->route('panel.vet_vaccines.show', $vaccine)->with('success', __('vet_vaccines.done.moved'));
        });
    }

    public function drop(string $vaccine): RedirectResponse
    {
        return $this->doing(function () use ($vaccine) {
            Vaccines::drop(Vaccines::find(CurrentBusiness::get(), $vaccine));

            return redirect()->route('panel.vet_vaccines.show', $vaccine)->with('success', __('vet_vaccines.done.dropped'));
        });
    }

    public function restore(string $vaccine): RedirectResponse
    {
        return $this->doing(function () use ($vaccine) {
            Vaccines::restore(Vaccines::find(CurrentBusiness::get(), $vaccine));

            return redirect()->route('panel.vet_vaccines.show', $vaccine)->with('success', __('vet_vaccines.done.restored'));
        });
    }

    /** All vaccines of one animal on paper, for its owner. */
    public function card(string $animal): View
    {
        $business = CurrentBusiness::get();
        $row = Animals::find($business, $animal);

        return view('vet_vaccines::card', ['business' => $business, 'animal' => $row, 'rows' => Vaccines::ofAnimal($row), 'vet' => VetSettings::of($business)]);
    }

    /** The sale of this one, and of what the same owner got on the same day and nobody has sold. */
    public function sell(string $vaccine): View
    {
        $business = CurrentBusiness::get();
        $row = Vaccines::find($business, $vaccine);
        $rows = Sells::waiting($business)->filter(fn (VetVaccine $v) => (string) $v->animal->party_id === (string) $row->animal->party_id && $v->given_on->equalTo($row->given_on))->values();
        abort_unless($rows->contains(fn (VetVaccine $v) => $v->is($row)), 404);

        return view('vet_vaccines::sell', ['row' => $row, 'rows' => $rows, 'today' => Vaccines::today(), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business)]);
    }

    public function saveSale(SellVaccineRequest $request, string $vaccine): RedirectResponse
    {
        try {
            $sale = Sells::sale(CurrentBusiness::get(), $request->validated(), (string) $request->user()->getKey());
        } catch (VetException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        return redirect()->to(Access::allows('core.sales.sale.view') ? route('panel.sales.show', $sale) : route('panel.vet_vaccines.show', $vaccine))->with('success', __('vet_vaccines.done.sold', ['no' => $sale->number]));
    }

    /** One card for an owner and a day. @param Collection<int, VetVaccine> $rows @return Collection<string, Collection<int, VetVaccine>> */
    private static function byOwner(Collection $rows): Collection
    {
        return $rows->groupBy(fn (VetVaccine $v) => $v->animal->party_id.$v->due_on->toDateString());
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (VetException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
