<?php

namespace App\Modules\StaffMoney\Tests;

use App\Models\AuditLog;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffAdvanceEntry;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M79.06 Advances: giving, instalments for payroll, money back, putting off, cancelling, requests, and always the balance of 1110. Added by hand (batch 19). */
class StaffAdvanceTest extends TestCase
{
    use RefreshDatabase, StaffMoneyTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clockAt('2026-12-22 12:00');
    }

    public function test_an_advance_goes_out_and_comes_back_in_money(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $cash = $this->net($business, '1010');
        $key = (string) Str::uuid7();
        $this->giving($business, $karim, '১০,০০০', ['months' => '৩', 'reason' => 'মায়ের চিকিৎসা', 'key' => $key])->assertSessionHasNoErrors()->assertRedirect();
        $row = StaffAdvance::query()->sole();
        $this->assertSame(['given', 1000000, 333400, 'EA-0001', 'মায়ের চিকিৎসা'], [$row->state, $row->amount_paisa, $row->instalment_paisa, $row->number, $row->reason]);
        $this->assertStringNotContainsString('চিকিৎসা', (string) DB::table('staff_advances')->value('reason_enc'));
        $this->assertSame($cash - 1000000, $this->net($business, '1010'));
        $this->assertBooks($business, $karim, 0, 1000000);

        // The same press again writes nothing.
        $this->giving($business, $karim, '১০,০০০', ['months' => '৩', 'key' => $key])->assertSessionHasNoErrors();
        $this->assertSame(1, StaffAdvance::query()->count());

        $back = fn (string $amount, array $data = []) => $this->from(route('panel.staff_advances.show', $row))->post(route('panel.staff_advances.back', $row), $data + ['back_amount' => $amount, 'account_id' => $this->account($business, '1010'), 'back_day' => '2026-12-22', 'key' => (string) Str::uuid7()]);
        $back('১০০০০.০১')->assertSessionHasErrors('back_amount');
        $back('100', ['back_day' => '2026-12-21'])->assertSessionHasErrors('back_day');
        $back('100', ['back_day' => '2026-12-23'])->assertSessionHasErrors('back_day');
        $back('100', ['account_id' => $this->account($business, '5140')])->assertSessionHasErrors('account_id');
        $key = (string) Str::uuid7();
        $back('২৫০০.৫০', ['key' => $key])->assertSessionHasNoErrors();
        $back('২৫০০.৫০', ['key' => $key])->assertSessionHasNoErrors();
        $this->assertSame(1, StaffAdvanceEntry::query()->count());
        $this->assertBooks($business, $karim, 0, 749950);
        $this->get(route('panel.staff_advances.show', $row))->assertOk()->assertSee('৳৭,৪৯৯.৫০')->assertSee('মায়ের চিকিৎসা');

        // Something came back: it cannot be cancelled until that is undone.
        $this->post(route('panel.staff_advances.cancel', $row), ['reason' => 'ভুল মানুষের নামে লেখা'])->assertSessionHasErrors('money');
        $entry = StaffAdvanceEntry::query()->sole();
        $this->post(route('panel.staff_advances.undo_back', $row), ['entry_id' => $entry->id, 'reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.staff_advances.undo_back', $row), ['entry_id' => $entry->id, 'reason' => 'টাকা আসলে পাওয়া যায়নি'])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_advances.undo_back', $row), ['entry_id' => $entry->id, 'reason' => 'টাকা আসলে পাওয়া যায়নি'])->assertSessionHasErrors('money');
        $this->assertBooks($business, $karim, 0, 1000000);
        $this->post(route('panel.staff_advances.cancel', $row), ['reason' => 'ভুল মানুষের নামে লেখা'])->assertSessionHasNoErrors();
        $this->assertBooks($business, $karim, 0, 0);
        $this->assertSame([$cash, 'cancelled'], [$this->net($business, '1010'), $row->refresh()->state]);
        $this->post(route('panel.staff_advances.cancel', $row), ['reason' => 'ভুল মানুষের নামে লেখা'])->assertSessionHasErrors('money');

        // The cash book and the change log do not say whose it is with an amount, nor why.
        $this->assertStringNotContainsString('করিম', DB::table('ledger_entries')->pluck('description')->join(' '));
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.salary.%')->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('1000000', $log);
        $this->assertStringNotContainsString('চিকিৎসা', $log);
    }

    public function test_payroll_takes_the_instalments_month_by_month(): void
    {
        [$owner, $business] = $this->owner();
        [$karim, $rina] = [$this->employee($business), $this->employee($business, 'রিনা')];
        [$k, $r] = [(string) $karim->id, (string) $rina->id];
        $this->giving($business, $karim, '5000', ['months' => 2])->assertSessionHasNoErrors();
        $this->giving($business, $karim, '700', ['plan_by' => 'amount', 'months' => '', 'instalment' => '300', 'first_month' => '2027-01'])->assertSessionHasNoErrors();
        [$first, $second] = StaffAdvance::query()->orderBy('number')->get()->all();
        $pick = fn (string $month) => array_map(fn ($a) => [$a['label'], $a['amount_paisa'], $a['left_paisa']], Advances::due($business, [$k, $r], $month)[$k]);
        $this->assertSame([], Advances::due($business, [$k, $r], '2026-12')[$r]);
        $this->assertSame([], $pick('2026-11'));
        $this->assertSame([['অগ্রিম EA-০০০১', 250000, 500000]], $pick('2026-12'));

        // December's sheet, with the credit on 1110 that payroll posts.
        $run = $this->salary($business, '2026-12', [[$karim, 2000000]]);
        $post = fn ($run, int $paisa, string $event) => Posting::post($business, '2026-12-22', [['account' => '5140', 'debit' => $paisa, 'party_id' => (string) $karim->party_id], ['account' => '1110', 'credit' => $paisa, 'party_id' => (string) $karim->party_id]], $run, event: $event, rule: 'payroll.v1');
        $entry = $post($run, 250000, 'cut');
        Advances::recovered($business, (string) $run->id, '2026-12', [$k => [['advance_id' => (string) $first->id, 'amount_paisa' => 250000]]]);
        $this->assertBooks($business, $karim, 2000000, 320000);
        $this->assertSame([], $pick('2026-12'));
        $this->assertSame([[ 'অগ্রিম EA-০০০১', 250000, 250000], ['অগ্রিম EA-০০০২', 30000, 70000]], $pick('2027-01'));
        $this->post(route('panel.staff_advances.put_off', $first), ['month' => '2026-12', 'reason' => 'টানাটানি'])->assertSessionHasErrors('month');

        // Put off, and another instalment.
        $this->post(route('panel.staff_advances.put_off', $first), ['month' => '২০২৭-০১', 'reason' => 'বাচ্চার ভর্তি'])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_advances.put_off', $first), ['month' => '2027-01', 'reason' => 'বাচ্চার ভর্তি'])->assertSessionHasErrors('month');
        $this->post(route('panel.staff_advances.replan', $second), ['new_instalment' => '৫০০', 'reason' => 'তাড়াতাড়ি শোধ'])->assertSessionHasNoErrors();
        $this->assertSame([['অগ্রিম EA-০০০২', 50000, 70000]], $pick('2027-01'));
        $this->get(route('panel.staff_advances.show', $first))->assertOk()->assertSee('০১-২০২৭ মাস পেছানো')->assertSee('০২-২০২৭');

        // A sheet worked out before the month was put off is not taken.
        $refused = function (array $taken, string $reason, string $month = '2027-01') use ($business) {
            try {
                Advances::recovered($business, (string) Str::uuid7(), $month, $taken);
                $this->fail('taken');
            } catch (StaffMoneyException $e) {
                $this->assertSame($reason, $e->reason);
            }
        };
        $refused([$k => [['advance_id' => (string) $first->id, 'amount_paisa' => 250000]]], 'put_off_since');
        $refused([$k => [['advance_id' => (string) $first->id, 'amount_paisa' => 250001]]], 'more_than_left', '2027-02');
        $refused([$r => [['advance_id' => (string) $first->id, 'amount_paisa' => 100]]], 'advance_gone', '2027-02');
        $this->assertSame(1, StaffAdvanceEntry::query()->count());

        // The sheet is undone: the instalment is open again.
        Advances::unrecovered($business, (string) $run->id);
        Posting::reverse($entry, 'হিসাব ভুল ছিল তাই', userId: (string) $owner->id);
        $this->assertBooks($business, $karim, 2000000, 570000);
        $this->assertSame([['অগ্রিম EA-০০০১', 250000, 500000]], $pick('2026-12'));
    }

    public function test_instalments_come_out_even(): void
    {
        foreach ([[1000000, 3, 333400], [1000000, 1, 1000000], [100, 5, 100], [12345, 2, 6200], [120000, 12, 10000]] as [$amount, $months, $each]) {
            $this->assertSame($each, Advances::instalment($amount, $months));
            $this->assertGreaterThanOrEqual($amount, $each * $months);
        }
    }

    public function test_an_employee_asks_where_that_is_on(): void
    {
        [$owner, $business] = $this->owner();
        [$salma, $login] = $this->employeeWithLogin($business);
        $ask = fn (string $amount) => $this->from(route('panel.my_salary.index'))->post(route('panel.my_salary.ask'), ['amount' => $amount, 'months' => '২', 'first_month' => '2027-01', 'reason' => 'ঘর মেরামত']);
        $this->get(route('panel.my_salary.index'))->assertOk()->assertDontSee('অগ্রিম চাই');
        $ask('3000')->assertSessionHasErrors('money');
        StaffMoneySettings::save($business, ['self_ask' => 1, 'limit_percent' => 50]);
        $this->get(route('panel.my_salary.index'))->assertOk()->assertSee('অগ্রিম চাই');
        $ask('৩০০০')->assertSessionHasNoErrors();
        $row = StaffAdvance::query()->withoutGlobalScope('business')->sole();
        $this->assertSame(['asked', 300000, 150000, true], [$row->state, $row->amount_paisa, $row->instalment_paisa, $row->by_self]);
        $this->assertBooks($business, $salma, 0, 0);
        $this->assertSame(1, Notification::query()->where('user_id', $owner->id)->where('type', 'staff_money.for_office')->where('channel', Notification::IN_APP)->count());
        $this->post(route('panel.staff_advances.approve', $row))->assertForbidden();

        // Another amount, by the owner; the pay is known now, and she hears of it without the amount.
        Structures::add($salma, '2026-12-01', ['kind' => 'monthly', 'basic_paisa' => 800000], null, (string) $owner->id);
        $this->asMember($owner, $business);
        $this->get(route('panel.staff_advances.index', ['tab' => 'asked']))->assertOk()->assertSee('সালমা খাতুন');
        $this->get(route('panel.staff_advances.show', $row))->assertOk()->assertSee('৳৪,০০০.০০ পর্যন্ত দেওয়া যায়');
        $this->post(route('panel.staff_advances.approve', $row), ['amount' => '2500', 'plan_by' => 'amount', 'instalment' => '1000', 'first_month' => '2027-01', 'day' => '2026-12-22', 'account_id' => $this->account($business, '1010')])->assertSessionHasNoErrors();
        $this->assertBooks($business, $salma, 0, 250000);
        $told = Notification::query()->where('user_id', $login->id)->where('type', 'staff_money.for_employee')->get();
        $this->assertGreaterThan(0, $told->count());
        $this->assertStringNotContainsString('২,৫০০', $told->toJson(JSON_UNESCAPED_UNICODE));
        $this->post(route('panel.staff_advances.approve', $row), ['amount' => '2500', 'months' => 1, 'first_month' => '2027-01', 'day' => '2026-12-22', 'account_id' => $this->account($business, '1010')])->assertSessionHasErrors('money');

        // Over the limit: only said at first, then refused.
        $this->giving($business, $salma, '1501')->assertSessionHasNoErrors();
        $this->post(route('panel.staff_advances.cancel', StaffAdvance::query()->orderByDesc('number')->first()), ['reason' => 'সীমার বেশি হয়ে গেছে'])->assertSessionHasNoErrors();
        $this->put(route('panel.staff_advances.settings.save'), ['self_ask' => '1', 'limit_percent' => '৫০', 'over' => 'refuse'])->assertSessionHasNoErrors();
        $this->giving($business->refresh(), $salma, '1501')->assertSessionHasErrors('amount');
        $this->giving($business, $salma, '1500')->assertSessionHasNoErrors();
        $this->assertBooks($business, $salma, 0, 400000);

        // Refused with a word, withdrawn by herself.
        $this->put(route('panel.staff_advances.settings.save'), ['self_ask' => '1', 'limit_percent' => '0', 'over' => 'warn'])->assertSessionHasNoErrors();
        $this->asMember($login, $business);
        $ask('100')->assertSessionHasNoErrors();
        $ask('200')->assertSessionHasNoErrors();
        $ask('300')->assertSessionHasErrors('money');
        [$one, $two] = StaffAdvance::query()->withoutGlobalScope('business')->where('state', 'asked')->orderBy('number')->get()->all();
        $this->post(route('panel.my_salary.withdraw', $one))->assertSessionHasNoErrors();
        $this->asMember($owner, $business);
        $this->post(route('panel.staff_advances.refuse', $two), ['reason' => 'এখন ক্যাশ নেই'])->assertSessionHasNoErrors();
        $this->asMember($login, $business);
        $this->get(route('panel.my_salary.index'))->assertOk()->assertSee('এখন ক্যাশ নেই')->assertSee('৳৪,০০০.০০');
    }

    public function test_what_stood_on_the_books_before_gets_a_plan_and_is_not_counted_twice(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        Posting::post($business, '2026-12-01', [['account' => '1110', 'debit' => 600000, 'party_id' => (string) $karim->party_id], ['account' => '1010', 'credit' => 600000]], ['type' => 'opening', 'id' => (string) Str::uuid7()], memo: 'আগের হিসাব');
        $this->assertSame(600000, Advances::loose($karim));
        $this->get(route('panel.staff_book.show', $karim))->assertOk()->assertSee('আরও ৳৬,০০০.০০ অগ্রিম আছে');
        $this->get(route('panel.staff_advances.create', ['employee' => $karim->id]))->assertOk()->assertSee('আগের অগ্রিমের কিস্তি ঠিক করুন');
        $adopt = fn (string $amount) => $this->from(route('panel.staff_advances.create'))->post(route('panel.staff_advances.adopt'), ['employee_id' => $karim->id, 'amount' => $amount, 'months' => 6, 'first_month' => '2026-12']);
        $adopt('6000.01')->assertSessionHasErrors('amount');
        $adopt('6000')->assertSessionHasNoErrors();
        $this->assertBooks($business, $karim, 0, 600000);
        $adopt('1')->assertSessionHasErrors('amount');
        $this->assertSame(100000, Advances::due($business, [(string) $karim->id], '2026-12')[(string) $karim->id][0]['amount_paisa']);

        // Cancelled, it stands on the books as before.
        $this->post(route('panel.staff_advances.cancel', StaffAdvance::query()->sole()), ['reason' => 'কিস্তি অন্যভাবে হবে'])->assertSessionHasNoErrors();
        $this->assertSame([600000, 600000], [$this->net($business, '1110', $karim), Advances::loose($karim)]);
    }

    public function test_nobody_gives_himself_an_advance(): void
    {
        [$owner, $business] = $this->owner();
        $clerk = $this->signInStaff($business, 'manager');
        $membership = \App\Models\Membership::query()->withoutGlobalScope('business')->where('user_id', $clerk->id)->with('role')->sole();
        $rina = $this->employee($business, 'রিনা', ['membership_id' => $membership->id]);
        // A manager sees no salaries until the owner gives him that.
        $this->get(route('panel.staff_advances.index'))->assertForbidden();
        $membership->role->syncPermissions([...$membership->role->permissionKeys(), 'hr.salary.view', 'hr.salary.pay']);
        $this->asMember($clerk, $business);
        $this->get(route('panel.staff_advances.index'))->assertOk();
        $this->giving($business, $rina, '500')->assertSessionHasErrors('money');
        $this->giving($business, $this->employee($business), '500')->assertSessionHasNoErrors();
        $this->asMember($owner, $business);
        $this->giving($business, $rina, '500')->assertSessionHasNoErrors();
        $this->assertBooks($business, $rina, 0, 50000);
    }
}
