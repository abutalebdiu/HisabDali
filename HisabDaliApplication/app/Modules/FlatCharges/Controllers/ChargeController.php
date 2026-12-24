<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatCharges\Models\FlatReceipt;
use App\Modules\FlatCharges\Requests\ChargeRequest;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatList;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M50.02 The charge at a glance, of one flat, how much each flat pays, letting off, the settings. Written by hand: agreements of RegularDues, no table of its own (batch 31). */
class ChargeController extends Controller
{
    use ChargePages;

    public function index(Request $request): View
    {
        $business = self::business();
        $today = FlatSettings::today();
        $words = self::words($request);
        $all = ChargeList::rows($business, $today);
        $keep = $words === '' ? null : FlatList::find($all->pluck('flat'), $words)->map(fn (Flat $f) => (string) $f->getKey())->flip();
        $rows = $keep === null ? $all : $all->filter(fn (object $r) => $keep->has($r->id))->values();

        return view('flat_charges::index', $this->page('index') + ['rows' => FlatList::page($rows), 'total' => $all->count(), 'words' => $words, 'month' => Rates::month($today), 'figures' => Charges::figures($business, substr($today, 0, 7).'-01', $today),
            'owed' => (int) $all->sum(fn (object $r) => $r->state['owed']), 'owing' => $all->filter(fn (object $r) => $r->state['owed'] > 0)->count(), 'without' => $all->filter(fn (object $r) => $r->charge === null)->count()]);
    }

    public function flat(Flat $flat): View
    {
        $flat->load('peopleNow.party');
        $receipts = FlatReceipt::query()->where('asset_id', $flat->getKey())->with(['party', 'vouchers.lines.account'])->orderByDesc('day')->orderByDesc('created_at')->limit(36)->get();
        $plans = Charges::plans((string) $flat->business_id, [(string) $flat->getKey()])[(string) $flat->getKey()] ?? [];

        return view('flat_charges::flat', $this->page('index') + ['flat' => $flat, 'state' => Charges::state($flat), 'rates' => Rates::now($flat), 'payer' => Flats::payer($flat), 'receipts' => $receipts, 'offs' => Rates::letOffs($flat),
            // Every sum there was, the newest first.
            'history' => Rates::main($plans[Charges::CHARGE] ?? collect())->reverse()->values(), 'opening' => (int) (((array) Rates::main($plans[Charges::CHARGE] ?? collect())->first()?->getAttribute('attributes'))['opening_paisa'] ?? 0)]);
    }

    public function rates(): View
    {
        $business = self::business();
        $months = [];

        // From next month on, this one, or up to a year back for a building that begins now.
        for ($i = 2; $i >= -12; $i--) {
            $month = now('Asia/Dhaka')->startOfMonth()->addMonthsNoOverflow($i)->format('Y-m');
            $months[$month] = Rates::month($month);
        }

        return view('flat_charges::rates', $this->page('rates') + ['rows' => ChargeList::rows($business), 'set' => FlatSettings::of($business), 'months' => $months, 'month' => substr(FlatSettings::today(), 0, 7)]);
    }

    public function storeRates(ChargeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = self::business();
            $way = (string) $request->validated('way');
            $reserve = $request->paisa('reserve');
            $sums = self::sums($request, $way);
            $rows = array_map(fn (?int $sum) => ['charge' => $sum, 'reserve' => $reserve], $sums);
            $n = Rates::set($business, $rows, (string) $request->validated('month'), (string) $request->user()->getKey());
            // Only to fill in the form next time.
            FlatSettings::save($business, ['charge_way' => $way] + ($way === Rates::EQUAL ? ['charge_paisa' => $request->paisa('charge')] : []) + ($way === Rates::SIZE ? ['charge_rate_paisa' => $request->paisa('rate')] : []) + ($reserve === null ? [] : ['reserve_paisa' => $reserve ?: null]));

            return redirect()->route('panel.flat_charges.index')->with('success', $n === 0 ? __('flat_charges.done.rates_same') : __('flat_charges.done.rates', ['n' => Display::number($n)]));
        }, route('panel.flat_charges.rates'));
    }

    public function opening(ChargeRequest $request, Flat $flat): RedirectResponse
    {
        return $this->doing(function () use ($request, $flat) {
            Rates::opening($flat, (int) $request->paisa('opening'));

            return redirect()->route('panel.flat_charges.flat', $flat)->with('success', __('flat_charges.done.opening'));
        }, route('panel.flat_charges.flat', $flat));
    }

    public function letOff(ChargeRequest $request, Flat $flat): RedirectResponse
    {
        return $this->doing(function () use ($request, $flat) {
            Rates::letOff($flat, strtolower((string) $request->validated('plan')), (string) $request->validated('day'), (int) $request->paisa('left'), (string) $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.flat_charges.flat', $flat)->with('success', __('flat_charges.done.let_off'));
        }, route('panel.flat_charges.flat', $flat));
    }

    public function letOffBack(ChargeRequest $request, Flat $flat): RedirectResponse
    {
        return $this->doing(function () use ($request, $flat) {
            Rates::letOffBack($flat, strtolower((string) $request->validated('plan')), (string) $request->validated('day'));

            return redirect()->route('panel.flat_charges.flat', $flat)->with('success', __('flat_charges.done.let_off_back'));
        }, route('panel.flat_charges.flat', $flat));
    }

    public function settings(): View
    {
        return view('flat_charges::settings', $this->page('settings') + ['set' => FlatSettings::of(self::business())]);
    }

    public function updateSettings(ChargeRequest $request): RedirectResponse
    {
        $v = $request->validated();
        FlatSettings::save(self::business(), ['last_day' => blank($v['last_day'] ?? null) ? null : (int) $v['last_day'], 'bill_words' => $v['bill_words'] ?? null, 'fine_paisa' => $request->paisa('fine_sum'), 'fine_most_paisa' => $request->paisa('fine_most')]);

        return redirect()->route('panel.flat_charges.settings')->with('success', __('flat_charges.done.settings'));
    }
}
