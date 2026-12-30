<?php

namespace App\Modules\AssetCare\Tests;

use App\Models\Asset;
use App\Models\Document;
use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Models\AssetServiceLog;
use App\Modules\AssetCare\Support\AssetServices;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\AssetCare\Support\ServiceNews;
use App\Modules\AssetCare\Support\ServiceState;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M33.03 Service plans by day and km, the meter, writing one down with its cost, undoing, news. Added by hand (batch 21). */
class AssetServiceTest extends TestCase
{
    use AssetCareSetup, RefreshDatabase;

    /** @return array<string, string> due_on => status */
    private function dates(AssetService $service): array
    {
        return DB::table('schedule_occurrences')->where('schedule_id', $service->refresh()->schedule_id)->orderBy('due_on')->pluck('status', 'due_on')->mapWithKeys(fn ($s, $d) => [substr($d, 0, 10) => $s])->all();
    }

    private function state(AssetService $service): array
    {
        return ServiceState::of($service->refresh(), Readings::of($this->cng));
    }

    /** @return list<string> */
    private function told(): array
    {
        return Notification::withoutGlobalScopes()->where('type', 'asset.service_due')->where('channel', 'in_app')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_a_plan_is_written_with_bangla_digits_and_shows_when_it_is_due(): void
    {
        $this->noMissingWords($this->get(route('panel.asset_services.index'))->assertSee('এখনো কোনো সার্ভিস লেখা হয়নি'));
        $this->noMissingWords($this->get(route('panel.asset_services.create'))->assertSee('সবুজ CNG'));
        $this->noMissingWords($this->get(route('panel.asset_services.create', ['asset' => $this->cng->id, 'pick' => 'engine_oil']))->assertSee('value="ইঞ্জিন অয়েল বদল"', false)->assertSee('value="৩০০০"', false));

        $this->post(route('panel.asset_services.store'), ['asset_id' => $this->cng->id, 'name' => 'ইঞ্জিন অয়েল', 'every_n' => '২', 'every_unit' => 'month', 'every_run' => '৩,০০০', 'run_kind' => 'km', 'start_on' => '২০২৬-১১-০১', 'start_value' => '৯,০০০',
            'now_value' => '১০,৫০০', 'remind_days' => '৫', 'remind_run' => '৫০০', 'expected' => '১,২০০.৫০'])->assertSessionHasNoErrors();
        $service = AssetService::query()->sole();
        $this->assertSame(['2027-01-01', 12000.0, 120050, 5], [$service->next_on->toDateString(), $service->next_total, $service->expected_paisa, $service->remind_days]);
        $this->assertSame(10500.0, AssetReading::query()->sole()->value);
        $this->assertSame(['2027-01-01' => 'pending'], $this->dates($service));
        // Sent twice: one plan.
        $this->post(route('panel.asset_services.store'), ['asset_id' => $this->cng->id, 'name' => 'ইঞ্জিন অয়েল', 'every_n' => '2', 'every_unit' => 'month', 'start_on' => '2026-11-01'])->assertSessionHasErrors('name');
        $schedule = Schedule::query()->findOrFail($service->schedule_id);
        $this->assertSame(['asset_service', (string) $this->cng->id, null, (string) $service->id], [$schedule->schedule_type, (string) $schedule->asset_id, $schedule->party_id, $schedule->getAttribute('attributes')['service_id']]);

        $this->noMissingWords($this->get(route('panel.asset_services.show', $service))->assertSee('প্রতি ২ মাস বা ৩,০০০ কিমি পর পর, যেটা আগে আসে')->assertSee('১২,০০০ কিমি হলে, আর ১,৫০০ কিমি বাকি')->assertSee('তারিখ ০১-০১-২০২৭, আর ১০ দিন'));
        $this->get(route('panel.asset_services.index'))->assertOk()->assertSee('ইঞ্জিন অয়েল');
        $this->get(route('panel.tasks.index'))->assertOk()->assertSee(route('panel.asset_services.show', $service, false));
        $this->noMissingWords($this->get(route('panel.asset_services.edit', $service)));
    }

    public function test_what_a_plan_needs(): void
    {
        $form = ['asset_id' => $this->cng->id, 'name' => 'ব্রেক', 'every_unit' => 'month', 'run_kind' => 'km', 'start_on' => '2026-12-01'];
        $this->post(route('panel.asset_services.store'), $form)->assertSessionHasErrors('every_n');
        $this->post(route('panel.asset_services.store'), $form + ['every_run' => '5000'])->assertSessionHasErrors('start_value');
        $this->post(route('panel.asset_services.store'), ['start_on' => '2026-12-23'] + $form + ['every_n' => 1])->assertSessionHasErrors('start_on');
        $this->post(route('panel.asset_services.store'), $form + ['every_n' => 500])->assertSessionHasErrors('every_n');
        $this->post(route('panel.asset_services.store'), $form + ['every_run' => '5000', 'start_value' => '9000', 'now_value' => '8000'])->assertSessionHasErrors('start_value');
        $this->assertSame([0, 0], [AssetService::query()->count(), AssetReading::query()->count()]);

        // Land has no services, and a sold one neither.
        $land = new Asset(['name' => 'জমি']);
        $land->forceFill(['asset_type' => 'land', 'code' => 'PL-001', 'business_id' => $this->business->id])->save();
        $this->post(route('panel.asset_services.store'), ['asset_id' => $land->id] + $form + ['every_n' => 1])->assertSessionHasErrors('asset_id');
        AssetRegister::changeStatus($this->cng, Asset::SOLD, 'বিক্রি');
        $this->post(route('panel.asset_services.store'), $form + ['every_n' => 1])->assertSessionHasErrors('asset_id');
    }

    public function test_doing_it_writes_the_expense_and_the_next_date_counts_from_that_day(): void
    {
        Storage::fake('local');
        $service = $this->service(['every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0, 'now_value' => 11000.0]);
        $this->assertSame(['2026-12-31' => 'pending'], $this->dates($service));
        $this->noMissingWords($this->get(route('panel.asset_services.done', $service))->assertSee('আগে লেখা ছিল ১১,০০০ কিমি'));

        // The meter must be written only where the plan counts km.
        $box = fn (AssetService $s) => preg_match('/<input[^>]*name="value"[^>]*>/s', (string) $this->get(route('panel.asset_services.done', $s))->getContent(), $m) ? str_contains($m[0], 'required') : null;
        $this->assertSame([true, false], [$box($service), $box($this->service(['name' => 'ধোয়া']))]);

        $form = $this->doneForm(['value' => '১১,১০০', 'work' => 'মবিল আর ফিল্টার', 'cost' => '১,২৫০', 'paper' => UploadedFile::fake()->image('bill.jpg', 300, 300)]);
        $this->post(route('panel.asset_services.done.store', $service), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.asset_services.show', $service));
        $log = AssetServiceLog::query()->sole();
        $voucher = Voucher::query()->sole();
        $this->assertSame(['expense', 125000, 125000, (string) $this->cng->id, '2026-12-22'], [$voucher->voucher_type, (int) $voucher->total_paisa, (int) $voucher->paid_paisa, (string) $voucher->asset_id, $voucher->voucher_date->toDateString()]);
        $this->assertSame([(string) $voucher->id, 125000, 11100.0, '2026-12-31'], [(string) $log->voucher_id, $log->cost_paisa, $log->value, $log->due_on->toDateString()]);
        $this->assertSame((string) $this->cng->id, (string) DB::table('ledger_lines')->where('account_id', $this->account('5160'))->value('asset_id'));
        $this->assertSame([(string) $this->cng->id, 'other'], [($paper = Document::query()->findOrFail($log->document_id))->documentable_id, $paper->kind]);
        $this->assertSame(['2026-12-31' => 'done', '2027-01-21' => 'pending'], $this->dates($service));
        $this->assertSame(['2027-01-21', 14100.0], [$service->refresh()->next_on->toDateString(), $service->next_total]);

        // The same form again, and another one for the same day.
        $this->post(route('panel.asset_services.done.store', $service), ['paper' => null] + $form)->assertSessionHasNoErrors();
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['value' => '11100']))->assertSessionHasErrors('done_on');
        $this->assertSame([1, 1], [AssetServiceLog::query()->count(), Voucher::query()->count()]);

        $this->noMissingWords($this->get(route('panel.asset_services.show', $service))->assertSee('৳১,২৫০')->assertSee('মবিল আর ফিল্টার'));
        $this->noMissingWords($this->get(route('panel.asset_services.asset', $this->cng))->assertSee('৳১,২৫০')->assertSee('২০২৬'));
        $this->get(route('panel.assets.show', $this->cng))->assertOk()->assertSee('সার্ভিসের সময়')->assertSee('ইঞ্জিন অয়েল বদল')->assertSee('কাউকে দিন');
    }

    public function test_undoing_reverses_the_expense_takes_the_reading_away_and_opens_the_old_date(): void
    {
        $service = $this->service(['every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0, 'now_value' => 11000.0]);
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['value' => '11100', 'cost' => '500']))->assertSessionHasNoErrors();
        $log = AssetServiceLog::query()->sole();

        $this->post(route('panel.asset_services.undo', $log), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.asset_services.undo', $log), ['reason' => 'অন্য গাড়ির কাজ ছিল'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['reversed', 0], [Voucher::query()->sole()->status, (int) DB::table('ledger_lines')->where('account_id', $this->account('5160'))->selectRaw('sum(debit) - sum(credit) as n')->value('n')]);
        $this->assertSame(['2026-12-31' => 'pending'], $this->dates($service));
        $this->assertSame(['2026-12-31', 12000.0, null], [$service->refresh()->next_on->toDateString(), $service->next_total, $service->last_on]);
        $this->assertSame(11000.0, Readings::of($this->cng)['km']['value']);
        $this->post(route('panel.asset_services.undo', $log), ['reason' => 'অন্য গাড়ির কাজ ছিল'])->assertSessionHasErrors('reason');
        $this->noMissingWords($this->get(route('panel.asset_services.asset', $this->cng))->assertSee('বাতিল: অন্য গাড়ির কাজ ছিল')->assertSee('৳০'));

        // The day is free again.
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['value' => '11050']))->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-31' => 'done', '2027-01-21' => 'pending'], $this->dates($service));
    }

    public function test_money_not_paid_is_owed_to_the_workshop_and_a_reversed_expense_counts_for_nothing(): void
    {
        $service = $this->service();
        $shop = $this->party('রহমান ওয়ার্কশপ');
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['cost' => '800', 'pay' => 'due', 'payment_account_id' => '']))->assertSessionHasErrors('party_id');
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['cost' => '800', 'pay' => 'due', 'payment_account_id' => '', 'party_id' => $shop->id]))->assertSessionHasNoErrors();
        $voucher = Voucher::query()->sole();
        $this->assertSame([80000, 0], [(int) $voucher->total_paisa, (int) $voucher->paid_paisa]);
        $this->assertSame(80000, (int) DB::table('ledger_lines')->where('party_id', $shop->id)->sum('credit'));

        Vouchers::reverse($voucher, 'খরচের পাতা থেকে বাতিল');
        $this->assertSame(0, AssetServiceLog::query()->sole()->costNow());
        $this->get(route('panel.asset_services.asset', $this->cng))->assertOk()->assertSee('খরচের পাতায় বাতিল')->assertSee('৳০');
        // The service can still be undone.
        $this->post(route('panel.asset_services.undo', AssetServiceLog::query()->sole()), ['reason' => 'আসলে করাই হয়নি'])->assertSessionHasNoErrors();
    }

    public function test_an_early_service_whose_next_day_falls_on_the_old_one_is_open_again(): void
    {
        $service = $this->service(['every_n' => 9, 'start_on' => '2026-12-20']);
        $this->assertSame(['2026-12-29' => 'pending'], $this->dates($service));
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['done_on' => '2026-12-20']))->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-29' => 'pending'], $this->dates($service));

        // A second one written later for an earlier day changes nothing for the next date.
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['done_on' => '2026-12-22']))->assertSessionHasNoErrors();
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['done_on' => '2026-12-21']))->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-29' => 'done', '2026-12-31' => 'pending'], $this->dates($service));
        $this->assertSame('2026-12-22', $service->refresh()->last_on->toDateString());
    }

    public function test_a_date_far_ahead_is_made_by_the_nightly_job_and_told_before_on_and_after_the_day(): void
    {
        $service = $this->service(['every_n' => 6, 'every_unit' => 'month', 'start_on' => '2026-12-22', 'remind_days' => 2]);
        $this->assertSame([], $this->dates($service));

        $this->at('2027-05-30 07:00');
        ScheduleJob::run();
        $this->assertSame(['2027-06-22' => 'pending'], $this->dates($service));

        foreach (['2027-06-19', '2027-06-20', '2027-06-21', '2027-06-22', '2027-06-23', '2027-06-24'] as $day) {
            $this->at($day.' 07:00');
            ReminderJob::run();
            ServiceNews::run();
        }

        $told = $this->told();
        $this->assertCount(3, $told);
        $this->assertStringContainsString('সবুজ CNG', $told[0]);
        $this->assertStringContainsString('আজ করার দিন', $told[1]);
        $this->assertSame('late', $this->state($service)['state']);
    }

    public function test_km_reached_before_the_day_are_told_once(): void
    {
        $service = $this->service(['every_n' => 12, 'every_unit' => 'month', 'every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0, 'now_value' => 11000.0, 'remind_run' => 500.0]);
        $this->assertSame('fine', $this->state($service)['state']);
        $this->post(route('panel.asset_services.readings.store'), ['asset_id' => $this->cng->id, 'kind' => 'km', 'read_on' => '2026-12-22', 'value' => '১১,৬০০'])->assertSessionHasNoErrors();
        $this->assertSame('soon', $this->state($service)['state']);
        $this->assertSame(['told' => 0, 'businesses' => 0], ServiceNews::run());

        $this->at('2026-12-24 07:05');
        Readings::write($this->cng, 'km', '2026-12-24', 12050, (string) $this->owner->id);
        $this->assertSame(['late', -50.0], [$this->state($service)['state'], $this->state($service)['run_left']]);
        $this->assertSame(['told' => 1, 'businesses' => 1], ServiceNews::run());
        $this->assertSame(['told' => 0, 'businesses' => 0], ServiceNews::run());
        $this->assertCount(1, $this->told());
        $this->assertStringContainsString('এখন ১২,০৫০ কিমি, করার কথা ১২,০০০ কিমি হলে', str_replace(['১২০৫০', '১২০০০'], ['১২,০৫০', '১২,০০০'], $this->told()[0]));
        $this->noMissingWords($this->get(route('panel.asset_services.index'))->assertSee('সময় হয়েছে (১)')->assertSee('৫০ কিমি বেশি চলেছে'));

        // Done: the next one is 3,000 km on, and is told again when it comes.
        AssetServices::done($service, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-24', 'value' => 12050], (string) $this->owner->id);
        $this->assertSame(15050.0, $service->refresh()->next_total);
        $this->at('2027-01-10 07:05');
        Readings::write($this->cng, 'km', '2027-01-10', 15100, (string) $this->owner->id);
        $this->assertSame(1, ServiceNews::run()['told']);
    }

    public function test_the_average_use_says_about_which_day(): void
    {
        $service = $this->service(['every_n' => null, 'every_unit' => null, 'every_run' => 3000.0, 'run_kind' => 'km', 'start_on' => '2026-12-12', 'start_value' => 10000.0]);
        $this->assertTrue($this->state($service)['no_reading']);
        $this->assertNull($service->schedule_id);
        Readings::write($this->cng, 'km', '2026-12-12', 10000, null);
        $this->assertNull($this->state($service)['about_on']);
        Readings::write($this->cng, 'km', '2026-12-22', 11000, null);
        $this->assertSame([2000.0, '2027-01-11', 13000.0], [($s = $this->state($service))['run_left'], $s['about_on'], $s['next_value']]);
        $this->get(route('panel.asset_services.show', $service))->assertOk()->assertSee('আনুমানিক ১১-০১-২০২৭')->assertSee('দিনে গড়ে ১০০ কিমি');
    }

    public function test_a_meter_does_not_go_backwards_unless_it_is_a_new_one(): void
    {
        $form = ['asset_id' => $this->cng->id, 'kind' => 'km', 'read_on' => '2026-12-20', 'value' => '50000'];
        $post = fn (array $data) => $this->from(route('panel.asset_services.readings'))->post(route('panel.asset_services.readings.store'), $data + $form);
        $this->noMissingWords($this->get(route('panel.asset_services.readings', ['asset' => $this->cng->id])));
        $post([])->assertSessionHasNoErrors();
        $post(['read_on' => '2026-12-22', 'value' => '৪৯,৯৯৯'])->assertSessionHasErrors('value');
        $post(['read_on' => '2026-12-22', 'value' => '500900'])->assertSessionHasErrors('value');
        $post(['read_on' => '2026-12-19', 'value' => '50001'])->assertSessionHasErrors('value');
        $post(['read_on' => '2026-12-23'])->assertSessionHasErrors('read_on');
        $post(['read_on' => '2026-12-21', 'value' => '50200.5'])->assertSessionHasNoErrors();

        $service = $this->service(['every_n' => null, 'every_unit' => null, 'every_run' => 1000.0, 'run_kind' => 'km', 'start_on' => '2026-12-21', 'start_value' => 50200.5]);
        $post(['read_on' => '2026-12-22', 'value' => '10', 'new_meter' => '1'])->assertSessionHasErrors('reason');
        $post(['read_on' => '2026-12-22', 'value' => '10', 'new_meter' => '1', 'reason' => 'মিটার নষ্ট ছিল'])->assertSessionHasNoErrors();
        $this->assertSame([50210.5, 10.0], [($m = Readings::of($this->cng)['km'])['total'], $m['value']]);
        // 990.0 more of the new meter, which then shows 1,000.
        $this->assertSame([990.0, 1000.0], [($s = $this->state($service))['run_left'], $s['next_value']]);
        $post(['read_on' => '2026-12-22', 'value' => '12'])->assertSessionHasNoErrors();

        $newMeter = AssetReading::query()->where('new_meter', true)->sole();
        $this->post(route('panel.asset_services.readings.cancel', $newMeter), ['reason' => 'ভুল লেখা'])->assertSessionHasErrors('reading');
        $this->post(route('panel.asset_services.readings.cancel', AssetReading::query()->where('value', 12)->sole()), ['reason' => 'ভুল লেখা'])->assertSessionHasNoErrors();
        $this->post(route('panel.asset_services.readings.cancel', $newMeter), ['reason' => 'ভুল লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(50200.5, Readings::of($this->cng)['km']['total']);
        $this->noMissingWords($this->get(route('panel.asset_services.readings', ['asset' => $this->cng->id]))->assertSee('সরানো হয়েছে: ভুল লেখা'));
    }

    public function test_a_reading_of_a_service_goes_only_with_the_service_and_may_be_written_in_the_evening(): void
    {
        $service = $this->service(['every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0]);
        Readings::write($this->cng, 'km', '2026-12-22', 11200, null);
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm())->assertSessionHasErrors('value');
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['value' => '11150']))->assertSessionHasNoErrors();
        $this->assertSame([11200.0, 14150.0], [Readings::of($this->cng)['km']['value'], $service->refresh()->next_total]);
        $this->post(route('panel.asset_services.readings.cancel', AssetReading::query()->where('source', 'service')->sole()), ['reason' => 'ভুল লেখা'])->assertSessionHasErrors('reading');
    }

    public function test_change_stop_start_and_delete(): void
    {
        $service = $this->service();
        $this->put(route('panel.asset_services.update', $service), ['name' => 'মবিল', 'every_n' => '40', 'every_unit' => 'day', 'run_kind' => 'km', 'start_on' => '2026-12-01', 'remind_days' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-10' => 'pending'], $this->dates($service));
        $this->assertSame('মবিল', Schedule::query()->findOrFail($service->schedule_id)->title);

        $this->post(route('panel.asset_services.stop', $service), ['reason' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['stopped', [], 'cancelled'], [$service->refresh()->state, $this->dates($service), Schedule::query()->findOrFail($service->schedule_id)->status]);
        $this->get(route('panel.asset_services.done', $service))->assertRedirect(route('panel.asset_services.show', $service));
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm())->assertSessionHasErrors('done_on');
        $this->noMissingWords($this->get(route('panel.asset_services.index', ['tab' => 'stopped']))->assertSee('মবিল'));
        $this->post(route('panel.asset_services.start', $service))->assertSessionHas('success');
        $this->assertSame(['2027-01-10' => 'pending'], $this->dates($service));

        $schedule = $service->schedule_id;
        $this->delete(route('panel.asset_services.destroy', $service))->assertRedirect(route('panel.asset_services.index'));
        $this->assertSame([0, 0], [AssetService::query()->count(), DB::table('schedule_occurrences')->where('schedule_id', $schedule)->count()]);

        $second = $this->service();
        AssetServices::done($second, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22'], (string) $this->owner->id);
        $this->delete(route('panel.asset_services.destroy', $second))->assertSessionHasErrors('service');
    }

    public function test_selling_the_asset_ends_its_services_and_is_not_held_back_by_them(): void
    {
        $service = $this->service();
        $this->post(route('panel.assets.status', $this->cng), ['status' => 'sold', 'reason' => 'পুরোনো হয়ে গেছে'])->assertSessionHas('success');
        $this->assertSame(['sold', 'stopped', []], [$this->cng->refresh()->status, $service->refresh()->state, $this->dates($service)]);
        $this->post(route('panel.asset_services.start', $service))->assertSessionHasErrors('asset_id');
        $this->noMissingWords($this->get(route('panel.asset_services.asset', $this->cng)));

        AssetRegister::restore($this->cng);
        $this->assertSame('stopped', $service->refresh()->state);
        $this->post(route('panel.asset_services.start', $service))->assertSessionHas('success');
    }

    public function test_who_may_do_what(): void
    {
        $service = $this->service();
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['cost' => '100']));
        $log = AssetServiceLog::query()->sole();

        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.asset_services.index'))->assertOk()->assertDontSee(route('panel.asset_services.create'));
        $this->get(route('panel.asset_services.create'))->assertForbidden();
        $this->post(route('panel.asset_services.undo', $log), ['reason' => 'অন্য গাড়ির কাজ ছিল'])->assertForbidden();
        $this->get(route('panel.asset_services.done', $service))->assertOk()->assertSee('name="cost"', false);
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['done_on' => '2026-12-21']))->assertSessionHasNoErrors();

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.asset_services.show', $service))->assertOk();
        $this->get(route('panel.asset_services.done', $service))->assertForbidden();
        $this->post(route('panel.asset_services.readings.store'), ['asset_id' => $this->cng->id, 'kind' => 'km', 'read_on' => '2026-12-22', 'value' => '5'])->assertForbidden();

        // Somebody who writes services but no expenses: the cost box is not there and what is sent is left out.
        $role = \App\Models\Role::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->id)->where('permission', 'core.ledger.expense.create')->delete();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.asset_services.done', $service))->assertOk()->assertDontSee('name="cost"', false);
        $this->post(route('panel.asset_services.done.store', $service), $this->doneForm(['done_on' => '2026-12-20', 'cost' => '900']))->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::withoutGlobalScope('business')->count());
    }

    public function test_another_business_sees_and_changes_nothing(): void
    {
        $service = $this->service(['every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0, 'now_value' => 9500.0]);
        AssetServices::done($service, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'value' => 9600], (string) $this->owner->id);
        [$log, $reading] = [AssetServiceLog::query()->sole(), AssetReading::query()->where('source', 'hand')->sole()];
        ['business' => $other] = $this->signInOwner('retail');
        $this->partsOn($other, 'M33');
        $theirs = $this->asset('vehicle', 'অন্যের ট্রাক', $other);

        $this->get(route('panel.asset_services.index'))->assertOk()->assertDontSee('সবুজ CNG');
        $this->get(route('panel.asset_services.readings', ['asset' => $this->cng->id]))->assertOk()->assertDontSee('সবুজ CNG');

        foreach (['show', 'done', 'edit'] as $page) {
            $this->get(route('panel.asset_services.'.$page, $service))->assertNotFound();
        }

        $this->get(route('panel.asset_services.asset', $this->cng))->assertNotFound();
        $this->post(route('panel.asset_services.done.store', $service), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22'])->assertNotFound();
        $this->post(route('panel.asset_services.undo', $log), ['reason' => 'অন্য গাড়ির কাজ ছিল'])->assertNotFound();
        $this->post(route('panel.asset_services.readings.cancel', $reading), ['reason' => 'ভুল লেখা'])->assertNotFound();
        $this->post(route('panel.asset_services.readings.store'), ['asset_id' => $this->cng->id, 'kind' => 'km', 'read_on' => '2026-12-22', 'value' => '9900'])->assertNotFound();
        $this->post(route('panel.asset_services.store'), ['asset_id' => $this->cng->id, 'name' => 'ব্রেক', 'every_n' => 1, 'every_unit' => 'month', 'start_on' => '2026-12-01'])->assertNotFound();
        $party = $this->party('আমার মিস্ত্রি');
        $this->post(route('panel.asset_services.store'), ['asset_id' => $theirs->id, 'name' => 'ব্রেক', 'every_n' => 1, 'every_unit' => 'month', 'start_on' => '2026-12-01', 'party_id' => $party->id])->assertSessionHasErrors('party_id');
    }

    public function test_the_pages_in_english_and_the_copy_of_the_business(): void
    {
        $service = $this->service(['name' => 'Oil', 'every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0, 'now_value' => 11000.0]);
        AssetServices::done($service, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'value' => 11100], (string) $this->owner->id);
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);

        foreach (['index' => [], 'create' => ['asset' => $this->cng->id], 'readings' => ['asset' => $this->cng->id]] as $page => $query) {
            $this->noMissingWords($this->get(route('panel.asset_services.'.$page, $query)));
        }

        $this->noMissingWords($this->get(route('panel.asset_services.show', $service))->assertSee('Every 30 days or 3,000 km, whatever comes first')->assertSee('30 days left'));
        $this->noMissingWords($this->get(route('panel.asset_services.done', $service)));
        $this->noMissingWords($this->get(route('panel.asset_services.asset', $this->cng)));

        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([1, 1, 2], [$sets['asset_services']['query']->count(), $sets['asset_service_logs']['query']->count(), $sets['asset_readings']['query']->count()]);
        $this->assertSame(['form_key'], $sets['asset_service_logs']['drop']);
    }

    public function test_the_words_are_the_same_in_both_languages(): void
    {
        $keys = fn (string $locale) => array_keys(\Illuminate\Support\Arr::dot(require app_path('Modules/AssetCare/lang/'.$locale.'/asset_care.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    public function test_the_tables_can_go_and_come_back_with_rows_in_them(): void
    {
        $service = $this->service(['every_run' => 3000.0, 'run_kind' => 'km', 'start_value' => 9000.0, 'now_value' => 11000.0]);
        AssetServices::done($service, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'value' => 11100], (string) $this->owner->id);
        $files = array_map(fn (string $f) => require $f, glob(app_path('Modules/AssetCare/Database/Migrations/*.php')));
        array_map(fn ($m) => $m->down(), array_reverse($files));
        $this->assertSame(0, DB::table('schedules')->where('schedule_type', 'asset_service')->count());
        array_map(fn ($m) => $m->up(), $files);
        $this->assertSame(0, AssetService::query()->count());
        $this->service();
    }
}
