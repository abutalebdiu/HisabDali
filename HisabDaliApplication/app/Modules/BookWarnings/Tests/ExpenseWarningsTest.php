<?php

namespace App\Modules\BookWarnings\Tests;

use App\Models\Asset;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\Warnings;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M36.06 Expenses that stand out, and those that only seem to. Added by hand (batch 24). */
class ExpenseWarningsTest extends TestCase
{
    use RefreshDatabase;
    use WarningTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open();
        $this->only('expense');
    }

    public function test_an_expense_far_above_its_heading_is_told_once_with_what_is_usual(): void
    {
        $this->usual();
        $v = $this->spend('5170', 2000);
        $this->spend('5170', 900); // under the least sum
        $before = DB::table('ledger_lines')->count();

        $this->assertSame(1, $this->look());
        $this->assertSame(['expense_high'], $this->kinds());
        $w = $this->warning('expense_high');
        $this->assertSame([200000, (string) $v->getKey(), BookWarning::FRESH], [$w->amount_paisa, $w->voucher_id, $w->state]);
        $this->assertSame('চা-নাস্তা ও আপ্যায়ন খাতে ২০-১২-২০২৬ তারিখে ৳২,০০০.০০ লেখা হয়েছে। গত ৬ মাসে এই খাতে একবারে সাধারণত ৳২০২.০০-এর মতো লেখা হয় (৬টি খরচ দেখে)। অঙ্কটা মিলিয়ে দেখুন।', $this->says('expense_high'));

        // Looked at again, nothing new; the books are as they were.
        $this->assertSame(0, $this->look());
        $this->assertSame($before, DB::table('ledger_lines')->count());
        $this->assertDatabaseCount('sms_messages', 0);
        $this->assertDatabaseCount('ai_calls', 0);
    }

    public function test_without_enough_earlier_ones_or_when_as_much_was_paid_before_nothing_is_said(): void
    {
        $this->spend('5160', 9000); // the first of its heading
        $this->usual();
        // The rent of the tea stall, twice before.
        foreach (['2026-10-01', '2026-11-01'] as $day) {
            $this->clock($day.' 10:00');
            $this->spend('5170', 3000, $day);
        }
        $this->clock('2026-12-20 12:00');
        $this->spend('5170', 3000);

        $this->assertSame(0, $this->look());
        $this->assertSame([], $this->kinds());
    }

    public function test_how_strict_changes_what_is_told(): void
    {
        $this->usual('5170', 400);
        $this->spend('5170', 1000); // two and a half times

        $this->assertSame(0, $this->look());
        $this->only('expense', 'strict');
        DB::table('book_warning_looks')->delete();
        $this->assertSame(1, $this->look());
        $this->assertSame(['expense_high'], $this->kinds());
    }

    public function test_a_vehicle_is_held_against_its_own_costs_when_it_has_enough(): void
    {
        $asset = $this->asset('ভ্যান');
        $other = $this->asset('ট্রাক');
        $this->usual('5120', 3000, ['asset_id' => $other]);
        $this->usual('5120', 300, ['asset_id' => $asset]);
        $this->spend('5120', 2500, '2026-12-20', ['asset_id' => $asset]);
        $this->spend('5120', 4000, '2026-12-20', ['asset_id' => $other]);

        $this->assertSame(1, $this->look());
        $w = $this->warning('expense_high');
        $this->assertSame([$asset, 30200, true], [$w->asset_id, $w->fact('usual'), $w->fact('own')]);
        $this->assertStringContainsString('ভ্যান: মাল আনা ও পরিবহন খাতে', $this->says('expense_high'));
    }

    public function test_the_same_expense_twice_and_what_is_not_the_same(): void
    {
        $one = $this->spend('5110', 1500);
        $two = $this->spend('5110', 1500);
        $this->spend('5110', 1500, '2026-12-19'); // another day
        $this->spend('5160', 1500); // another heading
        $this->spend('5160', 1500, '2026-12-20', ['asset_id' => $this->asset('ফ্রিজ')]); // for something else
        $this->spend('5170', 20);
        $this->spend('5170', 20); // two cups of tea

        $this->assertSame(1, $this->look());
        $w = $this->warning('expense_twice');
        $pair = [(string) $one->getKey(), (string) $two->getKey()];
        $this->assertEqualsCanonicalizing($pair, [$w->voucher_id, $w->other_voucher_id]);
        $this->assertStringContainsString('একই অঙ্ক, ৳১,৫০০.০০, দুইবার লেখা আছে', $this->says('expense_twice'));

        // Either of them reversed: gone from the list at once, and marked by the next look.
        Vouchers::reverse($one, 'ভুল করে দুইবার লেখা');
        $this->assertSame([], $this->kinds());
        $this->look();
        $this->assertNotNull(BookWarning::withoutGlobalScope('business')->sole()->gone_at);
    }

    public function test_an_expense_written_long_after_its_day_but_not_in_a_new_business_nor_a_correction(): void
    {
        $this->spend('5110', 800, '2026-12-01');
        $v = $this->spend('5110', 900, '2026-10-01');
        $this->assertSame(1, $this->look());
        $this->assertSame(80, $this->warning('expense_late')->fact('days'));
        $this->assertStringContainsString('০১-১০-২০২৬, কিন্তু লেখা হয়েছে ২০-১২-২০২৬ তারিখে, ৮০ দিন পরে', $this->says('expense_late'));

        // Put right by a correction: the old one goes, the new one is not told.
        $this->clock('2026-12-20 13:00');
        Vouchers::correct($v, 'অঙ্ক ভুল ছিল, ঠিক করা', ['voucher_date' => '2026-10-01'], [['line_kind' => 'account', 'account_id' => $this->account('5110'), 'amount_paisa' => 95000], ['line_kind' => 'payment', 'account_id' => $this->account('1010'), 'amount_paisa' => 95000]]);
        $this->assertSame(0, $this->look());
        $this->assertSame([], $this->kinds());

        DB::table('businesses')->where('id', $this->business->getKey())->update(['created_at' => '2026-12-10']);
        $this->spend('5160', 700, '2026-09-01');
        $this->assertSame(0, $this->look());
    }

    public function test_tell_me_no_more_holds_for_the_heading_and_for_a_time(): void
    {
        $this->usual();
        $this->usual('5160', 300);
        $this->spend('5170', 2000);
        $this->look();
        Warnings::settle($this->warning('expense_high'), BookWarning::OK, 'মিলাদ ছিল', true, (string) $this->user->getKey());
        $this->assertSame([], $this->kinds());

        $this->clock('2026-12-21 12:00');
        $this->spend('5170', 2500, '2026-12-21');
        $this->spend('5160', 5000, '2026-12-21');
        $this->assertSame(1, $this->look());
        $this->assertSame($this->account('5160'), BookWarning::withoutGlobalScope('business')->open()->sole()->account_id);

        // The time is over.
        $this->clock('2027-03-25 12:00');
        foreach (['2027-01-05', '2027-01-15', '2027-02-05', '2027-02-15', '2027-03-05'] as $day) {
            $this->spend('5170', 200, $day);
        }
        $this->look();
        $this->clock('2027-03-26 12:00');
        $this->spend('5170', 6000, '2027-03-26');
        $this->look();
        $this->assertSame(1, BookWarning::withoutGlobalScope('business')->where('account_id', $this->account('5170'))->where('amount_paisa', 600000)->count());
    }

    public function test_income_and_other_businesses_count_nowhere(): void
    {
        $this->usual();
        $this->spend('5170', 2000);
        $mine = $this->business;
        ['business' => $this->business] = $this->signInOwner('retail');
        $this->only('expense');
        $this->assertSame(0, $this->look());
        $this->assertSame([], $this->kinds());
        $this->business = $mine;
        $this->assertSame(1, $this->look());
    }

    private function asset(string $name): string
    {
        $asset = new Asset(['asset_type' => 'equipment', 'name' => $name, 'ownership' => 'own']);
        $asset->forceFill(['business_id' => $this->business->getKey(), 'code' => 'A-'.Carbon::now()->getTimestamp().random_int(100, 999)])->save();

        return (string) $asset->getKey();
    }
}
