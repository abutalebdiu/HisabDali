<?php

namespace App\Modules\ChargingGarage\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\ChargingGarage\Requests\SheetRequest;
use App\Modules\ChargingGarage\Support\Bill;
use App\Modules\ChargingGarage\Support\ChargingException;
use App\Modules\ChargingGarage\Support\ChargingReport;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\Logs;
use App\Modules\ChargingGarage\Support\MonthBills;
use App\Modules\ChargingGarage\Support\MonthSheet;
use App\Modules\ChargingGarage\Support\Sheet;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M40.04 The list of a night with one press for each vehicle, the month by customer, and who owes. Added by hand (batch 26). */
class ChargingSheetController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $night = self::night($request->query('night'));
        $before = Months::add(Months::now(), -1);

        return view('charging_garage::sheet.index', [
            'night' => $night, 'today' => ChargingSettings::today(), 'isOpen' => ChargingSettings::isOpen($business, $night), 'lock' => ChargingSettings::lockDate($business), 'backDays' => ChargingSettings::of($business)['back_days'],
            'accounts' => $this->accounts(), 'any' => ChargingVehicle::query()->exists(), 'before' => $before, 'unbilled' => MonthBills::waitingCount($business, $before),
        ] + Sheet::of($business, $night));
    }

    public function store(SheetRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $night = (string) $request->validated('night');
        $back = redirect()->route('panel.charging.index', ['night' => $night]);
        [$ids, $do] = $request->pressed();

        if ($ids === [] || $do === null) {
            return $back->withInput($request->except('_token'))->withErrors(['picked' => __('charging.errors.pick')]);
        }

        $vehicles = ChargingVehicle::query()->whereIn('id', $ids)->get()->keyBy(fn ($v) => (string) $v->getKey());
        $account = $request->validated('account_id') ?: array_key_first($this->accounts());
        [$done, $sum, $paid, $errors, $one] = [[], 0, 0, [], null];

        foreach ($ids as $id) {
            if (($vehicle = $vehicles->get($id)) === null) {
                continue;
            }

            $row = (array) ($request->validated('rows')[$id] ?? []);
            $check = Validator::make($row, ['before' => ['nullable', 'numeric', 'decimal:0,3', 'min:0'], 'after' => ['nullable', 'numeric', 'decimal:0,3', 'min:0']], [], (array) __('charging.fields'));

            if ($check->fails()) {
                $errors["rows.{$id}"] = (string) $check->errors()->first();

                continue;
            }

            $milli = fn (string $f): ?int => blank($row[$f] ?? null) || $do === 'absent' ? null : Num::parse((string) $row[$f], Num::QTY);

            try {
                // Each vehicle on its own: one that is refused does not lose the others.
                $log = Logs::write($business, $vehicle, $night, SheetRequest::meaning($do) + ['form_key' => (string) Str::uuid(), 'before' => $milli('before'), 'after' => $milli('after'), 'account_id' => $account, 'sheet' => true], (string) $request->user()->getKey());
                [$sum, $paid, $one] = [$sum + $log->amount_paisa, $paid + $log->paidPaisa(), $log];
                $done[] = $id;
            } catch (ChargingException|VoucherException|PostingException $e) {
                $errors["rows.{$id}"] = Bill::words($e);
            }
        }

        // What was typed and ticked for the others is still there.
        $back->withInput(['picked' => array_values(array_diff((array) $request->validated('picked'), $done)), 'rows' => array_diff_key((array) $request->input('rows'), array_flip($done)), 'account_id' => $request->input('account_id')]);

        if ($errors !== []) {
            $back->withErrors($errors + (count($ids) > 1 ? ['picked' => __('charging.some_failed', ['count' => Display::number(count($errors))])] : []));
        }
        if ($done !== []) {
            $back->with('success', count($done) === 1 ? __('charging.done.one', ['name' => $one->vehicle_name, 'state' => __('charging.states.'.$one->state)]).($sum > 0 ? ' '.Money::show($sum) : '') : __('charging.done.many', ['count' => Display::number(count($done)), 'sum' => Money::show($sum), 'paid' => Money::show($paid)]));
        }

        return match (true) {
            count($ids) > 1 => $back,
            $errors !== [] => $back->withFragment('v-'.$ids[0]),
            default => $back->withFragment(self::next($vehicles->first(), $night)),
        };
    }

    public function month(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = self::pastMonth($request->query('month'));
        ['rows' => $rows, 'sums' => $sums] = MonthSheet::of($business, $month);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return ChargingReport::month($business, $request->user(), $month, $rows, $sums, $format);
        }

        return view('charging_garage::sheet.month', ['month' => $month, 'rows' => $rows, 'sums' => $sums, 'unbilled' => MonthBills::waitingCount($business, $month), 'formats' => $rows === [] ? [] : $this->formats($request, ChargingReport::MONTH)]);
    }

    public function dues(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $dues = MonthSheet::dues($business);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return ChargingReport::dues($business, $request->user(), $dues['rows'], $dues['totals'], $format);
        }

        return view('charging_garage::sheet.dues', $dues + ['formats' => $dues['rows'] === [] ? [] : $this->formats($request, ChargingReport::DUES)]);
    }

    /** Where the page goes on after one press: the next vehicle of the list that is not written. */
    private static function next(?ChargingVehicle $vehicle, string $night): string
    {
        $next = $vehicle === null ? null : ChargingVehicle::query()->active()->where('regular', true)->where('since_on', '<=', $night)->where('name', '>', $vehicle->name)
            ->whereDoesntHave('logs', fn ($q) => $q->standing()->where('night_on', $night))->orderBy('name')->value('id');

        return $next === null ? 'written' : 'v-'.$next;
    }

    /** The night of the address; the one people write now when it is none. */
    public static function night(mixed $given): string
    {
        $day = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

        return $day !== '' && Validator::make(['day' => $day], ['day' => FieldRules::businessDate()])->passes() ? $day : ChargingSettings::night(CurrentBusiness::get());
    }

    /** A month up to this one, not older than five years. */
    public static function pastMonth(mixed $given): string
    {
        $month = Months::parse($given) ?? Months::now();

        return $month <= Months::now() && $month >= Months::add(Months::now(), -60) ? $month : Months::now();
    }
}
