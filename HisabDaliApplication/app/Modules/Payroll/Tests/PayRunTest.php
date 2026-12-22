<?php

namespace App\Modules\Payroll\Tests;

use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Hr\Models\HrMonth;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Items\Models\Item;
use App\Modules\Labour\Models\Attendance as LabourRow;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\Payroll\Support\PayWork;
use App\Modules\Payroll\Support\Structures;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M79.05 The salary of a month from draft to the books and back. Added by hand (batch 19). */
class PayRunTest extends TestCase
{
    use PayrollTestSetup, RefreshDatabase;

    public function test_from_a_closed_month_to_the_books(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $salma = $this->employee($business, 'সালমা খাতুন', ['joined_on' => '2026-11-16']);
        $this->pay($karim, ['allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000]]]);
        $this->pay($salma, ['basic_paisa' => 1000000]);
        $this->november($karim, [2 => 'absent', 3 => 'absent']);
        $this->november($salma);

        // Not while the month is open.
        $this->get(route('panel.payroll.index'))->assertOk()->assertSee('আগে মাসটা বন্ধ করুন');
        $this->post(route('panel.payroll.store'), ['month' => '২০২৬-১১'])->assertSessionHasErrors('month');
        $this->closeNovember($business);
        $this->post(route('panel.payroll.store'), ['month' => '২০২৬-১১'])->assertSessionHasNoErrors();
        $run = PayRun::query()->sole();
        $this->post(route('panel.payroll.store'), ['month' => '2026-11'])->assertSessionHasErrors('month');
        $this->assertSame(1, PayRun::query()->count());

        // 22,500 less two days of thirty; half a month of 10,000.
        $this->assertSame([2, 2250000 + 500000, 150000, 0, 2600000], [$run->people, $run->gross_paisa, $run->cut_paisa, $run->advance_paisa, $run->net_paisa]);
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('১১-২০২৬ মাসের বেতন')->assertSee('৳২১,০০০.০০')->assertSee('৳৫,০০০.০০');
        $this->assertSame(0, JournalEntry::withoutGlobalScope('business')->count());

        // Approving needs somebody to have looked through it, at these figures.
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $this->post(route('panel.payroll.check', $run), ['version' => $run->version + 1])->assertSessionHasErrors('run');
        $this->post(route('panel.payroll.check', $run), ['version' => $run->version])->assertSessionHasNoErrors();
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('অনুমোদন করুন');
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['approved', '2026-11-30', 1], [$run->state, $run->entry_date->toDateString(), $run->entries]);

        // Dr 5140 for each what it costs, Cr 2020 for each what is owed.
        $this->assertSame([2100000, 500000, 2600000], [$this->book($business, '5140', $karim), $this->book($business, '5140', $salma), $this->book($business, '5140')]);
        $this->assertSame([-2100000, -500000], [$this->book($business, '2020', $karim), $this->book($business, '2020', $salma)]);
        $entry = JournalEntry::withoutGlobalScope('business')->sole();
        $this->assertSame(['2026-11-30', 'payroll.v1', 'approved_1'], [$entry->entry_date->toDateString(), $entry->posting_rule, $entry->event_key]);
        $this->assertStringNotContainsString('করিম', (string) $entry->description);

        // A second press changes nothing, and nothing in it can be changed any more.
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $line = $run->lines()->where('employee_id', $karim->id)->sole();
        $this->post(route('panel.payroll.change', [$run, $line]), ['kind' => 'plus', 'amount' => '100', 'reason' => 'দেরিতে'])->assertSessionHasErrors('run');
        $this->post(route('panel.payroll.work', $run))->assertSessionHasErrors('run');
        $this->delete(route('panel.payroll.drop', $run))->assertSessionHasErrors('run');
        $this->assertSame([1, 2100000], [JournalEntry::withoutGlobalScope('business')->count(), $line->fresh()->net_paisa]);
        $this->get(route('panel.payroll.line', [$run, $line]))->assertOk()->assertSee('অনুপস্থিত')->assertDontSee('হাতে যোগ বা কাটা');

        // What the money side asks.
        $this->assertSame([(string) $karim->id => 2100000, (string) $salma->id => 500000], collect(PayRuns::payable($business, (string) $run->id))->sortDesc()->all());
        $this->assertSame(['2026-11', 'salary', 2100000, 'approved'], array_values(array_intersect_key(PayRuns::lines($business, (string) $karim->id)[0], ['month' => 1, 'kind' => 1, 'net_paisa' => 1, 'state' => 1])));

        // The log has no amounts.
        foreach (AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.payroll.%')->get() as $log) {
            $this->assertDoesNotMatchRegularExpression('/2100000|2600000|21,000|২১,০০০/', json_encode([$log->summary, $log->changes, $log->meta], JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_the_month_stays_closed_while_its_salary_stands(): void
    {
        [, $business] = $this->ready();
        $run = $this->approved($business);
        $this->post(route('panel.hr_attendance.reopen'), ['month' => self::MONTH, 'reason' => 'ভুল আছে'])->assertSessionHasErrors('month');
        $this->assertTrue(AttendanceBook::isClosed($business, self::MONTH));

        // Taken back: the books are as before, the month opens, and a new sheet can be made.
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'হাজিরা ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['reversed', 0, 0, 2], [$run->fresh()->state, $this->book($business, '5140'), $this->book($business, '2020'), JournalEntry::withoutGlobalScope('business')->count()]);
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'হাজিরা ভুল লেখা হয়েছিল'])->assertSessionHasErrors('run');
        $this->assertSame([], PayRuns::payable($business, (string) $run->id));
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('হাজিরা ভুল লেখা হয়েছিল');
        $this->post(route('panel.hr_attendance.reopen'), ['month' => self::MONTH, 'reason' => 'ভুল আছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.payroll.store'), ['month' => self::MONTH])->assertSessionHasErrors('month');
        $this->closeNovember($business);
        $again = $this->approved($business);
        $this->assertFalse($again->is($run));
        $this->assertSame(1500000, $this->book($business, '5140'));
    }

    public function test_changes_by_hand_need_a_reason_and_make_it_a_draft_again(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        PayRuns::check($run, $run->version, (string) $owner->id);
        $line = $run->lines()->sole();
        $this->get(route('panel.payroll.line', [$run, $line]))->assertOk()->assertSee('হাতে যোগ বা কাটা');
        $url = route('panel.payroll.change', [$run, $line]);
        $this->post($url, ['kind' => 'plus', 'amount' => '৫০০'])->assertSessionHasErrors('reason');
        $this->post($url, ['kind' => 'plus', 'amount' => '-5', 'reason' => 'যাতায়াত'])->assertSessionHasErrors('amount');
        $this->post($url, ['kind' => 'plus', 'amount' => '৫০০.২৫', 'reason' => 'যাতায়াত'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 1550025], [$run->fresh()->state, $line->fresh()->net_paisa]);

        // A fine is at most a tenth, together with the others of the month.
        $this->post($url, ['kind' => 'fine', 'amount' => '1551', 'reason' => 'গ্লাস ভাঙা'])->assertSessionHasErrors('amount');
        $this->post($url, ['kind' => 'fine', 'amount' => '1000', 'reason' => 'গ্লাস ভাঙা'])->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'fine', 'amount' => '600', 'reason' => 'গ্লাস ভাঙা'])->assertSessionHasErrors('amount');
        $this->post($url, ['kind' => 'minus', 'amount' => '14501', 'reason' => 'আগের হিসাব'])->assertSessionHasErrors('amount');
        $this->assertSame([1450025, 100000], [$line->fresh()->net_paisa, $line->fresh()->cut_paisa]);

        // Taken away it stays as history.
        $fine = $run->handChanges()->where('kind', 'fine')->sole();
        $this->delete(route('panel.payroll.unchange', [$run, $line, $fine]))->assertSessionHasNoErrors();
        $this->assertSame([1550025, 2], [$line->fresh()->net_paisa, $run->handChanges()->count()]);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.payroll.change_removed')->count());

        // The fine makes the cost smaller, and what was typed survives working it out again.
        $this->post($url, ['kind' => 'fine', 'amount' => '100', 'reason' => 'গ্লাস ভাঙা'])->assertSessionHasNoErrors();
        $this->post(route('panel.payroll.work', $run))->assertSessionHasNoErrors();
        $this->approved($business, $run->fresh());
        $this->assertSame([1540025, -1540025], [$this->book($business, '5140', $karim), $this->book($business, '2020', $karim)]);

        // After taking it back the next draft starts with them.
        PayRuns::reverse($run->fresh(), 'হাজিরা ভুল লেখা হয়েছিল', (string) $owner->id);
        $this->assertSame(1540025, PayRuns::draft($business, self::MONTH, (string) $owner->id)->net_paisa);
    }

    public function test_nothing_is_approved_that_has_moved_since(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $by = (string) $owner->id;
        $run = PayRuns::draft($business, self::MONTH, $by);
        PayRuns::check($run, $run->version, $by);
        Structures::add($karim->load('business'), '2026-11-16', ['basic_paisa' => 1800000] + array_diff_key(Structures::on($karim, '2026-11-01')->terms(), ['id' => 1]), null, $by);
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $run->refresh();
        // Worked out again by itself: 15 days of each pay.
        $this->assertSame(['draft', 750000 + 900000, 0], [$run->state, $run->net_paisa, JournalEntry::withoutGlobalScope('business')->count()]);
        $this->get(route('panel.payroll.line', [$run, $run->lines()->sole()]))->assertOk()->assertSee('এই মাসে বেতন বদলেছে');
        $this->approved($business, $run);
        $this->assertSame(1650000, $this->book($business, '5140'));

        // From now on no pay can begin inside that month.
        $this->expectException(PayrollException::class);
        Structures::add($karim, '2026-11-20', array_diff_key(Structures::on($karim, '2026-11-01')->terms(), ['id' => 1]), null, $by);
    }

    public function test_two_people_when_there_are_two(): void
    {
        [$owner, $business] = $this->ready();
        $clerk = $this->helperWith($business, ['hr.salary.view', 'hr.salary.manage', 'hr.salary.approve']);
        $this->post(route('panel.payroll.store'), ['month' => self::MONTH])->assertSessionHasNoErrors();
        $run = PayRun::query()->sole();
        $this->post(route('panel.payroll.check', $run), ['version' => $run->version]);
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('এই হিসাব আপনি নিজে মিলিয়ে দেখেছেন');
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $this->assertSame('checked', $run->fresh()->state);
        $this->asMember($owner, $business);
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasNoErrors();
        $this->assertSame([(string) $clerk->id, (string) $owner->id], [(string) $run->fresh()->checked_by, (string) $run->fresh()->approved_by]);
    }

    public function test_rights_of_each_step(): void
    {
        [$owner, $business] = $this->ready();
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $line = $run->lines()->sole();
        $this->helperWith($business, ['hr.salary.view']);
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertDontSee('আবার হিসাব করুন');
        $this->post(route('panel.payroll.work', $run))->assertForbidden();
        $this->post(route('panel.payroll.change', [$run, $line]), ['kind' => 'plus', 'amount' => '5', 'reason' => 'কিছু'])->assertForbidden();
        $this->helperWith($business, ['hr.salary.view', 'hr.salary.manage']);
        $this->post(route('panel.payroll.check', $run), ['version' => $run->version])->assertSessionHasNoErrors();
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertForbidden();
        $this->get(route('panel.payroll.sms', $run))->assertForbidden();
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.payroll.show', $run))->assertForbidden();
        $this->get(route('panel.payroll.csv', $run))->assertForbidden();
        $this->owner();
        $this->get(route('panel.payroll.show', $run))->assertNotFound();
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertNotFound();
        $this->assertSame('checked', PayRun::withoutGlobalScope('business')->find($run->id)->state);
    }

    public function test_warnings_have_to_be_seen(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $karim = $this->employee($business);
        $this->employee($business, 'বেতন ছাড়া');
        $this->pay($karim);
        $this->november($karim, [2 => null]);
        $this->closeNovember($business);
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('বেতন ঠিক করা নেই')->assertSee('১ দিনের হাজিরা লেখা হয়নি');
        PayRuns::check($run, $run->version, (string) $owner->id);
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('looked');
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version, 'looked' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1500000, $this->book($business, '2020') * -1);
    }

