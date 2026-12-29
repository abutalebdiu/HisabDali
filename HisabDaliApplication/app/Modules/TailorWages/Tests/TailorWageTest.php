<?php

namespace App\Modules\TailorWages\Tests;

use App\Models\AuditLog;
use App\Modules\Home\Tests\Ids;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\TailorOrders\Support\Orders;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Support\Pays;
use App\Modules\TailorWages\Support\Pieces;
use App\Modules\TailorWages\Support\Rates;
use App\Modules\TailorWages\Support\Reckon;
use App\Modules\TailorWages\Support\Slip;
use App\Modules\TailorWages\Support\WageBook;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\TailorWages\Support\WageReport;
use App\Modules\TailorWork\Support\Work;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.04 Rates, reckoning, advance, paying, taking back and the report. Added by hand (batch 38). */
class TailorWageTest extends TestCase
{
    use RefreshDatabase;
    use WageSetup;

    public function test_pieces_that_are_ready_are_reckoned_once_and_paid(): void
    {
        $this->sewn($this->karim);
        $this->order(); // nobody sewed anything of it yet
        $key = '0190aaaa-0000-7000-8000-000000000001';
        $run = $this->reckon([$this->karim], key: $key)->first();

        $this->assertSame([3, 300_00, 300_00], [$run->pieces, $run->pieces_paisa, $run->total_paisa]);
        $this->assertSame(300_00, $this->balance('5140'));
        $this->assertSame(-300_00, $this->balance('2020', (string) $this->karim->getKey()));
        $this->assertSame('DM', substr((string) $run->voucher->number, 0, 2));
        // The same form again, and another one: nothing twice.
        $this->assertTrue($this->reckon([$this->karim], key: $key)->first()->is($run));
        $this->refuses('nothing', fn () => $this->reckon([$this->karim]));

        $pay = '0190aaaa-0000-7000-8000-000000000002';
        $this->pay($this->karim, 200, key: $pay);
        $this->pay($this->karim, 200, key: $pay);
        $this->assertSame(100_00, WageBook::owedTo((string) $this->shop->getKey(), (string) $this->karim->getKey()));
        $this->assertSame(['before' => 0, 'paid' => 200_00, 'left' => 100_00], WageBook::around($run));
        $this->refuses('ahead', fn () => $this->pay($this->karim, 101));

        // No sum in the change log, and none in what others read of the voucher.
        $this->assertStringNotContainsString('300', Ids::without(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'commerce.tailoring.wage%')->get()->toJson()));
    }

    public function test_the_index_keeps_a_piece_from_being_paid_twice(): void
    {
        $this->sewn($this->karim);
        $line = $this->reckon([$this->karim])->first()->lines->first();
        $this->expectException(UniqueConstraintViolationException::class);
        (new TailorWageLine)->forceFill(['id' => null] + array_diff_key($line->getAttributes(), ['id' => 1]))->save();
    }

    public function test_an_advance_is_taken_off_by_itself(): void
    {
        $this->pay($this->karim, 500, true);
        $this->assertSame(-500_00, WageBook::owedTo((string) $this->shop->getKey(), (string) $this->karim->getKey()));
        $this->clock('2026-12-26 12:00');
        $this->sewn($this->karim);
        $run = $this->reckon([$this->karim])->first();
        $this->assertSame(['before' => -500_00, 'paid' => 0, 'left' => -200_00], WageBook::around($run));
        $this->assertSame(-200_00, WageBook::owedTo((string) $this->shop->getKey(), (string) $this->karim->getKey()));
        $this->refuses('ahead', fn () => $this->pay($this->karim, 1));
        $text = Slip::text($run, 'নমুনা');
        $this->assertStringContainsString(__('tailor_wages.slip.left_ahead').': '.Money::show(200_00), $text);
        $this->assertStringNotContainsString('মালেক', $text);
    }

    public function test_what_another_page_gave_is_not_owed_here_any_more(): void
    {
        $this->sewn($this->karim);
        $this->reckon([$this->karim]);
        $id = (string) $this->karim->getKey();
        // Payroll owes him ৳500 more: not mixed in here.
        $post = fn (int $paisa) => Posting::post($this->shop, '2026-12-26', [['account' => '5140', 'debit' => max(0, $paisa), 'credit' => max(0, -$paisa), 'party_id' => $id], ['account' => '2020', 'credit' => max(0, $paisa), 'debit' => max(0, -$paisa), 'party_id' => $id]], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'x');
        $post(500_00);
        $this->assertSame(300_00, WageBook::owedTo((string) $this->shop->getKey(), $id));
        // It paid him ৳700: ৳100 of what stands here went with it.
        $post(-600_00);
        $this->assertSame([200_00, 100_00], [WageBook::owedTo((string) $this->shop->getKey(), $id), WageBook::elsewhere((string) $this->shop->getKey(), $id)]);
        $this->refuses('ahead', fn () => $this->pay($this->karim, 201));
    }

    public function test_more_and_less_by_hand_need_a_word(): void
    {
        $this->sewn($this->karim);
        $this->refuses('words', fn () => $this->reckon([$this->karim], ['add' => 500_00]));
        $this->refuses('below', fn () => $this->reckon([$this->karim], ['less' => 301_00, 'less_words' => 'কাপড় নষ্ট']));
        $run = $this->reckon([$this->karim], ['add' => 500_00, 'add_words' => 'ঈদের বোনাস', 'less' => 50_00, 'less_words' => 'কাপড় নষ্ট'])->first();
        $this->assertSame([300_00, 450_00, 750_00], [$run->pieces_paisa, $run->hand_paisa, $run->total_paisa]);
        $this->assertSame(750_00, $this->balance('5140'));
        // Wages that come out at nothing have no voucher and still keep their pieces.
        $this->sewn($this->rahim, [$this->sew($this->pyjama)]);
        $zero = $this->reckon([$this->rahim], ['less' => 60_00, 'less_words' => 'কাপড় নষ্ট'])->first();
        $this->assertNull($zero->voucher_id);
        $this->refuses('nothing', fn () => $this->reckon([$this->rahim]));
        Reckon::undo($zero, 'হিসাবটা ভুল হয়েছে', $this->by);
        $this->assertCount(1, Pieces::due($this->shop, '2026-12-26', (string) $this->rahim->getKey()));
    }

    public function test_the_rate_of_the_day_the_piece_was_ready_counts(): void
    {
        $id = fn ($p) => (string) $p->getKey();
        $old = $this->rate($this->panjabi, 150, ['starts_on' => '2026-12-28']);
        $this->rate($this->panjabi, 200, ['party_id' => $id($this->rahim)]);
        $this->rate($this->panjabi, 180, ['urgent' => true]);
        $this->rate($this->pyjama, 0, ['starts_on' => '2026-12-28']);
        $t = Rates::table($this->shop);
        $ask = fn ($who, bool $urgent, string $day, $g = null) => Rates::find($t, $id($g ?? $this->panjabi), 'whole', $who === null ? null : $id($who), $urgent, $day)['paisa'] ?? null;

        $this->assertSame([120_00, 150_00, 180_00, 200_00, 200_00], [$ask($this->karim, false, '2026-12-27'), $ask($this->karim, false, '2026-12-28'), $ask($this->karim, true, '2026-12-28'), $ask($this->rahim, false, '2026-12-28'), $ask($this->rahim, true, '2026-12-28')]);
        $this->assertSame([60_00, null, null], [$ask($this->karim, false, '2026-12-27', $this->pyjama), $ask($this->karim, false, '2026-12-28', $this->pyjama), $ask($this->karim, false, '2026-12-28', $this->shirt)]);
        $this->refuses('rate_there', fn () => $this->rate($this->panjabi, 130));

        $this->sewn($this->karim, [$this->sew($this->panjabi)]);
        $this->clock('2026-12-29 11:00');
        $this->sewn($this->karim, [$this->sew($this->panjabi)]);
        // Up to the 27th only the first one, then the second with the new rate.
        $this->assertSame(120_00, $this->reckon([$this->karim], to: '2026-12-27')->first()->total_paisa);
        $this->assertSame(150_00, $this->reckon([$this->karim])->first()->total_paisa);
        $this->refuses('rate_used', fn () => Rates::delete($old));
    }

    public function test_two_people_for_one_piece(): void
    {
        $order = $this->sewn($this->karim, [$this->sew($this->panjabi)]);
        $this->rate($this->panjabi, 30, ['part' => 'cut']);
        $this->rate($this->panjabi, 80, ['part' => 'sew']);
        $piece = $this->piece($order, 1);
        Pieces::divide($this->shop, $piece, ['cut' => (string) $this->rahim->getKey(), 'sew' => (string) $this->karim->getKey(), 'finish' => null]);
        $this->assertSame(30_00, $this->reckon([$this->rahim])->first()->total_paisa);
        // What is paid keeps its person; the rest can still be changed.
        $this->refuses('piece_paid', fn () => Pieces::divide($this->shop, $piece, ['cut' => (string) $this->karim->getKey(), 'sew' => (string) $this->karim->getKey()]));
        $this->refuses('piece_paid', fn () => Pieces::divide($this->shop, $piece, []));
        $this->assertSame(80_00, $this->reckon([$this->karim])->first()->total_paisa);
        $this->assertCount(0, Pieces::due($this->shop, '2026-12-26'));

        $whole = $this->sewn($this->karim, [$this->sew($this->panjabi)]);
        $this->reckon([$this->karim]);
        $this->refuses('piece_paid', fn () => Pieces::divide($this->shop, $this->piece($whole, 1), ['cut' => (string) $this->rahim->getKey()]));
    }

    public function test_only_the_cutter_named_leaves_the_sewing_with_who_sewed(): void
    {
        $order = $this->sewn($this->karim, [$this->sew($this->panjabi)]);
        $this->rate($this->panjabi, 30, ['part' => 'cut']);
        $this->rate($this->panjabi, 80, ['part' => 'sew']);
        Pieces::divide($this->shop, $this->piece($order, 1), ['cut' => (string) $this->rahim->getKey(), 'sew' => null, 'finish' => null]);
        $this->assertSame(30_00, $this->reckon([$this->rahim])->first()->total_paisa);
        $this->assertSame(80_00, $this->reckon([$this->karim])->first()->total_paisa);
    }

    public function test_a_fitting_and_a_step_taken_back_earn_nothing_new(): void
    {
        $order = $this->sewn($this->karim, [$this->sew($this->panjabi)]);
        $this->give($order);
        Work::fitting($this->piece($order, 1), 'হাতা ছোট', $this->by);
        // It came back before it was reckoned: it was ready once, so it counts.
        $this->assertSame(120_00, $this->reckon([$this->karim])->first()->total_paisa);
        $this->steps($order->refresh(), 1);
        $this->refuses('nothing', fn () => $this->reckon([$this->karim]));
        Work::back($this->piece($order, 1));
        $this->steps($order->refresh(), 1);
        $this->refuses('nothing', fn () => $this->reckon([$this->karim]));
    }

    public function test_a_page_that_is_out_of_date_is_refused(): void
    {
        $this->sewn($this->karim);
        $this->refuses('moved', fn () => Reckon::save($this->shop, '2026-12-26', [(string) $this->karim->getKey() => ['seen' => 120_00, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null]], '0190aaaa-0000-7000-8000-000000000009', $this->by));
        $this->assertSame(0, TailorWageRun::query()->withoutGlobalScopes()->count());
    }

    public function test_taking_back_frees_the_pieces_and_leaves_the_money_as_an_advance(): void
    {
        $this->sewn($this->karim);
        $run = $this->reckon([$this->karim])->first();
        $paid = $this->pay($this->karim, 300);
        // From the common page of vouchers.
        Vouchers::reverse($run->voucher, 'হিসাবটা ভুল হয়েছে', $this->by);
        $this->assertFalse($run->refresh()->stands());
        $this->assertSame(-300_00, WageBook::owedTo((string) $this->shop->getKey(), (string) $this->karim->getKey()));
        $this->assertSame(0, $this->balance('5140'));
        $this->refuses('undone', fn () => Reckon::undo($run, 'আরেকবার বাতিল করি', $this->by));
        $this->assertSame(300_00, $this->reckon([$this->karim])->first()->total_paisa);
        Pays::undo($paid, 'ভুল মানুষকে দেওয়া', $this->by);
        $this->assertFalse($paid->refresh()->load('voucher')->stands());
        $this->assertSame(300_00, WageBook::owedTo((string) $this->shop->getKey(), (string) $this->karim->getKey()));
        $this->refuses('undone', fn () => Pays::undo($paid, 'আরেকবার বাতিল করি', $this->by));
    }

    public function test_names_without_a_tailor_are_tied_with_one_press(): void
    {
        $order = $this->sewn(null);
        Work::worker($order, [(string) $this->piece($order, 1)->getKey(), (string) $this->piece($order, 2)->getKey()], 'জসিম');
        $plan = Reckon::plan($this->shop, '2026-12-26');
        $this->assertSame([[], ['জসিম' => 2], 1], [$plan['people'], $plan['names'], count($plan['nobody'])]);
        $jasim = WagePeople::add($this->shop, ['name' => 'জসিম মিয়া', 'mobile' => '+8801711223399']);
        $this->assertSame(2, Pieces::give($this->shop, (string) $jasim->getKey(), 'জসিম', null));
        $this->assertSame(1, Pieces::give($this->shop, (string) $this->karim->getKey(), null, [(string) $this->piece($order, 3)->getKey()]));
        $this->assertSame([240_00, 60_00], $this->reckon([$jasim, $this->karim])->pluck('total_paisa')->all());
        // The number belongs to somebody: only after a yes.
        $this->refuses('same_person', fn () => WagePeople::add($this->shop, ['name' => 'আরেকজন', 'mobile' => '+8801711223399']));
        $this->assertTrue(WagePeople::add($this->shop, ['name' => 'আরেকজন', 'mobile' => '+8801711223399', 'same_person' => true])->is($jasim));
        $this->refuses('name_there', fn () => WagePeople::add($this->shop, ['name' => 'করিম  দর্জি']));
    }

    public function test_pieces_from_before_the_beginning_are_left_out(): void
    {
        $this->sewn($this->karim);
        WagePeople::since($this->shop, '2026-12-27');
        $this->assertCount(0, Pieces::due($this->shop, '2026-12-31'));
        $order = $this->sewn($this->karim);
        Orders::cancel($order, ['form_key' => (string) Str::uuid(), 'charge_paisa' => 0, 'rest' => 'later', 'reason' => 'গ্রাহক চাননি'], $this->by);
        WagePeople::since($this->shop, null);
        // Sewn is sewn: also what was called off later.
        $this->assertCount(6, Pieces::due($this->shop, '2026-12-31'));
    }

    public function test_the_report_agrees_with_the_books(): void
    {
        $first = $this->sewn($this->karim, null, ['urgent' => true, 'urgent_amount' => '100']);
        $this->give($first);
        $this->sewn($this->rahim, [$this->sew($this->pyjama)]);
        $this->reckon([$this->karim, $this->rahim], ['add' => 40_00, 'add_words' => 'বোনাস']);
        $gone = $this->sewn($this->rahim, [$this->sew($this->pyjama)]);
        Reckon::undo($this->reckon([$this->rahim])->first(), 'হিসাবটা ভুল হয়েছে', $this->by);
        $period = ReportPeriod::make('this_month');

        foreach (WageReport::BY as $by) {
            $report = WageReport::report($this->shop, $period, $by);
            $this->assertSame(['pieces' => 4, 'wages' => 360_00, 'hand' => 40_00, 'total' => 400_00, 'income' => 1150_00 + $first->refresh()->urgent_paisa - $first->discount_paisa], $report['sums'], $by);
            $this->assertSame($report['sums']['total'], $this->balance('5140'));
            $this->assertSame($report['sums']['income'], (int) array_sum(array_column($report['rows'], 'income')));
            $this->assertSame(1, $report['open']);
        }

        $this->assertNotNull($gone);
    }
}
