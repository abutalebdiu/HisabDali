<?php

namespace App\Modules\VehicleCosts\Tests;

use App\Models\BusinessModule;
use App\Models\Document;
use App\Models\Voucher;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetServiceLog;
use App\Modules\AssetCare\Support\AssetServices;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\StockService;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Support\VehicleCostException;
use App\Modules\VehicleCosts\Support\VehicleJobs;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M37.05 Writing a repair: books, stock, km, the planned service; taking it back. Added by hand (batch 24). */
class VehicleJobTest extends TestCase
{
    use RefreshDatabase;
    use VehicleCostSetup;

    public function test_a_repair_in_bangla_digits_paid_at_once(): void
    {
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '৩০০', 'value' => '১২,৫০০', 'party_name' => 'মজিদ ওয়ার্কশপ ২', 'bought' => [['name' => 'ব্রেক প্যাড', 'qty' => '২', 'amount' => '৮০০'], ['name' => '', 'qty' => '', 'amount' => '']]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $job = VehicleJob::query()->with('lines')->sole();

        $this->assertSame(['labour' => 30000, 'bought' => 80000], $job->lines->pluck('amount_paisa', 'kind')->all());
        $this->assertSame(110000, $job->total());
        $this->assertSame([110000, 110000], [$this->balance('5160', asset: $this->cng->id), -$this->balance('1010')]);
        $this->assertSame(12500.0, Readings::of($this->cng)['km']['value']);
        $this->assertSame(['মজিদ ওয়ার্কশপ ২', ['supplier']], [$job->party->name, $job->party->roleKeys()]);
        $this->assertSame(['income' => 0, 'cost' => 110000], array_diff_key($this->money(), ['by' => 1]));
        $this->get(route('panel.vehicle_costs.jobs.show', $job))->assertOk()->assertSee('ব্রেক ধরছিল না')->assertSee('৳১,১০০.০০')->assertSee('১২,৫০০ কিমি');

        // The same new name is the same workshop the next time.
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '100', 'party_name' => 'মজিদ ওয়ার্কশপ ২']))->assertSessionHasNoErrors();
        $this->assertSame(1, Party::query()->where('name', 'মজিদ ওয়ার্কশপ ২')->count());
    }

    public function test_part_paid_and_wholly_owed(): void
    {
        $shop = $this->party();
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '500', 'pay' => 'part', 'paid' => '২০০', 'party_id' => $shop->id]))->assertSessionHasNoErrors();
        $this->assertSame([-30000, -20000], [$this->balance('2010', $shop->id), $this->balance('1010')]);
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '1000', 'pay' => 'due', 'party_id' => $shop->id]))->assertSessionHasNoErrors();
        $this->assertSame([-130000, -20000, 150000], [$this->balance('2010', $shop->id), $this->balance('1010'), $this->money()['cost']]);

        foreach ([['pay' => 'due'], ['pay' => 'part', 'paid' => '100']] as $wrong) {
            $this->post(route('panel.vehicle_costs.jobs.store'), $this->form($wrong + ['labour' => '500']))->assertSessionHasErrors('party_id');
        }

        foreach (['500', '600'] as $paid) {
            $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '500', 'pay' => 'part', 'paid' => $paid, 'party_id' => $shop->id]))->assertSessionHasErrors('paid');
        }

        $this->assertSame(2, VehicleJob::query()->count());
    }

    public function test_parts_out_of_the_own_stock_become_a_cost_of_the_vehicle(): void
    {
        $item = $this->item();
        $before = $this->balance('1200') + $this->balance('1220');
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['stock' => [['item_id' => $item->id, 'qty' => '৩', 'stock_location_id' => $this->store()], ['item_id' => '', 'qty' => '', 'stock_location_id' => $this->store()]]]))->assertSessionHasNoErrors();
        $job = VehicleJob::query()->with(['lines', 'partsVoucher'])->sole();

        $this->assertNull($job->expense_voucher_id);
        $this->assertStringStartsWith('VP-', $job->partsVoucher->number);
        $this->assertSame([7000, 9000, 9000, -9000], [StockService::onHand($item->id), $job->total(), $this->balance('5160', asset: $this->cng->id), $this->balance('1200') + $this->balance('1220') - $before]);
        $this->assertSame('repair', $this->money()['by'][0]['kind']);

        // More than there is.
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '500', 'stock' => [['item_id' => $item->id, 'qty' => '8', 'stock_location_id' => $this->store()]]]))->assertSessionHas('error');
        $this->assertSame([1, 7000, 0], [VehicleJob::query()->count(), StockService::onHand($item->id), $this->balance('1010')]);
        // Twice on one form.
        $row = ['item_id' => $item->id, 'qty' => '1', 'stock_location_id' => $this->store()];
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['stock' => [$row, $row]]))->assertSessionHasErrors('stock');

        VehicleJobs::undo($job, 'ভুল গাড়িতে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([10000, 0, 0], [StockService::onHand($item->id), $this->balance('5160', asset: $this->cng->id), $this->money()['cost']]);
    }

    public function test_it_answers_a_planned_service_without_a_second_cost(): void
    {
        $service = AssetServices::create($this->cng, ['name' => 'ইঞ্জিন অয়েল', 'every_n' => 30, 'every_unit' => 'day', 'every_run' => 3000.0, 'run_kind' => 'km', 'start_on' => '2026-11-22', 'start_value' => 9000.0, 'now_value' => 11000.0, 'remind_days' => 3, 'remind_run' => null, 'expected_paisa' => null, 'party_id' => null, 'note' => null], (string) $this->user->id);
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '200', 'service_id' => $service->id]))->assertSessionHasErrors('value');
        $this->assertSame([0, 0], [VehicleJob::query()->count(), $this->balance('1010')]);
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '200', 'value' => '11100', 'service_id' => $service->id]))->assertSessionHasNoErrors();
        $job = VehicleJob::query()->sole();
        $log = AssetServiceLog::query()->sole();

        $this->assertSame([(string) $log->id, null, 20000], [(string) $job->asset_service_log_id, $log->cost_paisa, $this->money()['cost']]);
        $this->assertSame('2027-01-21', $service->refresh()->next_on->toDateString());
        $this->assertSame(1, AssetReading::query()->where('value', 11100)->count());

        VehicleJobs::undo($job, 'দুবার লেখা হয়ে গেছে', (string) $this->user->id);
        $this->assertTrue($log->refresh()->isUndone());
        $this->assertSame(['2026-12-22', 0, 11000.0], [$service->refresh()->next_on->toDateString(), $this->money()['cost'], Readings::of($this->cng)['km']['value']]);
    }

    public function test_a_service_of_another_vehicle_is_refused(): void
    {
        $other = $this->vehicle($this->business, 'ঢাকা থ ১১-৯৯৯৯');
        $service = AssetServices::create($other, ['name' => 'ধোয়া', 'every_n' => 7, 'every_unit' => 'day', 'every_run' => null, 'run_kind' => null, 'start_on' => '2026-12-01', 'start_value' => null, 'remind_days' => 0, 'remind_run' => null, 'expected_paisa' => null, 'party_id' => null, 'note' => null], (string) $this->user->id);
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['service_id' => $service->id]))->assertSessionHasErrors('service_id');
        $this->assertSame([0, 0], [VehicleJob::query()->count(), AssetServiceLog::query()->count()]);
    }

    public function test_undoing_takes_all_of_it_back_once(): void
    {
        $shop = $this->party();
        $job = $this->repair(['value' => 5000.0, 'pay' => 'due', 'party_id' => $shop->id]);
        $url = route('panel.vehicle_costs.jobs.undo', $job);
        $this->post($url, ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'অন্য গাড়ির মেরামত ছিল'])->assertSessionHasNoErrors()->assertRedirect(route('panel.vehicle_costs.jobs.show', $job));
        $this->assertSame([0, 0, []], [$this->balance('2010', $shop->id), $this->money()['cost'], Readings::of($this->cng)]);
        $this->get(route('panel.vehicle_costs.jobs.show', $job))->assertOk()->assertSee('অন্য গাড়ির মেরামত ছিল')->assertDontSee($url, false);
        $this->post($url, ['reason' => 'অন্য গাড়ির মেরামত ছিল'])->assertSessionHasErrors('reason');
        $this->assertSame(0, $this->balance('2010', $shop->id));
    }

    public function test_a_voucher_of_a_repair_does_not_go_alone(): void
    {
        $item = $this->item();
        $job = $this->repair(['stock' => [['item_id' => $item->id, 'qty' => '1', 'stock_location_id' => $this->store()]]]);

        foreach ([$job->expenseVoucher, $job->partsVoucher] as $voucher) {
            try {
                Vouchers::reverse($voucher, 'সাধারণ পাতা থেকে বাতিল', (string) $this->user->id);
                $this->fail('reversed alone');
            } catch (VoucherException $e) {
                $this->assertSame(__('vehicle_costs.errors.from_repair'), $e->getMessage());
            }

            $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee(route('panel.vehicle_costs.jobs.show', $job), false);
        }

        $this->get(route('panel.expenses.show', $job->expense_voucher_id))->assertOk()->assertSee(route('panel.vehicle_costs.jobs.show', $job), false);
        $this->post(route('panel.expenses.reverse', $job->expense_voucher_id), ['reason' => 'সাধারণ পাতা থেকে বাতিল'])->assertSessionHas('error');
        $this->assertSame(2, Voucher::query()->where('status', 'posted')->whereIn('voucher_type', ['expense', 'vehicle_parts'])->count());
        // Another expense goes as before.
        Vouchers::reverse($this->spend('5180', 5000), 'আরেকটা খরচ বাতিল', (string) $this->user->id);
    }

    public function test_the_same_form_twice_is_one_repair(): void
    {
        $form = $this->form(['labour' => '300', 'value' => '700']);
        $this->post(route('panel.vehicle_costs.jobs.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_costs.jobs.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.vehicle_costs.jobs.show', VehicleJob::query()->sole()));
        $this->assertSame([1, 30000], [Voucher::query()->where('voucher_type', 'expense')->count(), $this->money()['cost']]);
    }

    public function test_a_free_repair_and_the_picture_of_the_bill(): void
    {
        Storage::fake((string) config('hisabdali.documents.disk'));
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['title' => 'ওয়ারেন্টিতে মোটর বদল', 'paper' => UploadedFile::fake()->image('bill.jpg', 900, 600)]))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $job = VehicleJob::query()->sole();
        $this->assertSame([null, null, 0], [$job->expense_voucher_id, $job->parts_voucher_id, $this->money()['cost']]);
        $this->assertSame((string) $this->cng->id, (string) Document::query()->findOrFail($job->document_id)->documentable_id);
        $this->get(route('panel.vehicle_costs.jobs.show', $job))->assertOk()->assertSee(route('panel.documents.show', $job->document_id), false);
    }

    public function test_what_the_form_refuses(): void
    {
        $url = route('panel.vehicle_costs.jobs.store');
        $this->post($url, $this->form(['title' => '']))->assertSessionHasErrors('title');
        $this->post($url, $this->form(['done_on' => '2026-12-23']))->assertSessionHasErrors('done_on');
        $this->post($url, $this->form(['bought' => [['name' => 'টায়ার', 'amount' => '']]]))->assertSessionHasErrors('bought.0.amount');
        $this->post($url, $this->form(['bought' => [['name' => '', 'amount' => '500']]]))->assertSessionHasErrors('bought.0.name');
        $this->post($url, $this->form(['labour' => '500', 'payment_account_id' => $this->account('5160')]))->assertSessionHasErrors('payment_account_id');
        $this->repair(['value' => 9000.0]);
        $this->post($url, $this->form(['value' => '8000']))->assertSessionHasErrors('value');
        $service = $this->item('সেবা');
        $service->forceFill(['track_stock' => false])->save();
        $this->post($url, $this->form(['stock' => [['item_id' => $service->id, 'qty' => '1', 'stock_location_id' => $this->store()]]]))->assertSessionHasErrors('stock.0.item_id');
        $this->cng->forceFill(['status' => 'sold'])->save();
        $this->post($url, $this->form(['labour' => '100']))->assertSessionHasErrors('done_on');
        $this->assertSame(1, VehicleJob::query()->count());
        $this->expectException(VehicleCostException::class);
        $this->repair();
    }

    public function test_another_business_sees_and_changes_nothing(): void
    {
        $job = $this->repair();
        $item = $this->item();
        [, $other] = $this->owner();
        $this->withStock($other);
        $theirs = $this->vehicle($other, 'ঢাকা থ ২২-১১১১');
        $party = Party::withoutGlobalScope('business')->where('business_id', $this->business->id)->first() ?? $this->party();
        $form = fn (array $data) => $data + ['form_key' => (string) Str::uuid(), 'asset_id' => $theirs->id, 'done_on' => '2026-12-22', 'title' => 'পরীক্ষা'];

        $this->get(route('panel.vehicle_costs.jobs.show', $job))->assertNotFound();
        $this->get(route('panel.vehicle_costs.vehicle', $this->cng))->assertNotFound();
        $this->post(route('panel.vehicle_costs.jobs.undo', $job), ['reason' => 'অন্যের মেরামত বাতিল'])->assertNotFound();
        $this->post(route('panel.vehicle_costs.jobs.store'), $form(['asset_id' => $this->cng->id]))->assertNotFound();
        $this->post(route('panel.vehicle_costs.jobs.store'), $form(['party_id' => $party->id]))->assertSessionHasErrors('party_id');
        $this->post(route('panel.vehicle_costs.jobs.store'), $form(['stock' => [['item_id' => $item->id, 'qty' => '1', 'stock_location_id' => $this->store()]]]))->assertSessionHasErrors('stock.0.item_id');
        $this->get(route('panel.vehicle_costs.index'))->assertOk()->assertDontSee('২৩৪৫');
        $this->get(route('panel.vehicle_costs.parts'))->assertOk()->assertDontSee('ব্রেক প্যাড');
        $this->get(route('panel.vehicle_costs.parts', ['vehicle' => $this->cng->id]))->assertNotFound();
        $this->assertSame(0, VehicleJob::query()->count());
    }

    public function test_without_the_module_or_the_right_there_are_no_parts_out_of_stock(): void
    {
        $item = $this->item();
        $this->get(route('panel.vehicle_costs.jobs.create', ['asset' => $this->cng->id]))->assertOk()->assertSee('stock[0][qty]', false);
        BusinessModule::query()->where('business_id', $this->business->id)->where('module', 'M09')->update(['enabled' => false]);
        $this->get(route('panel.vehicle_costs.jobs.create', ['asset' => $this->cng->id]))->assertOk()->assertDontSee('stock[0][qty]', false);
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '100', 'stock' => [['item_id' => $item->id, 'qty' => '1', 'stock_location_id' => $this->store()]]]))->assertSessionHasNoErrors();
        $this->assertSame([10000, 10000], [StockService::onHand($item->id), VehicleJob::query()->with('lines')->sole()->total()]);
    }

    public function test_who_may_write_and_who_may_take_back(): void
    {
        $job = $this->repair();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.vehicle_costs.jobs.create'))->assertForbidden();
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '100']))->assertForbidden();

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.vehicle_costs.jobs.create', ['asset' => $this->cng->id]))->assertOk();
        $this->post(route('panel.vehicle_costs.jobs.store'), $this->form(['labour' => '100']))->assertSessionHasNoErrors();
        // Money goes back only with the right to reverse an expense.
        $this->post(route('panel.vehicle_costs.jobs.undo', $job), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertForbidden();

        $this->signInStaff($this->business, 'manager');
        $this->post(route('panel.vehicle_costs.jobs.undo', $job), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertTrue($job->refresh()->isUndone());
    }

    public function test_the_tables_can_go_and_come_back_with_rows_in_them(): void
    {
        $this->repair();
        $file = require glob(app_path('Modules/VehicleCosts/Database/Migrations/*.php'))[0];
        $file->down();
        $file->up();
        $this->assertSame(0, DB::table('vehicle_job_lines')->count());
        $this->repair();
    }
}