    public function test_piece_counts_and_commission_are_typed(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $shirt = PayItem::create(['kind' => 'piece', 'name' => 'শার্ট সেলাই', 'unit' => 'টি', 'active' => true]);
        $karim = $this->employee($business);
        $rahim = $this->employee($business, 'রহিম');
        $this->pay($karim, ['kind' => 'piece', 'basic_paisa' => 0, 'pieces' => [['id' => (string) $shirt->id, 'name' => 'শার্ট সেলাই', 'unit' => 'টি', 'rate_paisa' => 4550]]]);
        $this->pay($rahim, ['kind' => 'commission', 'basic_paisa' => 500000]);
        $this->november($karim);
        $this->november($rahim);
        $this->closeNovember($business);
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $k = $run->lines()->where('employee_id', $karim->id)->sole();
        $r = $run->lines()->where('employee_id', $rahim->id)->sole();
        $this->get(route('panel.payroll.line', [$run, $k]))->assertOk()->assertSee('শার্ট সেলাই (টি)');
        $this->put(route('panel.payroll.typed', [$run, $k]), ['pieces' => [(string) $shirt->id => '১০০.৫']])->assertSessionHasNoErrors();
        $this->put(route('panel.payroll.typed', [$run, $r]), ['commission' => '৭৫০'])->assertSessionHasNoErrors();
        $this->assertSame([457275, 575000], [$k->fresh()->net_paisa, $r->fresh()->net_paisa]);
        // Changing it needs a word.
        $this->put(route('panel.payroll.typed', [$run, $k]), ['pieces' => [(string) $shirt->id => '90']])->assertSessionHasErrors('reason');
        $this->put(route('panel.payroll.typed', [$run, $k]), ['pieces' => [(string) $shirt->id => '90'], 'reason' => 'গুনতে ভুল'])->assertSessionHasNoErrors();
        $this->assertSame([409500, 409500 + 575000], [$k->fresh()->net_paisa, $run->fresh()->net_paisa]);
        // A line of another run is not found.
        $this->put(route('panel.payroll.typed', [PayRuns::drop($run), $k]), ['commission' => '1'])->assertNotFound();
    }

