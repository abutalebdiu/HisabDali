<?php

namespace App\Modules\TailorMeasures\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\TailorMeasures\Models\TailorMeasure;
use App\Modules\TailorMeasures\Requests\TailorMeasureRequest;
use App\Modules\TailorMeasures\Requests\TailorSettingsRequest;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\Figures;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorMeasures\Support\Measures;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Modules\TailorMeasures\Support\TypedFigures;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M62.02 Measurements of customers (/panel/tailor_measures) and the settings of the tailor. Figures only for who has measure.view (route). Written by hand: a list by customer, for whom and clothes, not of rows. Added by hand (batch 37). */
class TailorMeasureController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        // Who was measured, the last first: names and clothes, no figures.
        $rows = TailorMeasure::query()->withoutGlobalScope('business')->where('tailor_measures.business_id', $business->getKey())->join('parties', 'parties.id', '=', 'tailor_measures.party_id')
            ->groupBy('party_id', 'parties.name')->selectRaw('party_id, parties.name, max(measured_on)::text as last_on, count(distinct (garment_id, lower(for_whom))) as sets')->orderByRaw('max(measured_on) desc')->orderBy('parties.name')
            ->toBase()->paginate((int) TailorSettings::get('per_page'))->withQueryString();

        return view('tailor_measures::index', ['words' => $words, 'found' => $words === '' ? null : Buyers::search($business, $words), 'rows' => $rows, 'months' => (int) TailorSettings::of($business)['measure_months']]);
    }

    /** A new customer, to measure at once. */
    public function customer(Request $request): RedirectResponse
    {
        $request->merge(['mobile' => BanglaInput::mobile($request->input('mobile'))]);
        $data = $request->validate(['name' => ['required', ...FieldRules::shortText(100)], 'mobile' => ['nullable', ...FieldRules::mobile()]], [], ['name' => __('tailor_measures.fields.name'), 'mobile' => __('tailor_measures.fields.mobile')]);

        return $this->doing(fn () => redirect()->route('panel.tailor_measures.create', Customers::of(CurrentBusiness::get(), $data)->getKey()));
    }

    public function show(string $party): View
    {
        $business = CurrentBusiness::get();
        $person = Customers::find($business, $party);

        return view('tailor_measures::show', ['party' => $person, 'groups' => Measures::of($business, $party)->groupBy(fn (TailorMeasure $m) => Measures::key($m->garment_id, $m->for_whom)), 'months' => (int) TailorSettings::of($business)['measure_months']]);
    }

    /** ?garment=…&who=…: the boxes start with the last figures. */
    public function create(Request $request, string $party): View
    {
        TypedFigures::open();
        $business = CurrentBusiness::get();
        $person = Customers::find($business, $party);
        $garments = Garments::of($business);
        $id = old('garment_id', $request->query('garment'));
        $garment = Str::isUuid($id) ? $garments->firstWhere('id', $id) : null;
        $who = Measures::who(old('for_whom', $request->query('who')));
        $last = $garment === null ? null : Measures::last($business, $party, (string) $garment->getKey(), $who);

        return view('tailor_measures::create', ['party' => $person, 'garments' => $garments, 'garment' => $garment, 'who' => $who, 'last' => $last, 'typed' => Figures::typed($last?->figures)]);
    }

    public function store(TailorMeasureRequest $request, string $party): RedirectResponse
    {
        return $this->doing(function () use ($request, $party) {
            $business = CurrentBusiness::get();
            $person = Customers::find($business, $party);
            $v = $request->validated();
            $garment = Garments::of($business)->firstWhere('id', $v['garment_id']) ?? throw new TailorException('tailor_measures.garment', [], 'garment_id');
            $figures = Figures::of($garment, (array) ($v['figures'] ?? []), $v['sit'] ?? null) ?? throw new TailorException('tailor_measures.empty', [], 'figures');
            Measures::save($business, $person, $garment, Measures::who($v['for_whom'] ?? ''), $figures, $v['measured_on'] ?? null, (string) $request->user()->getKey());

            return redirect()->route(Access::allows('commerce.tailoring.measure.view') ? 'panel.tailor_measures.show' : 'panel.tailor_measures.create', $party)->with('success', __('tailor_measures.done.saved'));
        });
    }

    /** For the tailor: figures and how it should sit; no mobile, no price. */
    public function slip(TailorMeasure $tailorMeasure): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, 'a5');

        return view('tailor_measures::slip', ['layout' => $layout, 'title' => __('tailor_measures.slip.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::num($layout, $tailorMeasure->measured_on->format('d-m-Y')), 'm' => $tailorMeasure->load(['party', 'garment'])]);
    }

    public function drop(TailorMeasure $tailorMeasure): RedirectResponse
    {
        Measures::drop(CurrentBusiness::get(), $tailorMeasure->load(['party', 'garment']));

        return redirect()->route('panel.tailor_measures.show', $tailorMeasure->party_id)->with('success', __('tailor_measures.done.dropped'));
    }

    public function erase(string $party): RedirectResponse
    {
        $business = CurrentBusiness::get();
        Measures::erase($business, Customers::find($business, $party));

        return redirect()->route('panel.tailor_measures.index')->with('success', __('tailor_measures.done.erased'));
    }

    public function settings(): View
    {
        return view('tailor_measures::settings', ['set' => TailorSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(TailorSettingsRequest $request): RedirectResponse
    {
        TailorSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.tailor_settings.index')->with('success', __('tailor_measures.done.settings'));
    }
}
