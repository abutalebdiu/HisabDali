<?php

namespace App\Modules\MessMoney\Tests;

use App\Models\Voucher;
use App\Modules\Mess\Support\MessException;
use App\Modules\MessMoney\Models\MessMonth;
use App\Modules\MessMoney\Support\MessBooks;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\Months;
use App\Modules\MessMoney\Support\Opening;
use App\Modules\MessMoney\Support\Ways;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M54.04, M54.05 The figures of a month and finishing it, to the paisa. Added by hand (batch 33). */
class MonthBookTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    /** November: every day checked, রফিক 1, করিম 2 and a guest on the first day, সোহেল ½, তুহিন no meals. */
    private function november(): void
    {
        $this->eaten('2026-11-01', '2026-11-30', ['rafiq' => 100, 'karim' => 200, 'sohel' => 50, 'tuhin' => 0], 100);
        $this->spend('5130', 5000_01, '2026-11-05', 'rafiq');
        $this->spend('5130', 1234_56, '2026-11-12', 'karim', true, 'মাছ ও চাল');
        $this->spend('5110', 1000_00, '2026-11-20');
        $this->give(['rafiq' => 3000_00, 'karim' => 2500_50], '2026-11-02');
    }

    public function test_the_rate_and_each_part_are_exact(): void
    {
        $this->november();
        $book = MonthBook::of($this->mess, '2026-11');
        // 30 + 60 + 1 guest + 15 = 106 meals.
        $this->assertSame([10600, 6234_57, 7234_57], [$book['units'], $book['meal_costs'], $book['total']]);
        $this->assertSame(58_82, $book['rate_paisa']);
        $this->assertSame($book['total'], $book['shared']);
        [$rafiq, $karim, $sohel, $tuhin] = array_map(fn ($k) => $this->row($book, $this->mate[$k]), ['rafiq', 'karim', 'sohel', 'tuhin']);
        $this->assertSame([3000, 6100, 1500, 0], [$rafiq['units'], $karim['units'], $sohel['units'], $tuhin['units']]);
        $this->assertSame(100, $karim['guest']);
        $this->assertSame(6234_57, $rafiq['meal_part'] + $karim['meal_part'] + $sohel['meal_part']);
        // 623457 x 30/106 = 176450.09, x 61/106 = 358781.86, x 15/106 = 88225.05: the one paisa left goes to the largest rest.
        $this->assertSame([1764_50, 3587_82, 882_25, 0], [$rafiq['meal_part'], $karim['meal_part'], $sohel['meal_part'], $tuhin['meal_part']]);
        $this->assertSame([250_00, 250_00], [$tuhin['share'], $rafiq['share'] - $rafiq['meal_part']]);
        $this->assertSame(3000_00 - 2014_50, $rafiq['balance']);
        $this->assertSame([2500_50, 1234_56], [$karim['given'], $karim['own_cost']]);
        $this->assertSame(-250_00, $tuhin['balance']);
        // Before the month is closed the books hold only what was given.
        $this->assertSame(3000_00, MessBooks::balance($this->mess, $this->mate['rafiq']));
    }

    public function test_closing_takes_the_parts_off_once_and_the_mess_has_no_profit(): void
    {
        $this->november();
        $seen = Months::seen(MonthBook::of($this->mess, '2026-11'));
        $row = Months::close($this->mess, '2026-11', $seen, false, $this->messUserId);
        $this->assertTrue($row->is(Months::close($this->mess, '2026-11', $seen, false, $this->messUserId)));
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'mess_share')->count());
        $this->assertTrue(Months::isClosed($this->mess, '2026-11'));
        // 4991 = the costs, to the paisa; each account is what the paper says; all accounts together are the money of the members in the mess.
        $this->assertSame(-7234_57, $this->messBooks('4991'));
        $this->assertSame(7234_57, array_sum(MessBooks::costs($this->mess, '2026-11-01', '2026-11-30')));

        foreach ($row->figures['people'] as $p) {
            $this->assertSame($p['balance'], MessBooks::balances($this->mess, '2026-11-30')[$p['party_id']] ?? 0);
        }

        $this->assertSame(['2026-11-30'], DB::table('ledger_lines')->where('account_id', $this->messAccount('4991'))->pluck('entry_date')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        // The open sum goes on into December by itself.
        $december = MonthBook::of($this->mess, '2026-12');
        $this->assertSame(-250_00, $this->row($december, $this->mate['tuhin'])['earlier']);
        $this->assertSame([], $december['waiting']);
        // Nothing of a closed month can be written or taken back here.
        $this->assertThrows(fn () => $this->spend('5130', 100_00, '2026-11-30'), MessException::class);
        $this->assertThrows(fn () => $this->give(['rafiq' => 100_00], '2026-11-30'), MessException::class);
        $this->assertThrows(fn () => Vouchers::reverse(Voucher::query()->where('voucher_type', 'mess_share')->sole(), 'এই লেখাটা ভুল ছিল'), VoucherException::class);
        $this->assertThrows(fn () => Vouchers::reverse(Voucher::query()->where('voucher_type', 'mess_give')->first(), 'এই লেখাটা ভুল ছিল'), VoucherException::class);
        $this->assertFalse(Months::changed($this->mess, $row));
    }

    public function test_opening_again_only_the_last_one_and_every_paisa_comes_back(): void
    {
        $this->november();
        $before = MessBooks::balances($this->mess);
        $this->close('2026-11');
        $this->assertNotSame($before, MessBooks::balances($this->mess));
        $this->assertThrows(fn () => Months::open($this->mess, '2026-10', 'cost', $this->messUserId), MessException::class);
        Months::open($this->mess, '2026-11', 'cost', $this->messUserId);
        $this->assertEquals($before, array_filter(MessBooks::balances($this->mess)));
        $this->assertSame(0, $this->messBooks('4991'));
        $this->assertFalse(Months::isClosed($this->mess, '2026-11'));
        $this->spend('5130', 99_99, '2026-11-30');
        $this->close('2026-11');
        $this->assertSame(-7334_56, $this->messBooks('4991'));
        $this->assertSame(1, MessMonth::query()->count());
    }

    /** Batch 51: another page refuses such a cost now (MonthGateTest); one written before that still shows. */
    public function test_a_change_written_before_the_gate_shows(): void
    {
        $this->november();
        $row = $this->close('2026-11');
        DB::table('mess_months')->update(['state' => 'open']);
        \App\Modules\IncomeExpense\Support\CategoryVouchers::record($this->mess, 'expense', ['voucher_date' => '2026-11-15', 'lines' => [['account_id' => $this->messAccount('5150'), 'amount_paisa' => 500_00]], 'payments' => [['account_id' => $this->messAccount('1010'), 'amount_paisa' => 500_00]]], $this->messUserId);
        DB::table('mess_months')->update(['state' => 'closed']);
        $this->assertTrue(Months::changed($this->mess, $row));
        // The kept paper stays as it was.
        $this->assertSame(7234_57, MonthBook::read($this->mess, '2026-11')['total']);
    }

    public function test_what_stands_in_the_way(): void
    {
        $this->spend('5130', 1000_00, '2026-11-05');
        $keys = fn (string $month) => array_column(Months::hurdles($this->mess, $month, MonthBook::of($this->mess, $month)), 'hard', 'key');
        // No meals at all: nobody can carry the bazar.
        $this->assertSame(['nobody' => true, 'open_days' => false], $keys('2026-11'));
        $this->assertThrows(fn () => $this->close('2026-11'), MessException::class);
        $this->eaten('2026-11-01', '2026-11-29', ['rafiq' => 100]);
        $this->assertSame(['open_days' => false], $keys('2026-11'));
        $this->assertThrows(fn () => $this->close('2026-11', false), MessException::class);
        $this->spend('5110', 100_00, '2026-12-02');
        $this->assertSame(['not_over' => true, 'before' => true], $keys('2026-12'));
        // Somebody writes a cost between the look and the yes.
        $seen = Months::seen(MonthBook::of($this->mess, '2026-11'));
        $this->spend('5130', 1_00, '2026-11-06');
        $this->assertThrows(fn () => Months::close($this->mess, '2026-11', $seen, true, $this->messUserId), MessException::class);
        $this->close('2026-11');
        // The last day of the month is enough.
        $this->messClock('2026-12-31 21:00');
        $this->assertArrayNotHasKey('not_over', $keys('2026-12'));
        $this->close('2026-12');
        $this->give(['rafiq' => 10_00], '2026-12-31');
    }

    public function test_rent_seats_days_and_who_has_no_part(): void
    {
        $rent = $this->messAccount('5100');
        $this->spend('5100', 10000_00, '2026-12-05');
        $this->spend('5150', 1000_00, '2026-12-05');
        // Two seats have no rent written: alike, and the page says why.
        $book = MonthBook::of($this->mess, '2026-12');
        $this->assertSame(['equal', true, false], [$book['costs'][0]['way'], $book['costs'][0]['fallback'], $book['costs'][0]['by_days']]);
        $this->assertSame([2500_00, 2500_00, 2500_00, 2500_00], array_values($book['costs'][0]['parts']));
        $this->seat['2a']->forceFill(['rent_paisa' => 2500_00])->save();
        $this->seat['2b']->forceFill(['rent_paisa' => 2500_00])->save();
        $book = MonthBook::of($this->mess, '2026-12');
        $this->assertSame([3000_00, 2000_00, 2500_00, 2500_00], array_map(fn ($k) => $book['costs'][0]['parts'][(string) $this->mate[$k]->party_id], ['rafiq', 'karim', 'sohel', 'tuhin']));
        // তুহিন left on the 12th: 12 days of 24, so half of his rent; and he has no internet.
        $this->mate['tuhin']->forceFill(['left_on' => '2026-12-12'])->save();
        DB::table('mess_stays')->where('member_id', $this->mate['tuhin']->getKey())->update(['until_on' => '2026-12-12']);
        Ways::save($this->mess, [$this->messAccount('5150') => ['way' => 'equal', 'by_days' => false, 'out' => [(string) $this->mate['tuhin']->getKey()]]]);
        $book = MonthBook::of($this->mess, '2026-12');
        $tuhin = $this->row($book, $this->mate['tuhin']);
        // 10,000 x 1250 / 8750
        $this->assertSame([12, 1428_57, 1428_57], [$tuhin['days'], $tuhin['parts'][$rent], $tuhin['share']]);
        $this->assertSame(11000_00, $book['shared']);
        Ways::save($this->mess, [$rent => ['way' => 'seat', 'by_days' => false, 'out' => []]]);
        $this->assertSame([2500_00], array_values(array_unique(MonthBook::of($this->mess, '2026-12')['costs'][0]['parts'])));
        // The way of the internet stayed.
        $this->assertSame('equal', Ways::of($this->mess, $this->messAccount('5150'), '5150')['way']);
        $this->assertCount(3, MonthBook::of($this->mess, '2026-12')['costs'][1]['parts']);
    }

    public function test_months_not_closed_count_in_what_somebody_has_now_and_a_return_is_one_person(): void
    {
        $this->november();
        $this->give(['tuhin' => 1000_00], '2026-12-03');
        $december = $this->row(MonthBook::of($this->mess, '2026-12'), $this->mate['tuhin']);
        $this->assertSame([-250_00, 1000_00, 750_00], [$december['earlier'], $december['given'], $december['balance']]);
        // তুহিন leaves and comes back in the same month: one person, one part.
        $this->mate['tuhin']->forceFill(['left_on' => '2026-12-05'])->save();
        $again = new \App\Modules\Mess\Models\MessMember;
        $again->forceFill(['business_id' => $this->mess->getKey(), 'party_id' => $this->mate['tuhin']->party_id, 'joined_on' => '2026-12-15'])->save();
        $this->spend('5110', 400_00, '2026-12-20');
        $book = MonthBook::of($this->mess, '2026-12');
        $this->assertCount(4, $book['people']);
        $row = $this->row($book, $again);
        $this->assertSame([100_00, 15, (string) $again->getKey()], [$row['share'], $row['days'], $row['member_id']]);
        $this->assertCount(2, $row['ids']);
    }

    public function test_what_stood_before_is_set_changed_and_taken_away(): void
    {
        Opening::set($this->mate['sohel'], 700_00, $this->messUserId);
        Opening::set($this->mate['sohel'], 700_00, $this->messUserId);
        $this->assertSame([700_00, 700_00], [Opening::get($this->mate['sohel']), MessBooks::balance($this->mess, $this->mate['sohel'])]);
        $this->assertSame(700_00, $this->row(MonthBook::of($this->mess, '2026-12'), $this->mate['sohel'])['earlier']);
        Opening::set($this->mate['sohel'], -50_25, $this->messUserId);
        $this->assertSame(-50_25, MessBooks::balance($this->mess, $this->mate['sohel']));
        $this->assertSame(-50_25, $this->messBooks('3030'));
        Opening::set($this->mate['sohel'], 0, $this->messUserId);
        $this->assertSame([0, 0], [Opening::get($this->mate['sohel']), MessBooks::balance($this->mess, $this->mate['sohel'])]);
        $this->assertNull(Opening::set($this->mate['sohel'], 0, $this->messUserId));
    }

    /** More cash than the books said goes to the members, less is carried by them; both to the paisa. */
    public function test_a_cash_difference_is_shared_too(): void
    {
        \App\Modules\Ledger\Support\Posting::post($this->mess, '2026-11-10', ['1010' => ['debit' => 10_01], '5920' => ['credit' => 10_01]], $this->mate['sohel']);
        $this->close('2026-11');
        $this->assertSame([10_01, 10_01], [$this->messBooks('4991'), array_sum(MessBooks::balances($this->mess))]);
        $this->assertSame(2_51, max(MessBooks::balances($this->mess)));
        Months::open($this->mess, '2026-11', 'cost', $this->messUserId);
        $this->assertSame(0, array_sum(MessBooks::balances($this->mess)));
    }

    /** 23 people and sums that do not divide: every paisa finds its place. */
    public function test_many_people_and_odd_sums_add_up(): void
    {
        foreach (range(1, 19) as $i) {
            $this->mate['m'.$i] = $this->messMember('সদস্য '.str_repeat('ক', $i), '2026-11-'.sprintf('%02d', $i));
        }

        $this->eaten('2026-11-20', '2026-11-24', collect($this->mate)->map(fn ($m, $k) => 50 * (1 + strlen($k) % 4))->all(), 50);
        $this->spend('5130', 9999_97, '2026-11-20');
        $this->spend('5110', 1000_01, '2026-11-20');
        $this->spend('5150', 7, '2026-11-20');
        Ways::save($this->mess, [$this->messAccount('5110') => ['way' => 'equal', 'by_days' => true, 'out' => []]]);
        $row = $this->close('2026-11');
        $this->assertSame([11000_05, 11000_05], [$row->figures['total'], $row->figures['shared']]);
        $this->assertSame(-11000_05, array_sum(MessBooks::balances($this->mess)));
        $this->assertSame(-11000_05, $this->messBooks('4991'));
    }

    public function test_a_locked_time_is_not_opened(): void
    {
        $this->november();
        $this->close('2026-11');
        DB::table('businesses')->where('id', $this->mess->getKey())->update(['lock_date' => '2026-11-30']);
        $this->assertThrows(fn () => Months::open($this->mess->refresh(), '2026-11', 'cost', $this->messUserId), MessException::class);
        $this->assertTrue(Months::isClosed($this->mess, '2026-11'));
    }
}