    public function test_commission_of_the_sales_written_with_their_own_login(): void
    {
        $this->clockAt('2026-11-10 10:00');
        [$owner, $business] = $this->owner();
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        [$salma, $login] = $this->employeeWithLogin($business);
        $this->asMember($owner, $business);
        $this->pay($salma, ['kind' => 'commission', 'basic_paisa' => 0, 'commission_from' => 'sales', 'commission_bp' => 500]);
        $item = new Item;
        $item->forceFill(['business_id' => $business->id, 'item_type' => 'service', 'name' => 'সেলাই', 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => Unit::query()->where('key', 'pcs')->value('id') ?? Unit::query()->value('id'), 'sell_price' => 100, 'track_stock' => false, 'status' => Item::ACTIVE])->save();
        $sell = fn (string $day, string $rate, string $userId, array $meta = []) => SalesService::createSale($business, ['voucher_date' => $day, 'party_id' => null, 'items' => [['item_id' => $item->id, 'qty' => '1', 'unit_id' => $item->base_unit_id, 'rate' => $rate]], 'payments' => [['account_id' => (string) SalesBook::cashAccountId($business), 'amount' => $rate]], 'extra_meta' => $meta], $userId)[0];
        $sell('2026-11-05', '1000', (string) $login->id);
        $back = $sell('2026-11-06', '400', (string) $login->id);
        $sell('2026-10-31', '5000', (string) $login->id);
        $sell('2026-11-07', '7000', (string) $owner->id);
        $sell('2026-11-08', '9000', (string) $login->id, ['seller_order' => ['id' => 'x', 'number' => 'OR-1']]);
        $this->assertSame(140000, PayWork::ownSales($business, (string) $login->id, '2026-11-01', '2026-11-30'));
        SalesService::reverseSale($back, 'ভুল বিক্রি লেখা হয়েছিল', (string) $owner->id);
        $this->assertSame(100000, PayWork::ownSales($business, (string) $login->id, '2026-11-01', '2026-11-30'));

        $this->clockAt('2026-12-05 10:00');
        $this->november($salma);
        $this->closeNovember($business);
        $line = PayRuns::draft($business, self::MONTH, (string) $owner->id)->lines()->sole();
        $this->assertSame([5000, []], [$line->net_paisa, $line->warnings]);
    }

