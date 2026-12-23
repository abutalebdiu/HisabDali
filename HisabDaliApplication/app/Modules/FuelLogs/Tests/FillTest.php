<?php

namespace App\Modules\FuelLogs\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\FuelException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\VehicleCosts\Support\CostLines;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.02 A fill and its cost: once in the books, never twice. Added by hand (batch 25). */
class FillTest extends TestCase
{
    use FuelSetup;
    use RefreshDatabase;

    private function refused(callable $do): string
    {
        try {
            $do();
        } catch (FuelException $e) {
            return $e->reason;
        }

        return 'none';
    }

    private function fuelCost(): int
    {
        return VehicleMoney::kinds($this->money())['fuel'];
    }

    public function test_the_quick_form_in_bangla_digits_writes_one_expense_with_the_vehicle(): void
    {
        $rahim = $this->driver($this->business);
        $this->duty($this->cng, $rahim);
        $form = $this->fuelForm(['qty' => '২০', 'amount' => '২,১০০', 'value' => '১২,০০০', 'filled_on' => '২০২৬-১২-২২', 'filled_time' => '১০:১৫', 'pump_name' => 'মেঘনা পাম্প']);
        $this->post(route('panel.fuel_logs.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $fill = $this->lastFill();
        $this->assertSame([20.0, 10500, 210000, true, 12000.0, 'now', 'মেঘনা পাম্প', null, (string) $rahim->id], [$fill->qty, $fill->rate_paisa, $fill->amount_paisa, $fill->is_full, $fill->value, $fill->paid_by, $fill->pump_name, $fill->party_id, (string) $fill->driver_id]);
        $this->assertSame('2026-12-22 04:15', $fill->filled_at->format('Y-m-d H:i'));
        $this->assertSame([210000, -210000, 210000], [$this->balance('5180', asset: $this->cng->id), $this->balance('1010'), $this->fuelCost()]);
        $this->assertSame(['fuel', 'ডিজেল ২০ লিটার, দর ৳১০৫.০০'], [CostLines::all($this->business, $this->cng, '2026-12-01', '2026-12-31', 10)->first()['kind'], CostLines::all($this->business, $this->cng, '2026-12-01', '2026-12-31', 10)->first()['said']]);
        $this->assertSame([12000.0, 'fuel'], [AssetReading::query()->sole()->value, AssetReading::query()->sole()->source]);
        // The same form again is the same fill.
        $this->post(route('panel.fuel_logs.store'), $form)->assertRedirect(route('panel.fuel_logs.show', $fill));
        $this->assertSame([1, 1], [FuelFill::query()->count(), Voucher::query()->count()]);
        $this->get(route('panel.fuel_logs.show', $fill))->assertOk()->assertSee('রহিম মিয়া')->assertSee('মেঘনা পাম্প')->assertSee('১০:১৫');
        $this->assertStringNotContainsString('মেঘনা', (string) json_encode(AuditLog::query()->where('event', 'transport.fleet.fuel.created')->sole()->meta, JSON_UNESCAPED_UNICODE));
    }

    public function test_what_the_form_refuses(): void
    {
        $refuses = fn (array $with, string|array $fields) => $this->post(route('panel.fuel_logs.store'), $this->fuelForm($with))->assertSessionHasErrors($fields);
        $refuses(['value' => ''], 'value');
        $refuses(['qty' => '', 'amount' => ''], 'qty');
        $refuses(['qty' => '20', 'amount' => '2100', 'rate' => '50'], 'amount');
        $refuses(['filled_on' => '2026-12-23'], 'filled_on');
        $refuses(['filled_time' => '18:00'], 'filled_time');
        $refuses(['kind' => 'kerosene'], 'kind');
        $refuses(['paid_by' => 'credit'], 'party_id');
        $refuses(['payment_account_id' => ''], 'payment_account_id');
        $refuses(['paid_by' => 'written'], 'voucher_line_id');
        $refuses(['paid_by' => 'written', 'voucher_line_id' => (string) Str::uuid()], 'voucher_line_id');
        $refuses(['driver_id' => (string) Str::uuid()], 'driver_id');
        $refuses(['operation_id' => (string) Str::uuid()], 'operation_id');
        $refuses(['party_id' => (string) $this->party('অন্য', $this->otherBusiness())->id], 'party_id');
        $this->assertSame([0, 0, 0], [FuelFill::query()->count(), Voucher::query()->count(), AssetReading::query()->count()]);
        // Without a meter it goes with a tick.
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['value' => '', 'meter_broken' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([true, null], [$this->lastFill()->meter_broken, $this->lastFill()->value]);
    }

    public function test_the_meter_does_not_go_back_and_two_fills_of_a_day_have_their_time(): void
    {
        $this->fill('2026-12-10 09:00', 20, 12000);
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['value' => '11900']))->assertSessionHasErrors('value');
        $this->fill('2026-12-15 15:00', 10, 12300);
        // Written later, driven earlier on that day.
        $this->fill('2026-12-15 08:00', 10, 12100);
        $this->assertSame('meter_order', $this->refused(fn () => $this->fill('2026-12-15 10:00', 5, 12050)));
        $this->assertSame('meter_order', $this->refused(fn () => $this->fill('2026-12-15 10:00', 5, 12350)));
        $this->assertSame([3, 3, 3], [FuelFill::query()->count(), AssetReading::query()->count(), Voucher::query()->count()]);
    }

    public function test_on_credit_is_owed_to_the_pump_and_a_new_name_is_one_supplier(): void
    {
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'credit', 'pump_name' => 'পদ্মা ফিলিং']))->assertSessionHasNoErrors();
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'credit', 'pump_name' => 'পদ্মা ফিলিং', 'value' => '12200', 'filled_time' => '11:30', 'qty' => '10', 'amount' => '1050']))->assertSessionHasNoErrors();
        $pump = Party::query()->where('name', 'পদ্মা ফিলিং')->sole();
        $this->assertSame([-315000, 0, 315000], [$this->balance('2010', $pump->id), $this->balance('1010'), $this->fuelCost()]);
        $this->get(route('panel.fuel_logs.pumps'))->assertOk()->assertSee('পদ্মা ফিলিং')->assertSee('এখন বাকি ৳৩,১৫০.০০')->assertSee(route('panel.supplier_payments.create', ['party' => $pump->id]), false);
    }

    public function test_out_of_the_own_stock_it_costs_what_it_was_bought_for(): void
    {
        $item = $this->diesel();
        $before = $this->balance('5180');
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'stock', 'qty' => '২৫.৫', 'amount' => '9999', 'item_id' => $item->id, 'stock_location_id' => $this->store()]))->assertSessionHasNoErrors();
        $fill = $this->lastFill();
        $this->assertSame(['vehicle_fuel', 255000, 10000, 255000], [$fill->voucher->voucher_type, $fill->amount_paisa, $fill->rate_paisa, $this->balance('5180') - $before]);
        $this->assertSame([74.5, 255000], [(float) DB::table('stock_balances')->where('item_id', $item->id)->sum('qty_base'), $this->fuelCost()]);
        $this->get(route('panel.vouchers.show', $fill->voucher_id))->assertOk()->assertSee('গাড়িতে ভরা তেল');
        // Not what is not there, not gas, not an item kept in pieces.
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'stock', 'qty' => '80', 'value' => '12100', 'item_id' => $item->id, 'stock_location_id' => $this->store()]))->assertSessionHas('error');
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'stock', 'kind' => 'cng', 'item_id' => $item->id, 'stock_location_id' => $this->store()]))->assertSessionHasErrors('paid_by');
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'stock', 'item_id' => $this->item()->id, 'stock_location_id' => $this->store()]))->assertSessionHasErrors('item_id');
        Fills::undo($fill, 'ভুল গাড়িতে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([100.0, 0], [(float) DB::table('stock_balances')->where('item_id', $item->id)->sum('qty_base'), $this->fuelCost()]);
    }

    public function test_taking_a_fill_back_takes_money_and_km_and_its_voucher_does_not_go_alone(): void
    {
        $fill = $this->fill('2026-12-10 09:00', 20, 12000);

        try {
            Vouchers::reverse($fill->voucher, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
            $this->fail('the voucher went alone');
        } catch (VoucherException $e) {
            $this->assertSame(__('fuel_logs.errors.from_fill'), $e->getMessage());
        }

        $this->post(route('panel.fuel_logs.undo', $fill), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('panel.fuel_logs.undo', $fill), ['reason' => 'ভুল গাড়িতে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $fill = $this->lastFill();
        $this->assertSame([true, 'reversed', 0, 0], [$fill->isUndone(), $fill->voucher->status, $this->balance('1010'), $this->fuelCost()]);
        $this->assertNotNull(AssetReading::query()->sole()->cancelled_at);
        $this->post(route('panel.fuel_logs.undo', $fill), ['reason' => 'আবার বাতিল করছি এটা'])->assertSessionHasErrors('reason');
        $this->get(route('panel.fuel_logs.show', $fill))->assertOk()->assertSee('ভুল গাড়িতে লেখা হয়েছে');
        // The day is free for the right number.
        $this->fill('2026-12-10 09:00', 20, 11000);
        $this->assertSame(200000, $this->fuelCost());
    }

    public function test_an_expense_written_before_is_named_and_not_written_again(): void
    {
        $old = CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-20', 'asset_id' => $this->cng->id, 'lines' => [
            ['account_id' => $this->account('5120'), 'amount_paisa' => 300000, 'description' => 'ডিজেল'], ['account_id' => $this->account('5120'), 'amount_paisa' => 5000, 'description' => 'টোল'],
        ], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 305000]]], (string) $this->user->id);
        $line = VoucherLine::query()->where('voucher_id', $old->id)->where('description', 'ডিজেল')->value('id');
        $toll = VoucherLine::query()->where('voucher_id', $old->id)->where('description', 'টোল')->value('id');
        $this->get(route('panel.fuel_logs.create', ['asset' => $this->cng->id]))->assertOk()->assertSee($line)->assertDontSee($toll);
        $form = fn (array $more) => $this->fuelForm($more + ['paid_by' => 'written', 'voucher_line_id' => $line, 'filled_on' => '2026-12-20']);
        $this->post(route('panel.fuel_logs.store'), $form(['qty' => '20', 'amount' => '2000']))->assertSessionHasNoErrors();
        // Only what is left of it; without a sum of its own it is all of that.
        $this->post(route('panel.fuel_logs.store'), $form(['qty' => '20', 'amount' => '2000', 'value' => '12100', 'filled_time' => '11:00']))->assertSessionHasErrors('amount');
        $this->post(route('panel.fuel_logs.store'), $form(['qty' => '10', 'amount' => '', 'value' => '12100', 'filled_time' => '11:00']))->assertSessionHasNoErrors();
        $this->assertSame([100000, 10000], [$this->lastFill()->amount_paisa, $this->lastFill()->rate_paisa]);
        $this->assertSame([1, 305000, -305000], [Voucher::query()->count(), $this->balance('5120'), $this->balance('1010')]);
        $this->get(route('panel.fuel_logs.create', ['asset' => $this->cng->id]))->assertOk()->assertDontSee($line);
        // The toll keeps the voucher from being all fuel.
        $this->assertSame([0, 305000], [$this->fuelCost(), $this->money()['cost']]);
        // Taking a fill back leaves the expense; taking the expense back is shown at the fill.
        Fills::undo($this->lastFill(), 'ভুল লেখা হয়েছে এখানে', (string) $this->user->id);
        $this->assertSame(['posted', 305000], [$old->refresh()->status, $this->balance('5120')]);
        Vouchers::reverse($old, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->get(route('panel.fuel_logs.index'))->assertOk()->assertSee('খরচ এখনো খাতায় ওঠেনি');
    }

    public function test_a_cost_that_looks_the_same_is_asked_about_first(): void
    {
        $this->spend('5120', 210000, '2026-12-21', null, 'ডিজেল ভরলাম');
        $form = $this->fuelForm();
        $this->post(route('panel.fuel_logs.store'), $form)->assertSessionHasErrors('confirm');
        $this->assertSame([0, 1], [FuelFill::query()->count(), Voucher::query()->count()]);
        $this->post(route('panel.fuel_logs.store'), ['confirm' => '1'] + $form)->assertSessionHasNoErrors();
        // The same fill a second time, from a new page.
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['value' => '12001', 'filled_time' => '10:05']))->assertSessionHasErrors('confirm');
        $this->assertSame(2, Voucher::query()->count());
    }

    public function test_road_money_is_a_cost_once_when_it_is_settled(): void
    {
        $driver = $this->driver($this->business);
        $fill = $this->fill('2026-12-20 09:00', 20, 12000, ['paid_by' => 'road', 'driver_id' => (string) $driver->id]);
        $this->assertSame([null, 0, 200000], [$fill->voucher_id, $this->balance('1010'), $fill->amount_paisa]);
        $this->get(route('panel.fuel_logs.index'))->assertOk()->assertSee('১টির খরচ এখনো খাতায় ওঠেনি (৳২,০০০.০০)');
        $advance = StaffCash::advance($this->business, ['party_id' => (string) $driver->party_id, 'amount_paisa' => 300000, 'from_account_id' => $this->account('1010'), 'given_on' => '2026-12-19', 'purpose' => 'রাস্তার খরচ', 'asset_id' => (string) $this->cng->id], (string) $this->user->id);
        StaffCash::settle($advance, ['lines' => [['account_id' => $this->account('5120'), 'amount_paisa' => 200000, 'note' => 'তেল']], 'returned_paisa' => 100000, 'return_account_id' => $this->account('1010'), 'settled_on' => '2026-12-21'], (string) $this->user->id);
        $line = VoucherLine::query()->whereHas('voucher', fn ($v) => $v->where('voucher_type', 'staff_settlement'))->where('amount_paisa', 200000)->where('description', 'তেল')->value('id');
        $this->get(route('panel.fuel_logs.show', $fill))->assertOk()->assertSee($line);
        $this->post(route('panel.fuel_logs.link', $fill), ['voucher_line_id' => $line])->assertSessionHasNoErrors();
        $this->assertSame([200000, -200000, 200000, true], [$this->balance('5120'), $this->balance('1010'), $this->fuelCost(), $this->lastFill()->isInBooks()]);
        $this->post(route('panel.fuel_logs.link', $fill), ['voucher_line_id' => $line])->assertSessionHasErrors('voucher_line_id');
        $this->get(route('panel.fuel_logs.index', ['show' => 'open']))->assertOk()->assertSee('এখন এমন কিছু নেই');
        // Taking the settlement back is allowed; the fill says that its cost is gone and can name another.
        Vouchers::reverse($this->lastFill()->voucher, 'ভুল হিসাব লেখা হয়েছে', (string) $this->user->id);
        $this->get(route('panel.fuel_logs.show', $fill))->assertOk()->assertSee('সেটা বাতিল হয়েছে');
    }

    public function test_what_the_driver_pays_is_no_cost_of_the_business(): void
    {
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paid_by' => 'driver', 'kind' => 'cng', 'qty' => '8', 'amount' => '']))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0, 8.0], [Voucher::query()->count(), $this->lastFill()->amount_paisa, $this->money()['cost'], $this->lastFill()->qty]);
        $this->get(route('panel.fuel_logs.show', $this->lastFill()))->assertOk()->assertSee('জানা নেই')->assertSee('ব্যবসার খরচ নয়');
    }

    public function test_the_picture_of_the_bill_is_a_paper_of_the_vehicle(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk', 'local'));
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['paper' => $this->picture()]))->assertSessionHasNoErrors();
        $this->assertSame([(string) $this->cng->id, 'তেলের বিল: ২০ লিটার'], [(string) $this->lastFill()->document->documentable_id, $this->lastFill()->document->title]);
    }

    public function test_a_closed_vehicle_and_another_business(): void
    {
        $theirs = $this->otherBusiness();
        $this->modules($this->business);
        $this->asMember($this->user, $this->business);
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm(['asset_id' => (string) $this->vehicle($theirs, 'ঢাকা থ ৯৯-৯৯৯৯')->id]))->assertNotFound();
        AssetRegister::changeStatus($this->cng, 'sold', 'বিক্রি করা হলো', '2026-12-21');
        $this->assertSame('closed', $this->refused(fn () => $this->fill('2026-12-22 09:00', 10, 100)));
    }

    private function otherBusiness(): Business
    {
        ['business' => $other] = $this->signInOwner('transport');
        $this->asMember($this->user, $this->business);

        return $other;
    }
}
