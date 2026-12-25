<?php

namespace App\Modules\RentMoney\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Home\Tests\Ids;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55 Every entry with a tenant and what the books say after it. The advance is a debt, never income. Added by hand (batch 34). */
class RentEntriesTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    private function cash(): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->rent->getKey())->where('code', '1010')->value('id');
    }

    /** Credit less debit of an account (codes) in the ledger, in paisa. */
    private function credit(string ...$codes): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->rent->getKey())->whereIn('a.code', $codes)->selectRaw('COALESCE(SUM(l.credit - l.debit), 0) as s')->value('s');
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (RentException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('rent_money.', $e->userMessage());
        }
    }

    /** M55.03 (part B): a bill made again takes the place of the old one on its own day. */
    public function test_a_bill_is_made_again_in_one_step(): void
    {
        $old = RentEntries::bill($this->tenancy, [['kind' => 'rent', 'paisa' => 15000_00]], ['day' => '2026-12-05'], $this->rentUserId);
        $new = RentEntries::rebill($old, $this->tenancy, [['kind' => 'rent', 'paisa' => 14000_00], ['kind' => 'gas', 'paisa' => 500_00]], ['day' => '2026-12-05', 'meta' => ['month' => '2026-12']], 'ভুল হয়েছে', $this->rentUserId);
        $this->assertSame([14500_00, 14000_00, 500_00], [RentBooks::due($this->tenancy), $this->credit('4050'), $this->credit('4992')]);
        $this->assertSame([false, '2026-12-05', '2026-12'], [$old->fresh()->isPosted(), $new->voucher_date->toDateString(), $new->meta['month']]);
        $this->refused('nothing', fn () => RentEntries::rebill($new, $this->tenancy, [['kind' => 'rent', 'paisa' => 0]], [], 'ভুল হয়েছে', $this->rentUserId));
        $take = RentEntries::take($this->tenancy, 100_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->refused('not_ours', fn () => RentEntries::rebill($take, $this->tenancy, [['kind' => 'rent', 'paisa' => 1_00]], [], 'ভুল হয়েছে', $this->rentUserId));
    }

    public function test_a_bill_a_payment_and_the_advance_stand_where_they_belong(): void
    {
        $t = $this->tenancy;
        RentEntries::advance($t, 30000_00, ['day' => '2026-12-01', 'account_id' => $this->cash(), 'words' => 'গোপন কথা'], $this->rentUserId);
        $this->assertSame(30000_00, RentBooks::advance($t));
        $this->assertSame(30000_00, $this->credit('2140'));
        // Not a paisa of income.
        $this->assertSame(0, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->rent->getKey())->where('a.account_type', 'income')->count());

        RentEntries::bill($t, [['kind' => 'rent', 'paisa' => 15000_00], ['kind' => 'power', 'paisa' => 1234_50, 'words' => 'বিদ্যুৎ'], ['kind' => 'gas', 'paisa' => 0]], ['day' => '2026-12-05'], $this->rentUserId);
        $this->assertSame(16234_50, RentBooks::due($t));
        $this->assertSame([15000_00, 1234_50], [$this->credit('4050'), $this->credit('4992')]);

        RentEntries::take($t, 20000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame(-3765_50, RentBooks::due($t));
        $this->assertSame(['advance', 'bill', 'take'], array_map(fn ($m) => substr($m['type'], 5), RentBooks::moves($t)));
        $this->assertSame([RentBooks::key($t) => -3765_50], RentBooks::dues($this->rent));
        $this->assertSame([RentBooks::key($t) => 30000_00], RentBooks::advances($this->rent));
        $this->assertSame(30000_00, RentBooks::advance($t, '2026-12-01'));
        $this->assertSame(0, RentBooks::due($t, '2026-12-01'));

        // Words are hidden, and the log names no sum.
        $this->assertStringNotContainsString('গোপন', (string) DB::table('vouchers')->pluck('notes')->implode('|').DB::table('ledger_entries')->pluck('description')->implode('|'));
        $this->assertStringNotContainsString('30000', Ids::without(DB::table('audit_logs')->where('event', 'like', 'home.rent.%')->get()->toJson()));
        // Both sides of the books agree.
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->rent->getKey())->selectRaw('SUM(debit - credit) as s')->value('s'));
    }

    public function test_no_more_is_given_back_used_or_let_off_than_there_is(): void
    {
        $t = $this->tenancy;
        RentEntries::advance($t, 10000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->refused('more_than_held', fn () => RentEntries::advanceBack($t, 10000_01, ['account_id' => $this->cash()], $this->rentUserId));
        $this->refused('more_than_owed', fn () => RentEntries::setOff($t, 1_00, [], $this->rentUserId));
        $this->refused('more_than_owed', fn () => RentEntries::letOff($t, 1_00, [], $this->rentUserId));
        $this->refused('sum', fn () => RentEntries::take($t, 0, ['account_id' => $this->cash()], $this->rentUserId));
        $this->refused('day_later', fn () => RentEntries::take($t, 5_00, ['account_id' => $this->cash(), 'day' => '2026-12-26'], $this->rentUserId));
        $this->refused('nothing', fn () => RentEntries::bill($t, [['kind' => 'rent', 'paisa' => 0]], [], $this->rentUserId));

        RentEntries::bill($t, [['kind' => 'rent', 'paisa' => 7000_00]], [], $this->rentUserId);
        RentEntries::setOff($t, 6000_00, [], $this->rentUserId);
        RentEntries::letOff($t, 1000_00, [], $this->rentUserId);
        RentEntries::advanceBack($t, 4000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame([0, 0], [RentBooks::due($t), RentBooks::advance($t)]);
        $this->assertSame([7000_00, -1000_00], [$this->credit('4050'), $this->credit('5950')]);
        // Cash holds nothing of the advance any more.
        $this->assertSame(-6000_00, $this->credit('1010'));
    }

    public function test_an_advance_that_was_used_is_not_taken_back(): void
    {
        $t = $this->tenancy;
        $advance = RentEntries::advance($t, 5000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $back = RentEntries::advanceBack($t, 2000_00, ['account_id' => $this->cash()], $this->rentUserId);

        try {
            Vouchers::reverse($advance, 'ভুলে লেখা হয়েছিল', $this->rentUserId);
            $this->fail('An advance that was given back in part was undone.');
        } catch (VoucherException $e) {
            $this->assertStringContainsString('অগ্রিম', $e->getMessage());
        }

        RentEntries::undo($back, 'ভুলে লেখা হয়েছিল', $this->rentUserId);
        RentEntries::undo($advance, 'ভুলে লেখা হয়েছিল', $this->rentUserId);
        $this->assertSame(0, RentBooks::advance($t));
        $this->assertSame([], RentBooks::moves($t));
        $this->assertCount(4, RentBooks::moves($t, clean: false));
    }

    public function test_a_form_sent_twice_counts_once(): void
    {
        $key = (string) Str::uuid();
        $one = RentEntries::take($this->tenancy, 500_00, ['account_id' => $this->cash(), 'form_key' => $key], $this->rentUserId);
        $two = RentEntries::take($this->tenancy, 500_00, ['account_id' => $this->cash(), 'form_key' => strtoupper($key)], $this->rentUserId);
        $this->assertTrue($one->is($two));
        $this->assertSame(-500_00, RentBooks::due($this->tenancy));
    }

    public function test_what_stood_before_is_no_income_and_can_be_put_right(): void
    {
        $t = $this->tenancy;
        RentEntries::start($t, 20000_00, 3000_00, ['day' => '2026-12-01'], $this->rentUserId);
        $this->assertSame([20000_00, 3000_00], [RentBooks::advance($t), RentBooks::due($t)]);
        RentEntries::start($t, 25000_00, 0, [], $this->rentUserId);
        $this->assertSame([25000_00, 0], [RentBooks::advance($t), RentBooks::due($t)]);
        $this->assertSame([25000_00, 0], RentEntries::startSums($t));
        $this->assertSame(-25000_00, $this->credit('3030'));
        $this->assertSame(1, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'rent_start')->where('status', 'posted')->count());

        RentEntries::advanceBack($t, 22000_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->refused('advance_used', fn () => RentEntries::start($t, 21000_00, 0, [], $this->rentUserId));
        RentEntries::start($t, 22000_00, 0, [], $this->rentUserId);
        $this->assertSame(0, RentBooks::advance($t));
        $this->assertSame(0, $this->credit('4050', '4992', '4090'));
    }

    public function test_the_account_goes_along_to_another_unit(): void
    {
        $old = $this->tenancy;
        RentEntries::advance($old, 9000_00, ['account_id' => $this->cash()], $this->rentUserId);
        RentEntries::bill($old, [['kind' => 'rent', 'paisa' => 4000_00]], [], $this->rentUserId);
        $new = Tenancies::move($old, $this->unit['A2'], '2026-12-25', $this->rentUserId);
        $move = RentEntries::carry($old->refresh(), $new, [], $this->rentUserId);
        $this->assertSame([0, 0, 9000_00, 4000_00], [RentBooks::advance($old), RentBooks::due($old), RentBooks::advance($new), RentBooks::due($new)]);
        $this->assertNull(RentEntries::carry($old, $new, [], $this->rentUserId));
        RentEntries::undo($move, 'ভুলে লেখা হয়েছিল', $this->rentUserId);
        $this->assertSame([9000_00, 4000_00, 0, 0], [RentBooks::advance($old), RentBooks::due($old), RentBooks::advance($new), RentBooks::due($new)]);

        // Paid ahead goes along as well.
        RentEntries::take($old, 5000_00, ['account_id' => $this->cash()], $this->rentUserId);
        RentEntries::carry($old, $new, [], $this->rentUserId);
        $this->assertSame([0, -1000_00], [RentBooks::due($old), RentBooks::due($new)]);
        $this->assertSame([0, 9000_00], [RentBooks::advance($old), RentBooks::advance($new)]);
    }

    public function test_money_paid_ahead_is_given_back_and_no_more(): void
    {
        $t = $this->tenancy;
        RentEntries::take($t, 1500_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->refused('more_than_ahead', fn () => RentEntries::back($t, 1500_01, ['account_id' => $this->cash()], $this->rentUserId));
        RentEntries::back($t, 1500_00, ['account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame([0, 0], [RentBooks::due($t), $this->credit('1010')]);
        $this->refused('more_than_ahead', fn () => RentEntries::back($t, 1_00, ['account_id' => $this->cash()], $this->rentUserId));
    }
}
