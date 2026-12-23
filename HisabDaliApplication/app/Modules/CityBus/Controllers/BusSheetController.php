<?php

namespace App\Modules\CityBus\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CityBus\Models\BusRound;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTicket;
use App\Modules\CityBus\Requests\BookRequest;
use App\Modules\CityBus\Requests\BusSettingsRequest;
use App\Modules\CityBus\Requests\ReasonRequest;
use App\Modules\CityBus\Requests\RoundRequest;
use App\Modules\CityBus\Requests\SheetRequest;
use App\Modules\CityBus\Requests\StoodRequest;
use App\Modules\CityBus\Support\BusCosts;
use App\Modules\CityBus\Support\BusPeople;
use App\Modules\CityBus\Support\BusSettings;
use App\Modules\CityBus\Support\BusWatch;
use App\Modules\CityBus\Support\SheetMath;
use App\Modules\CityBus\Support\Sheets;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M40.03 The buses of a day, the sheet of one bus with its rounds and tickets, closing the day and opening it again. Added by hand (batch 26). */
class BusSheetController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = self::business();
        $id = (string) $business->getKey();
        $today = BusSettings::today();
        $day = min(self::day($request->query('day')) ?? $today, $today);
        $sheets = BusSheet::query()->where('day', $day)->with(['asset', 'driver.party', 'conductor:id,name', 'rounds', 'tickets', 'costs'])->orderBy('shift')->get();
        $buses = BusPeople::buses($business);
        $sums = $sheets->mapWithKeys(fn (BusSheet $s) => [(string) $s->getKey() => SheetMath::of($s)]);

        return view('city_bus::sheets.index', [
            'day' => $day, 'today' => $today, 'sheets' => $sheets->groupBy(fn (BusSheet $s) => (string) $s->asset_id), 'sums' => $sums->all(),
            // Also one that was sold or put away since.
            'buses' => $buses->concat($sheets->pluck('asset')->filter()->reject(fn (Asset $a) => $buses->contains('id', $a->getKey())))->unique('id')->values(),
            'duties' => Duties::on($id, $day)->groupBy(fn (VehicleDuty $d) => (string) $d->asset_id), 'both' => BusWatch::both($id, $day), 'writes' => $day >= BusSettings::firstDay($business),
            'missing' => $day === $today ? BusWatch::missing($business, $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString())->map(fn (Asset $a) => Vehicles::label($a))->all() : [], 'yesterday' => $yesterday ?? null,
            'total' => ['tickets' => (int) $sums->sum('tickets'), 'costs' => (int) $sums->sum('costs'), 'handed' => (int) $sums->sum('handed')],
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $buses = BusPeople::buses($business);
        $asked = old('asset_id', $request->query('vehicle'));
        $asset = is_string($asked) && Str::isUuid($asked) ? Vehicles::query($business)->whereKey($asked)->first() : ($buses->count() === 1 ? $buses->first() : null);

        if ($asset === null) {
            return view('city_bus::sheets.pick', ['buses' => $buses, 'others' => array_diff_key(BusPeople::vehicles($business), $buses->keyBy('id')->all()), 'day' => self::day($request->query('day'))]);
        }

        $today = BusSettings::today();
        $shift = in_array($request->query('shift'), BusSettings::SHIFTS, true) ? (string) $request->query('shift') : 'full';
        $sheet = (new BusSheet)->forceFill(['business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'day' => min(self::day($request->query('day')) ?? $today, $today), 'shift' => $shift])->setRelation('asset', $asset);
        // The crew and their wages are mostly those of the last time.
        $last = BusSheet::query()->where('asset_id', $asset->getKey())->where('state', '!=', BusSheet::STOOD)->with('costs')->orderByDesc('day')->orderByDesc('created_at')->first();

        return view('city_bus::sheets.create', self::form($business, $sheet, $last) + ['sheet' => $sheet, 'last' => $last, 'key' => (string) Str::uuid(), 'stoodKey' => (string) Str::uuid(), 'today' => $today, 'watch' => BusWatch::of($sheet)]);
    }

    public function store(SheetRequest $request): RedirectResponse
    {
        self::mayClose($request);

        return $this->doing(function () use ($request) {
            $sheet = Sheets::write(self::business(), $request->values(), (string) $request->user()->getKey());

            return $this->to($sheet, __($request->closes() ? 'city_bus.done.closed' : 'city_bus.done.saved'));
        });
    }

    public function stood(StoodRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $sheet = Sheets::stood(self::business(), $request->values(), (string) $request->user()->getKey());

            return $this->to($sheet, __('city_bus.done.stood'));
        }, 'day', 'stood');
    }

    public function show(Request $request, BusSheet $busSheet): View
    {
        $business = self::business();
        $busSheet->load(['asset', 'driver.party', 'conductor:id,name', 'helper:id,name', 'account', 'voucher', 'closer:id,name', 'creator:id,name', 'rounds.busRoute', 'tickets', 'costs']);
        $routes = BusPeople::routes((string) $business->getKey());
        $asked = $request->query('route');
        $last = $busSheet->rounds->last();
        $route = $asked === 'none' ? null : ($routes->firstWhere('id', $asked) ?? $routes->firstWhere('id', $last?->bus_route_id) ?? ($routes->count() === 1 ? $routes->first() : null));

        return view('city_bus::sheets.show', ($busSheet->isDraft() ? self::form($business, $busSheet, null) : []) + [
            'sheet' => $busSheet, 'sums' => SheetMath::of($busSheet), 'routes' => $routes, 'route' => $route, 'watch' => BusWatch::of($busSheet), 'shared' => Sheets::shared((string) $busSheet->asset_id, $busSheet->day->toDateString()),
            'open' => $busSheet->day->toDateString() >= BusSettings::firstDay($business), 'blocked' => self::blocked(), 'reason' => VoucherSettings::range('reason'), 'today' => BusSettings::today(),
        ]);
    }

    public function update(SheetRequest $request, BusSheet $busSheet): RedirectResponse
    {
        self::mayClose($request);

        return $this->doing(function () use ($request, $busSheet) {
            Sheets::change($busSheet, $request->values(), (string) $request->user()->getKey());

            return $this->to($busSheet, __($request->closes() ? 'city_bus.done.closed' : 'city_bus.done.saved'));
        }, 'sheet', 'money');
    }

    public function reopen(ReasonRequest $request, BusSheet $busSheet): RedirectResponse
    {
        if (($why = self::blocked()) !== null) {
            return back()->with('error', $why);
        }

        return $this->doing(function () use ($request, $busSheet) {
            Sheets::reopen($busSheet, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($busSheet, __('city_bus.done.reopened'));
        }, 'reason', 'more');
    }

    public function destroy(BusSheet $busSheet): RedirectResponse
    {
        return $this->doing(function () use ($busSheet) {
            Sheets::drop($busSheet);

            return redirect()->route('panel.bus_sheets.index', ['day' => $busSheet->day->toDateString()])->with('success', __('city_bus.done.dropped'));
        });
    }

    public function round(RoundRequest $request, BusSheet $busSheet): RedirectResponse
    {
        return $this->doing(function () use ($request, $busSheet) {
            Sheets::round($busSheet, $request->values());

            return $this->to($busSheet, __('city_bus.done.round'), 'rounds', $request->validated('route_id'));
        }, 'round', 'rounds');
    }

    public function dropRound(BusSheet $busSheet, BusRound $busRound): RedirectResponse
    {
        abort_unless((string) $busRound->bus_sheet_id === (string) $busSheet->getKey(), 404);

        return $this->doing(function () use ($busSheet, $busRound) {
            Sheets::dropRound($busSheet, $busRound);

            return $this->to($busSheet, __('city_bus.done.round_gone'), 'rounds');
        }, 'round', 'rounds');
    }

    public function book(BookRequest $request, BusSheet $busSheet): RedirectResponse
    {
        return $this->doing(function () use ($request, $busSheet) {
            Sheets::book($busSheet, $request->values());

            return $this->to($busSheet, __('city_bus.done.book'), 'books');
        }, 'first_no', 'books');
    }

    public function dropTicket(BusSheet $busSheet, BusTicket $busTicket): RedirectResponse
    {
        abort_unless((string) $busTicket->bus_sheet_id === (string) $busSheet->getKey(), 404);

        return $this->doing(function () use ($busSheet, $busTicket) {
            Sheets::dropTicket($busSheet, $busTicket);

            return $this->to($busSheet, __('city_bus.done.ticket_gone'), 'books');
        }, 'first_no', 'books');
    }

    public function settings(): View
    {
        return view('city_bus::sheets.settings', ['settings' => BusSettings::of(self::business())]);
    }

    public function saveSettings(BusSettingsRequest $request): RedirectResponse
    {
        BusSettings::save(self::business(), array_map(intval(...), $request->validated()));

        return redirect()->route('panel.bus_sheets.settings')->with('success', __('city_bus.done.settings'));
    }

    /** A real day of the address, or null. */
    public static function day(mixed $day): ?string
    {
        return is_string($day) && preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
    }

    /** What the money form needs. @return array<string, mixed> */
    private static function form(Business $business, BusSheet $sheet, ?BusSheet $last): array
    {
        $id = (string) $business->getKey();

        return ['crew' => BusPeople::crew($id, [$sheet->conductor_id, $sheet->helper_id, $last?->conductor_id, $last?->helper_id]), 'drivers' => BusPeople::drivers($id, $sheet->driver_id), 'accounts' => MoneyAccounts::options(),
            'fills' => BusCosts::fills($sheet), 'elsewhere' => BusCosts::elsewhere($sheet), 'closes' => Access::allows('transport.city_bus.sheet.close')];
    }

    private static function mayClose(SheetRequest $request): void
    {
        abort_if($request->closes() && ! Access::allows('transport.city_bus.sheet.close'), 403);
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private function to(BusSheet $sheet, string $words, string $at = '', ?string $route = null): RedirectResponse
    {
        $back = redirect()->route('panel.bus_sheets.show', array_filter([$sheet->getKey(), 'route' => $route]))->with('success', $words);

        return $at === '' ? $back : $back->withFragment($at);
    }
}