    public function test_farm_wages_are_not_paid_twice(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner('farm');
        $karim = $this->employee($business);
        $this->pay($karim);

        foreach (['2026-11-02', '2026-11-03'] as $day) {
            (new LabourRow)->forceFill(['business_id' => $business->id, 'party_id' => $karim->party_id, 'worked_on' => $day, 'work' => 'ধান কাটা', 'pay_basis' => 'day', 'headcount' => 1, 'qty' => 1, 'rate_paisa' => 60000, 'amount_paisa' => 60000, 'status' => LabourRow::DONE, 'revision' => 1])->save();
        }

        $this->november($karim, [2 => null, 3 => null]);
        $this->closeNovember($business);
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $line = $run->lines()->sole();
        $this->assertSame([100000, 1400000], [$line->cut_paisa, $line->net_paisa]);
        $this->assertSame('labour', $line->side('cut')[0]['key']);
    }

    public function test_many_people_take_more_than_one_entry(): void
    {
        config(['hisabdali.payroll.entry_people' => 2]);
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();

        foreach (['ক', 'খ', 'গ', 'ঘ', 'ঙ'] as $i => $name) {
            $e = $this->employee($business, 'কর্মী '.$name);
            $this->pay($e, ['basic_paisa' => 1000001 + $i]);
            $this->november($e);
        }

        $this->closeNovember($business);
        $run = $this->approved($business);
        $this->assertSame([3, 3], [$run->entries, JournalEntry::withoutGlobalScope('business')->count()]);
        $this->assertSame([5000015, -5000015], [$this->book($business, '5140'), $this->book($business, '2020')]);
        PayRuns::reverse($run, 'হাজিরা ভুল লেখা হয়েছিল', (string) $owner->id);
        $this->assertSame([6, 0], [JournalEntry::withoutGlobalScope('business')->count(), $this->book($business, '2020')]);
    }

