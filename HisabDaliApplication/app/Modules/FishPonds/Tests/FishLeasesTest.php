<?php

namespace App\Modules\FishPonds\Tests;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\FishCycles\Tests\FishSetup;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Support\LeaseCost;
use App\Modules\FishPonds\Support\LeaseNews;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Operations\Support\ScheduleLinks;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.01 Leases of ponds: terms, money by day and by pond, renewing, giving back. Added by hand (batch 47). */
class FishLeasesTest extends TestCase
{
    use FishSetup;
    use RefreshDatabase;

    /** Two ponds of one owner, ৳30,000.01 a year in advance, from 1 January 2026 for two years. @param array<string, mixed> $data */
    private function lease(array $data = []): FishLease
    {
        return Leases::create($this->business, $data + ['form_key' => (string) Str::uuid(), 'ponds' => $data['ponds'] ?? [(string) $this->water('ক', 33)->id, (string) $this->water('খ', 66)->id], 'party_name' => 'রমজান আলী', 'from_on' => '2026-01-01', 'to_on' => '2027-12-31', 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 3000001], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    private function pay(FishLease $lease, int $paisa, array $data = []): Voucher
    {
        return Leases::pay($lease, $data + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-22', 'due' => '2026-01-01', 'amount_paisa' => $paisa, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    public function test_one_lease_of_two_ponds_is_one_reminder_and_its_money_is_shared_to_the_paisa(): void
    {
        $lease = $this->lease();
        $this->assertSame([1000001, 2000000], $lease->ponds->sortBy('amount_paisa')->pluck('amount_paisa')->values()->all());
        $schedule = Schedule::query()->where('schedule_type', 'lease_due')->sole();
        $this->assertSame([(string) $lease->schedule_id, '2026-01-01', '2027-12-31'], [(string) $schedule->id, $schedule->starts_on->toDateString(), $schedule->ends_on->toDateString()]);
        $this->assertSame(route('panel.fish_leases.show', $lease, false), ScheduleLinks::url($schedule));
        $this->assertSame(['lease', 'lease'], Ponds::all($this->business)->map(fn ($u) => $u->asset->ownership)->all());

        $dues = Leases::dues($lease);
        $this->assertSame(['2026-01-01', '2027-01-01'], array_column($dues, 'on'));
        $this->assertTrue($dues[0]['late']);

        $first = $this->pay($lease, 1000000);
        $this->assertSame(1000000, $this->balance('5170'));
        $this->assertSame(333334, $this->balance('5170', (string) $lease->ponds->firstWhere('amount_paisa', 1000001)->unit->asset_id));
        $this->assertSame([1000000, 2000001], [Leases::dues($lease)[0]['written'], Leases::dues($lease)[0]['left']]);
        $this->assertSame('over', $this->fishRefusal(fn () => $this->pay($lease, 2000002)));
        $this->assertSame('due', $this->fishRefusal(fn () => $this->pay($lease, 100, ['due' => '2026-02-01'])));

        // The rest is owed: it stands with the owner, and the day is done.
        $this->pay($lease, 2000001, ['pay' => 'due']);
        $this->assertSame(2000001, Suppliers::owed($this->business, (string) $lease->party_id));
        $this->assertSame(0, Leases::dues($lease)[0]['left']);
        $done = fn () => ScheduleOccurrence::query()->where('schedule_id', $schedule->id)->where('due_on', '2026-01-01')->value('status');
        $this->assertContains($done(), ['done', null]);
        $this->assertSame([2026 => ['due' => 3000001, 'written' => 3000001, 'left' => 0], 2027 => ['due' => 3000001, 'written' => 0, 'left' => 3000001]], Leases::years($lease));

        // Corrected there: the new one is still for this day.
        [$header, $lines] = \App\Modules\IncomeExpense\Support\CategoryVouchers::build('expense', ['voucher_date' => '2026-12-22', 'party_id' => (string) $lease->party_id, 'lines' => [['account_id' => $this->account('5170'), 'amount_paisa' => 900000, 'asset_id' => (string) $lease->ponds[0]->unit->asset_id]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 900000]]]);
        $first = Vouchers::correct($first, 'টাকা কম ছিল', $header, $lines, (string) $this->user->id);
        $this->assertSame([2900001, 100000], [Leases::dues($lease)[0]['written'], Leases::dues($lease)[0]['left']]);

        // Taken back on the page of vouchers: the day is open again.
        Vouchers::reverse($first, 'ভুল লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame(1000000, Leases::dues($lease)[0]['left']);
        $this->assertNotSame('done', $done());
        $this->clean($this->get(route('panel.fish_leases.show', $lease)))->assertSee('রমজান আলী');
    }

    public function test_the_forms_write_pay_take_back_and_refuse(): void
    {
        $a = $this->water('ক', 33);
        $form = ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $a->id], 'party_name' => 'করিম', 'from_on' => '২০২৬-১২-০১', 'to_on' => '2027-11-30', 'freq' => 'half_yearly', 'timing' => 'advance', 'amount' => '১২,০০০'];
        $this->clean($this->get(route('panel.fish_leases.create', ['ponds' => [$a->id]])));
        $this->post(route('panel.fish_leases.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $lease = FishLease::query()->sole();
        $this->assertSame([1200000, '2026-12-01', '2026-12-01'], [$lease->amount_paisa, $lease->from_on->toDateString(), $lease->first_due_on->toDateString()]);
        $this->from(route('panel.fish_leases.create'))->post(route('panel.fish_leases.store'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('ponds');
        $b = $this->water('খ', null);
        $c = $this->water('গ', 10);
        $more = ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $b->id, (string) $c->id]] + $form;
        $this->from(route('panel.fish_leases.create'))->post(route('panel.fish_leases.store'), $more)->assertSessionHasErrors('ponds');
        $this->from(route('panel.fish_leases.create'))->post(route('panel.fish_leases.store'), ['ponds' => [(string) $c->id], 'freq' => 'whole_term', 'to_on' => ''] + $more)->assertSessionHasErrors('to_on');
        $this->from(route('panel.fish_leases.create'))->post(route('panel.fish_leases.store'), ['ponds' => [(string) $c->id], 'party_name' => ''] + $more)->assertSessionHasErrors('party_id');
        $this->from(route('panel.fish_leases.create'))->post(route('panel.fish_leases.store'), ['ponds' => 'x'] + $more)->assertSessionHasErrors('ponds');
        $this->get(route('panel.fish_leases.create'))->assertOk();

        $pay = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-05', 'due' => '2026-12-01', 'amount' => '৫০০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->post(route('panel.fish_leases.pay', $lease), $pay)->assertSessionHasNoErrors();
        $this->post(route('panel.fish_leases.pay', $lease), $pay)->assertSessionHasNoErrors();
        $this->assertSame(500000, $this->balance('5170'));
        $voucher = Leases::vouchers($lease)->sole();
        $this->from(route('panel.fish_leases.show', $lease))->post(route('panel.fish_leases.pay', $lease), ['form_key' => (string) Str::uuid(), 'amount' => '7001'] + $pay)->assertSessionHasErrors('amount');
        $this->from(route('panel.fish_leases.show', $lease))->put(route('panel.fish_leases.update', $lease), $form)->assertSessionHas('error');
        $this->put(route('panel.fish_leases.update', $lease), ['only_note' => 1, 'remind_days' => '১৫', 'note' => 'মুখের কথা'])->assertSessionHasNoErrors();
        $this->assertSame([15, 1200000], [$lease->refresh()->remind_days, $lease->amount_paisa]);
        $this->clean($this->get(route('panel.fish_leases.edit', $lease)));
        $this->post(route('panel.fish_leases.cancel', $lease), ['reason' => 'ভুলে লেখা হয়েছে'])->assertSessionHasErrors('reason');

        $this->post(route('panel.fish_leases.take_back', [$lease, $voucher]), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance('5170'));
        $this->put(route('panel.fish_leases.update', $lease), ['amount' => '15000'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(1500000, $lease->refresh()->amount_paisa);
        $this->assertSame(1, Schedule::query()->where('schedule_type', 'lease_due')->count());
        $this->post(route('panel.fish_leases.cancel', $lease), ['reason' => 'ভুলে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'own'], [$lease->refresh()->state, $a->asset->refresh()->ownership]);
        $this->clean($this->get(route('panel.fish_leases.index')));
    }

    public function test_the_first_payment_of_these_books_can_be_a_later_one(): void
    {
        $lease = $this->lease(['first_due_on' => '2026-06-01']);
        $this->assertSame('2027-01-01', $lease->first_due_on->toDateString());
        $this->assertSame(['2027-01-01'], array_column(Leases::dues($lease), 'on'));
        $late = $this->lease(['timing' => 'in_arrears', 'ponds' => [(string) $this->water('গ')->id]]);
        $this->assertSame(['2026-12-31', '2027-12-31'], Leases::days($late));
        $this->assertSame('first_due', $this->fishRefusal(fn () => $this->lease(['first_due_on' => '2028-06-01', 'ponds' => [(string) $this->water('ঘ')->id]])));
    }

    public function test_the_money_of_a_lease_spread_over_days_adds_up_to_the_paisa(): void
    {
        $lease = $this->lease();
        $big = $lease->ponds->firstWhere('amount_paisa', 2000000)->unit;
        $this->assertSame(['paisa' => 2000000, 'days' => 365], LeaseCost::perDay($big, '2026-01-01', '2026-12-31'));
        $one = LeaseCost::perDay($big, '2026-01-01', '2026-04-10');
        $two = LeaseCost::perDay($big, '2026-04-11', '2026-12-31');
        $this->assertSame([2000000, 365, 100], [$one['paisa'] + $two['paisa'], $one['days'] + $two['days'], $one['days']]);
        $this->assertSame(['paisa' => 4000000, 'days' => 730], LeaseCost::perDay($big, '2025-06-01', '2029-01-01'));
        Leases::giveBack($lease, '2026-07-19', true, (string) $this->user->id);
        $this->assertSame(200, LeaseCost::perDay($big, '2026-01-01', '2026-12-31')['days']);
        $this->assertSame(['paisa' => 0, 'days' => 0], LeaseCost::perDay($this->water('ঙ'), '2026-01-01', '2026-12-31'));
    }

    public function test_a_lease_is_renewed_and_given_back(): void
    {
        $lease = $this->lease(['to_on' => '2026-12-31']);
        $this->pay($lease, 1000000);
        $this->clean($this->get(route('panel.fish_leases.renewal', $lease)))->assertSee('2027-01-01');
        $this->post(route('panel.fish_leases.renew', $lease), ['form_key' => (string) Str::uuid(), 'from_on' => '2027-01-01', 'to_on' => '2027-12-31', 'freq' => 'yearly', 'timing' => 'advance', 'amount' => '35000'])->assertSessionHasNoErrors()->assertRedirect();
        $new = FishLease::query()->running()->sole();
        $this->assertSame([(string) $lease->id, 3500000, '2027-01-01'], [(string) $new->renewed_from_id, $new->amount_paisa, $new->first_due_on->toDateString()]);
        $this->assertSame(['renewed', '2026-12-31'], [$lease->refresh()->state, $lease->ended_on->toDateString()]);
        // What was left of the earlier term is still there and can be paid.
        $this->assertSame([2000001], array_column(Leases::dues($lease), 'left'));
        $this->pay($lease, 2000001);
        $this->assertSame(1, Schedule::query()->where('schedule_type', 'lease_due')->where('status', 'active')->count());
        $this->assertSame('lease_over', $this->fishRefusal(fn () => Leases::giveBack($lease, '2026-12-20', false, null)));

        $batch = $this->stocked($new->ponds->first()->unit);
        $this->clockAt('2027-03-10 12:00');
        $this->assertSame('pond_running', $this->fishRefusal(fn () => Leases::giveBack($new, '2027-03-05', true, null)));
        \App\Modules\FishCycles\Support\Cycles::finish($batch, '2027-03-01', ['left_reason' => 'শেষ মাছ ধরা'], null);
        $this->post(route('panel.fish_leases.return', $new), ['on' => '2027-03-05', 'close' => '1'])->assertSessionHasNoErrors();
        $this->assertCount(0, Ponds::all($this->business));
        $this->assertSame(0, Schedule::query()->where('schedule_type', 'lease_due')->where('status', 'active')->count());
        $this->assertSame([3500000], array_column(Leases::dues($new->refresh()), 'left'));
        $this->clean($this->get(route('panel.fish_leases.index')))->assertSee('রমজান আলী');
    }

    public function test_the_end_is_told_once_without_a_sum_or_a_name(): void
    {
        $this->seed(\App\Modules\Templates\Database\Seeders\NotificationTemplateSeeder::class);
        $this->lease(['to_on' => '2027-01-10']);
        $this->assertSame(1, LeaseNews::run());
        $this->assertSame(0, LeaseNews::run());
        $row = DB::table('notifications')->where('type', LeaseNews::TYPE)->where('channel', 'in_app')->first();
        $this->assertStringContainsString('ক, খ', $row->body);
        $this->assertStringNotContainsString('রমজান', $row->body);
        $this->assertDoesNotMatchRegularExpression('/fish_leases\.|৩০,০০০/u', $row->title.$row->body);
    }

    public function test_leases_need_their_key_and_another_farm_sees_none(): void
    {
        $lease = $this->lease();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.fish_leases.index'))->assertForbidden();
        $this->get(route('panel.fish_ponds.show', $lease->ponds->first()->livestock_unit_id))->assertOk()->assertDontSee('রমজান')->assertDontSee('fish_leases/');

        [, $other] = $this->owner('fish');
        $this->livestockOn($other);
        $this->get(route('panel.fish_leases.show', $lease))->assertNotFound();
        $this->get(route('panel.fish_leases.index'))->assertOk()->assertDontSee('রমজান');
        $this->post(route('panel.fish_leases.return', $lease), ['on' => '2026-12-20'])->assertNotFound();
    }

    public function test_the_pages_in_english(): void
    {
        $lease = $this->lease();
        $this->pay($lease, 5000);
        $this->language('en');

        foreach (['index' => [], 'create' => [], 'show' => [$lease], 'edit' => [$lease], 'renewal' => [$lease]] as $page => $with) {
            $this->clean($this->get(route('panel.fish_leases.'.$page, $with)))->assertDontSee('কিস্তি');
        }
    }
}
