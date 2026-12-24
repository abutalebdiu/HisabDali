<?php

namespace App\Modules\FlatCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\FlatCharges\Support\Levies;
use App\Modules\FlatCosts\Requests\FlatAskRequest;
use App\Modules\FlatCosts\Requests\FlatMeterRequest;
use App\Modules\FlatCosts\Support\FlatAsks;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M50.03, M50.04 Money from the flats: for a big repair (/panel/flat_costs/ask) and by their sub-meters (/panel/flat_costs/meters). Added by hand (batch 31). */
class FlatAskController extends Controller
{
    use SaysNo;

    public function create(Request $request): View
    {
        $business = self::business();
        $asked = $request->query('work');
        $work = is_string($asked) && Works::takes($business, Works::BUILDING, $asked) ? Works::query($business, Works::BUILDING)->find($asked) : null;

        return view('flat_costs::ask', ['plan' => null, 'work' => $work, 'works' => Works::options($business, Works::BUILDING, $work?->getKey() ?? old('work_id')), 'funds' => Funds::options($business, $work?->fund_id),
            'fund' => $work?->fund_id ?? Funds::active($business)->firstWhere('kind', Fund::RESERVE)?->getKey(), 'flats' => Flats::active($business), 'sizes' => ! Flats::active($business)->contains(fn (Flat $f) => ! $f->sq_ft), 'today' => FlatSettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    /** First what every flat would be asked for, then with a yes it is written. */
    public function store(FlatAskRequest $request): View|RedirectResponse
    {
        $business = self::business();
        $data = $request->details();

        if (! $request->boolean('yes')) {
            $page = null;
            $no = $this->trying(function () use (&$page, $business, $data) {
                $page = view('flat_costs::ask', ['plan' => FlatAsks::plan($business, $data), 'data' => $data, 'fundName' => Funds::name($data['fund_id'] ?? null ?: null)]);

                return back();
            });

            return $page ?? $no;
        }

        return $this->trying(function () use ($business, $data, $request) {
            $row = FlatAsks::ask($business, $data, (string) $request->user()->getKey());

            return redirect()->route('panel.flat_charges.levy', $row->levy_id)->with('success', __('flat_costs.done.asked', ['title' => $row->title, 'n' => Display::number(Levies::find($business, (string) $row->levy_id)?->flats ?? 0)]));
        });
    }

    public function meters(): View
    {
        $business = self::business();

        return view('flat_costs::meters', ['rows' => FlatAsks::readings($business), 'flats' => Flats::options($business), 'today' => FlatSettings::today()]);
    }

    /** All that were ticked, or none. */
    public function storeMeters(FlatMeterRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $business = self::business();
            $rows = DB::transaction(fn () => collect($request->pairs())->map(fn (string $flat, string $reading) => FlatAsks::meter($business, $reading, $flat, (string) $request->validated('day'), (string) $request->user()->getKey())));

            return redirect()->route('panel.flat_costs.meters')->with('success', __('flat_costs.done.metered', ['n' => Display::number($rows->count()), 'sum' => Money::show((int) $rows->sum('amount_paisa'))]));
        });
    }
}