    public function test_a_locked_period_leaves_everything_as_it_was(): void
    {
        [$owner, $business] = $this->ready();
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        PayRuns::check($run, $run->version, (string) $owner->id);
        DB::table('businesses')->where('id', $business->id)->update(['lock_date' => '2026-11-30']);
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $this->assertSame(['checked', 0], [$run->fresh()->state, JournalEntry::withoutGlobalScope('business')->count()]);
    }

    public function test_every_page_in_english_and_on_paper(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $line = $run->lines()->sole();
        $row = Structures::on($karim, '2026-11-01');
        $en = fn (string $url) => $this->withSession(['locale' => 'en'])->get($url)->assertOk();
        $urls = [route('panel.salaries.index'), route('panel.salaries.show', $karim), route('panel.salaries.create', $karim), route('panel.salaries.copy', $row), route('panel.payroll.index'), route('panel.payroll.show', $run), route('panel.payroll.line', [$run, $line]), route('panel.payroll_settings.edit'), route('panel.pay_items.index'), route('panel.pay_items.create'), route('panel.pay_bonuses.index'), route('panel.pay_bonuses.create'), route('panel.payroll.show', [$run, 'print' => 1])];

        foreach ($urls as $url) {
            $this->noRawWords($en($url)->getContent());
        }

        $this->approved($business, $run);

        foreach ([route('panel.payroll.show', $run), route('panel.payroll.line', [$run, $line]), route('panel.payroll.slips', $run), route('panel.payroll.sms', $run), route('panel.payroll.show', [$run, 'print' => 1]), route('panel.salaries.show', $karim), route('panel.employees.show', $karim)] as $url) {
            $this->noRawWords($en($url)->getContent());
        }

        $csv = $this->get(route('panel.payroll.csv', $run))->assertOk()->streamedContent();
        $this->assertStringContainsString('15000.00', $csv);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.payroll.exported')->count());
        $this->assertNotNull(HrMonth::query()->where('month', self::MONTH)->sole()->closed_at);
        $this->assertSame(1, PayLine::query()->count());
    }
}
