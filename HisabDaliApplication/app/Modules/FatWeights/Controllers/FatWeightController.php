<?php

namespace App\Modules\FatWeights\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FatCattle\Controllers\RefusesFat;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatList;
use App\Modules\FatWeights\Requests\WeighRequest;
use App\Modules\FatWeights\Support\Weighings;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\FatWeights\Support\WeightSheet;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M59.03 Weighing: one page for all animals of a day, the table by month, the sum by tape, papers. Added by hand (batch 36). */
class FatWeightController extends Controller
{
    use RefusesFat;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $day = $this->day($request);

        return view('fat_weights::index', WeightSheet::of($b, $day, $this->lot($request)) + ['lots' => FatCattle::lots($b), 'may' => Access::allows('agri.livestock.record.create') && $day >= Weighings::firstDay(), 'today' => LivestockSettings::today(), 'first' => Weighings::firstDay()]);
    }

    public function store(WeighRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $day = (string) $request->validated('day');
            $n = Weighings::write(CurrentBusiness::get(), $day, $request->weights(), $request->was(), (string) $request->user()->getKey(), Access::allows('agri.livestock.record.cancel'));

            return redirect()->route('panel.fat_weights.index', array_filter(['day' => $day, 'lot' => $this->lot($request)]))->with('success', $n === 0 ? __('fat_weights.done.nothing') : __('fat_weights.done.saved', ['n' => Display::number($n)]));
        });
    }

    /** A small sum for the haat: girth and length give kilos; nothing is kept. */
    public function tape(Request $request): View
    {
        return view('fat_weights::tape', WeightSheet::tape($request));
    }

    public function months(Request $request): View
    {
        $b = CurrentBusiness::get();
        $lot = $this->lot($request);

        return view('fat_weights::months', Weights::months($b, 12, $lot) + ['lots' => FatCattle::lots($b), 'lot' => $lot]);
    }

    public function paper(Request $request): Response
    {
        return WeightSheet::file(CurrentBusiness::get(), $request->user(), $this->lot($request), false);
    }

    public function export(Request $request): Response
    {
        return WeightSheet::file(CurrentBusiness::get(), $request->user(), $this->lot($request), true);
    }

    /** An empty sheet to write on at the scale. */
    public function blank(Request $request): View
    {
        $b = CurrentBusiness::get();
        $lot = $this->lot($request);
        $animals = FatCattle::all($b)->filter(fn (LivestockUnit $u) => $lot === null || $u->fat?->fat_lot_id === $lot)->values();

        return view('fat_weights::print.blank', ['animals' => $animals, 'weights' => Weights::many($b, $animals->map(fn (LivestockUnit $u) => (string) $u->getKey())->all()), 'layout' => FatList::layout($b), 'title' => __('fat_weights.blank.title'), 'docNumber' => '', 'docDate' => '']);
    }

    private function day(Request $request): string
    {
        $day = old('day', $request->query('day'));
        $day = is_string($day) ? trim((string) BanglaInput::digits($day)) : '';
        $today = LivestockSettings::today();

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today && $day >= CarbonImmutable::parse($today)->subYears(10)->toDateString() ? $day : $today;
    }

    private function lot(Request $request): ?string
    {
        $lot = $request->input('lot');

        return is_string($lot) && isset(FatCattle::lots(CurrentBusiness::get())[$lot]) ? $lot : null;
    }
}
