<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\ArrearsList;
use App\Modules\DailyDeposits\Support\DailyException;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\LetOffs;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M38.04 A driver let off, a due given up: the accounts, never more than owed, limits, taken back, profit and the closing of a year. Added by hand (batch 22). */
class LetOffTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    public function test_letting_off_a_day_and_giving_up_old_dues(): void
    {
        [$user, $business, $driver, $duty] = $this->ready();
        $this->clockAt('2026-12-24 12:00');
        DayBook::run();
        $row = $this->row($business);
        $send = $this->letForm('waiver', '২০০', ['for' => (string) $row->id]);
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $send)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'রহিম-কে ৳২০০.০০ ছাড় দেওয়া হয়েছে।');
        // Pressed twice: once.
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $send)->assertSessionHas('success', 'এটা আগেই লেখা হয়েছে, আবার লেখা হয়নি।');
        $let = DailyLetOff::query()->sole();
        $this->assertSame([20000, 120000, -140000], [$this->book($business, '4960', $duty->vehicle), $this->owes($business, $driver), $this->book($business, '4950')]);
        $this->assertSame([(string) $duty->asset_id, (string) $user->id, '2026-12-24', 0], [(string) $let->asset_id, (string) $let->created_by, $let->day->toDateString(), $let->late_days]);
        $this->assertStringStartsWith('DW-', $let->voucher->number);
        // It came off its own day.
        $this->assertSame([50000, 70000], array_column(Arrears::of((string) $business->id, [(string) $driver->party_id])[(string) $driver->party_id], 'left'));

        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '600.50'))->assertSessionHasNoErrors();
        $this->assertSame([60050, 0, 59950], [$this->book($business, '5950'), $this->book($business, '5950', $duty->vehicle), $this->owes($business, $driver)]);
        $this->assertSame([59950], array_column(Arrears::of((string) $business->id, [(string) $driver->party_id])[(string) $driver->party_id], 'left'));

        // Own lines everywhere, and no deposit.
        $list = ArrearsList::of($business, '2026-12-24');
        $this->assertSame([20000, 60050, 0, 0, 59950], array_map(fn ($k) => $list['rows'][0][$k], ['waived', 'written_off', 'in', 'else', 'next']));
        $this->assertSame(0, DB::table('daily_deposits')->count());
        $this->assertSame([50000, 0], [DriverMoney::ofDay((string) $business->id, self::DAY)['left'], DriverMoney::ofDay((string) $business->id, self::DAY)['in']]);
        $this->get(route('panel.daily_deposits.index', ['day' => self::DAY]))->assertOk()->assertSee('ছাড় ৳২০০.০০')->assertSee('৳৬০০.৫০ আদায়-অযোগ্য লেখা আছে।');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('এই দিনে লেখা ছাড় ও আদায়-অযোগ্য')->assertSee('২৩-১২-২০২৬ তারিখের বাকি থেকে');
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('ছাড় ৳২০০.০০')->assertSee('আদায়-অযোগ্য ৳৬০০.৫০')->assertSee('গাড়ি নষ্ট ছিল')->assertDontSee('অন্য লেনদেন:');
        $this->get(route('panel.vouchers.show', $let->voucher_id))->assertOk()->assertSee('চালকের বাকিতে ছাড়')->assertSee('গাড়ি নষ্ট ছিল');
        $this->assertTrue(AuditLog::query()->where('event', 'transport.collection.daily_waiver.created')->exists());
        $this->assertSame(['form_key'], collect(ExportSets::business($business)['sets'])->firstWhere('key', 'daily_let_offs')['drop']);
    }

    public function test_never_more_than_is_owed_and_always_a_reason(): void
    {
        [, $business, $driver] = $this->ready();
        $this->pay($this->row($business), '300');
        $this->clockAt('2026-12-24 12:00');
        DayBook::run();
        [$first, $today] = [$this->row($business), $this->row($business, '2026-12-24')];
        $try = fn (array $form, string $field) => $this->post(route('panel.daily_deposits.let_offs.store', $driver), $form)->assertRedirect()->assertSessionHasErrors($field);

        $try($this->letForm('waiver', '400.01', ['for' => (string) $first->id]), 'let_amount');
        $try($this->letForm('write_off', '1100.01'), 'let_amount');
        $try($this->letForm('waiver', '0'), 'let_amount');
        $try($this->letForm('waiver', '100', ['why' => ' ']), 'why');
        $try($this->letForm('gift', '100'), 'kind');
        $try($this->letForm('waiver', '100', ['for' => (string) Str::uuid()]), 'for');
        $try($this->letForm('waiver', '100', ['vehicle' => (string) $this->vehicle($business, 'ঢাকা থ ৯৯-৯৯৯৯')->id]), 'vehicle');
        $try($this->letForm('waiver', '100', ['let_day' => '2026-12-25']), 'let_day');
        $try($this->letForm('waiver', '100', ['let_day' => '2026-12-01']), 'let_day');
        // The due of today cannot be let off yesterday, and yesterday no more was owed than 400.
        $try($this->letForm('waiver', '100', ['for' => (string) $today->id, 'let_day' => self::DAY, 'let_late' => 'পরে জানলাম']), 'let_day');
        $try($this->letForm('waiver', '500', ['let_day' => self::DAY, 'let_late' => 'পরে জানলাম']), 'let_amount');
        $this->assertSame(0, DailyLetOff::query()->count());
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '400', ['for' => (string) $first->id]))->assertSessionHasNoErrors();
        $try($this->letForm('waiver', '1', ['for' => (string) $first->id]), 'let_amount');
        // What the box says stays after a refusal.
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '5000', ['why' => 'অনেক বৃষ্টি']));
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('value="অনেক বৃষ্টি"', false)->assertSee('রহিম-এর বাকি ৳৭০০.০০, এর বেশি লেখা যায় না।');
    }

    public function test_the_due_stays_while_part_of_it_is_let_off(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $row = $this->row($business);
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '200', ['for' => (string) $row->id]))->assertSessionHasNoErrors();
        $say = fn (string $do, array $more) => $this->post(route('panel.daily_deposits.'.$do, $row), ['rows' => [(string) $row->id => $more]]);
        $say('stood', ['reason' => 'repair'])->assertSessionHasErrors("rows.{$row->id}.day");
        $say('change', ['due' => '100'])->assertSessionHasErrors("rows.{$row->id}.day");
        $this->post(route('panel.vouchers.reverse', $row->due_voucher_id), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল']);
        // A new target of today, or a job, leaves it alone too.
        $target = Targets::query((string) $business->id)->sole();
        $this->target($business, $duty, 900, self::DAY);
        $this->assertSame([0, 50000, 70000, 1], [DayBook::open($business->fresh(), self::DAY), $this->owes($business, $driver), $this->row($business)->due(), $this->dues($business)]);
        $this->assertNotNull($target);

        // Taken back, then the day changes: the job brings the new target in, and the vehicle can stand.
        $let = DailyLetOff::query()->sole();
        $this->post(route('panel.daily_deposits.let_offs.reverse', $let), ['reason' => 'ভুল লোকের নামে লেখা'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.daily_deposits.let_offs.reverse', $let), ['reason' => 'ভুল লোকের নামে লেখা'])->assertSessionHasErrors('reason');
        $this->openDay($business);
        $this->assertSame([90000, 0], [$this->owes($business, $driver), $this->book($business, '4960')]);
        $say('stood', ['reason' => 'repair'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->owes($business, $driver));
    }

    public function test_money_after_a_write_off_first_takes_that_back(): void
    {
        [, $business, $driver] = $this->ready();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '700'))->assertSessionHasNoErrors();
        $money = fn (string $amount) => ['amount' => $amount, 'account_id' => (string) Deposits::accounts((string) $business->id)->first()->id, 'day' => self::DAY, 'key' => (string) Str::uuid()];
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('আগে আদায়-অযোগ্য ফেরত নিন');
        $this->post(route('panel.daily_deposits.driver.store', $driver), $money('700'))->assertSessionHasErrors('amount');
        $this->post(route('panel.daily_deposits.store'), $this->typed($this->row($business), '700'))->assertSessionHasErrors('rows');
        $this->post(route('panel.daily_deposits.let_offs.reverse', DailyLetOff::query()->sole()), ['reason' => 'চালক টাকা দিয়েছেন'])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.driver.store', $driver), $money('700'))->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 70000], [$this->owes($business, $driver), $this->book($business, '5950'), $this->book($business, '1010')]);

        // Money for a new due is no matter, though something was given up before.
        $this->clockAt('2026-12-24 12:00');
        DayBook::run();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '100'))->assertSessionHasNoErrors();
        $this->pay($this->row($business, '2026-12-24'), '600');
        $this->assertSame(0, $this->owes($business, $driver));
    }

    public function test_rights_and_limits_of_a_member(): void
    {
        [$user, $business, $driver] = $this->ready();
        $this->clockAt('2026-12-29 12:00');
        DayBook::run();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '10'))->assertSessionHasNoErrors();
        $written = DailyLetOff::query()->sole();

        foreach (['data_entry', 'viewer'] as $role) {
            $this->signInStaff($business, $role);
            $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '10'))->assertForbidden();
            $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertDontSee('id="let-off"', false);
        }

        $this->assertNotContains('transport.collection.write_off.create', Permissions::templates()['manager']);
        $this->signInStaff($business, 'manager');
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '10'))->assertForbidden();
        $this->post(route('panel.daily_deposits.let_offs.reverse', $written), ['reason' => 'ভুল লোকের নামে লেখা'])->assertForbidden();
        // Nor on the page of vouchers.
        $this->post(route('panel.vouchers.reverse', $written->voucher_id), ['reason' => 'ভুল লোকের নামে লেখা'])->assertSessionHas('error');
        $this->assertTrue($written->voucher->fresh()->isPosted());
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('value="waiver"', false)->assertDontSee('value="write_off"', false)->assertSee('আপনি একবারে সর্বোচ্চ ৳৭০০.০০, আর এই চালককে ৩০ দিনে মোট ৳২,১০০.০০ ছাড় দিতে পারেন।');
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '700.01'))->assertSessionHasErrors(['let_amount' => 'আপনি একবারে সর্বোচ্চ ৳৭০০.০০ ছাড় দিতে পারেন। এর বেশি হলে মালিককে লিখতে বলুন।']);

        foreach (['700', '700', '600'] as $amount) {
            $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', $amount))->assertSessionHasNoErrors();
        }

        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '100.01'))->assertSessionHasErrors('let_amount');
        $this->rules($business, ['waiver_max' => 0]);
        $this->openBusinessAs(auth()->user(), $business->fresh());
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '1'))->assertSessionHasErrors('let_amount');

        // The owner has no limit.
        $this->asMember($user, $business->fresh());
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '2000'))->assertSessionHasNoErrors();

        // Another business sees and touches none of it.
        $this->owner();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '10'))->assertNotFound();
        $this->post(route('panel.daily_deposits.let_offs.reverse', $written), ['reason' => 'ভুল লোকের নামে লেখা'])->assertNotFound();
    }

    public function test_the_limits_and_the_rest_are_set_on_the_page_of_the_rules(): void
    {
        [, $business] = $this->ready();
        $send = ['back_days' => '৭', 'paper' => 'a5', 'notice' => '1', 'notice_hour' => '২০', 'late_ask' => '1', 'late_until' => '৯', 'waiver_max' => '২৫০.৫০', 'waiver_month_max' => ''];
        $this->put(route('panel.daily_deposits.settings.save'), $send)->assertSessionHasNoErrors();
        $this->assertSame([1, 20, 1, 9, 25050, null], array_values(array_intersect_key($business->fresh()->settings['daily_deposits'], array_flip(['notice', 'notice_hour', 'late_ask', 'late_until', 'waiver_max', 'waiver_month_max']))));
        $this->put(route('panel.daily_deposits.settings.save'), ['notice_hour' => '3', 'late_until' => '15', 'waiver_max' => 'abc'] + $send)->assertSessionHasErrors(['notice_hour', 'late_until', 'waiver_max']);
        unset($send['notice'], $send['late_ask']);
        $this->put(route('panel.daily_deposits.settings.save'), $send)->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$business->fresh()->settings['daily_deposits']['notice'], $business->fresh()->settings['daily_deposits']['late_ask']]);
        $this->get(route('panel.daily_deposits.settings'))->assertOk()->assertSee('value="২৫০.৫০"', false);
    }

    public function test_a_driver_who_left_and_still_owes(): void
    {
        [, $business, $driver] = $this->ready();
        DB::table('drivers')->where('id', $driver->id)->update(['status' => 'left', 'left_on' => self::DAY]);
        $this->get(route('panel.daily_deposits.driver', $driver))->assertOk()->assertSee('এই চালক কাজ ছেড়েছেন, এখনো ৳৭০০.০০ বাকি।')->assertSee('value="write_off" checked', false);
        $this->get(route('panel.daily_arrears.index'))->assertOk()->assertSee('কাজ ছেড়েছেন');
    }

    public function test_profit_of_the_vehicle_and_the_closing_of_the_year_take_both(): void
    {
        $this->clockAt('2026-06-28 09:00');
        [, $business] = $this->owner();
        $driver = $this->driver($business);
        $duty = $this->duty($business, $this->vehicle($business), $driver, ['from_on' => '2026-06-01']);
        $this->target($business, $duty, 1000, '2026-06-28');
        $row = $this->row($business, '2026-06-28');
        $this->pay($row, '500');
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('waiver', '100', ['for' => (string) $row->id]))->assertSessionHasNoErrors();
        $this->post(route('panel.daily_deposits.let_offs.store', $driver), $this->letForm('write_off', '150', ['for' => (string) $row->id]))->assertSessionHasNoErrors();
        $this->target($business, $duty, null, '2026-06-29', ['mode' => 'variable']);

        $id = (string) $business->id;
        $of = ['income' => 90000, 'expense' => 15000, 'profit' => 75000];
        $asset = Asset::query()->withoutGlobalScope('business')->find($duty->asset_id);
        $this->assertSame($of, ProfitService::totals($id, '2026-06-01', '2026-06-30'));
        $this->assertSame($of, ProfitService::totals($id, '2026-06-01', '2026-06-30', ProfitService::assetFilter($asset)));
        $this->assertSame([['key' => (string) $asset->id] + $of], ProfitService::split($id, '2026-06-01', '2026-06-30', 'machine'));
        $sections = ProfitService::sections($id, '2026-06-01', '2026-06-30');
        $this->assertSame([['4950', 100000], ['4960', -10000]], array_map(fn ($l) => [$l['code'], $l['amount']], $sections['income']['lines']));
        $this->assertSame([['5950', 15000]], array_map(fn ($l) => [$l['code'], $l['amount']], $sections['running']['lines']));
        $this->get(route('panel.profit_loss.asset', $asset))->assertOk();

        $this->clockAt('2026-08-10 12:00');
        $this->post(route('panel.year_close.close', '2025-07-01'), ['profit' => '75000', 'sure' => '1', 'seen' => ['cash_count', 'bank', 'stock', 'cheques', 'bills', 'negative']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_closes', ['business_id' => $id, 'state' => 'closed']);
        $balance = fn (string $code) => Account::withoutGlobalScope('business')->where('business_id', $id)->where('code', $code)->sole()->balance('2026-06-30');
        $this->assertSame([0, 0, 0, 25000], [$balance('4950'), $balance('4960'), $balance('5950'), DriverMoney::before($id, [(string) $driver->party_id], '2026-07-01')[(string) $driver->party_id]]);
        $this->assertSame(75000, abs($this->book($business, '3010')));
        // The reports of the closed year say the same.
        $this->assertSame($of, ProfitService::totals($id, '2026-06-01', '2026-06-30'));

        // Taken back after the close: it lands on the first open day, and the books still agree with the days.
        LetOffs::reverse($business->fresh(), DailyLetOff::query()->withoutGlobalScope('business')->where('kind', 'write_off')->sole(), 'চালক টাকা দিতে রাজি', null);
        $party = (string) $driver->party_id;
        $this->assertSame([$this->owes($business, $driver), 25000], [array_sum(array_column(Arrears::of($id, [$party])[$party], 'left')), array_sum(array_column(Arrears::of($id, [$party], '2026-06-30')[$party], 'left'))]);
    }

    public function test_the_books_closed_or_too_old_a_day_refuse(): void
    {
        [, $business, $driver] = $this->ready();
        $this->clockAt('2027-01-05 12:00');
        $this->expectException(DailyException::class);
        LetOffs::give($business->fresh(), $driver->party, ['kind' => 'waiver', 'amount' => 100, 'day' => self::DAY, 'reason' => 'পরীক্ষা', 'late_reason' => 'পরীক্ষা', 'key' => (string) Str::uuid()], null, true);
    }
}
