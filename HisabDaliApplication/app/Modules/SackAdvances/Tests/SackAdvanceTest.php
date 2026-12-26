<?php

namespace App\Modules\SackAdvances\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdOuts\Support\OutDesk;
use App\Modules\ColdRooms\Support\ColdException;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Modules\SackAdvances\Models\SackAdvanceStep;
use App\Modules\SackAdvances\Support\AdvanceException;
use App\Modules\SackAdvances\Support\AdvanceGate;
use App\Modules\SackAdvances\Support\AdvanceNews;
use App\Modules\SackAdvances\Support\AdvancePermits;
use App\Modules\SackAdvances\Support\Holds;
use App\Modules\SackAdvances\Support\LenderMoney;
use App\Modules\SackAdvances\Support\SackAdvances;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M61.04 Shut for everybody, opened by two papers; money past the books or through account 2240; sacks held until the lender lets them go. Added by hand (batch 37). */
class SackAdvanceTest extends TestCase
{
    use RefreshDatabase;
    use SackSetup;

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (AdvanceException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('sack_advance', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function step(SackAdvance $a, string $kind, array $with = []): SackAdvance
    {
        return SackAdvances::step($this->business, $a, $kind, $this->event($with), (string) $this->user->id);
    }

    public function test_it_is_shut_for_everybody_until_both_papers_are_written(): void
    {
        $lot = $this->lot();
        $somebody = $this->newPerson('মহাজন');
        $this->assertSame('platform', AdvanceGate::closed($this->business));
        $this->refused('shut', fn () => $this->advance($somebody, [$lot->id => 10]));

        AdvancePermits::open(null, ['no_end' => true] + $this->paper(), $this->admin());
        $this->assertSame('none', AdvanceGate::closed($this->business));

        $bank = $this->openGate();
        $this->assertNull(AdvanceGate::closed($this->business));
        $this->assertSame([$bank => 'নমুনা কৃষি ব্যাংক'], AdvanceGate::lenders($this->business));
        // Open for that lender only, never for anybody else.
        $this->refused('shut', fn () => $this->advance($somebody, [$lot->id => 10]));
        $this->assertSame(1, $this->advance($bank, [$lot->id => 10])->number);

        // Another storage has nothing of it.
        [, $other] = $this->owner('ricemill');
        $this->storageOn($other);
        $this->assertSame('none', AdvanceGate::closed($other));
    }

    public function test_a_paper_that_ended_or_was_shut_stops_new_ones_but_not_what_exists(): void
    {
        $lot = $this->lot();
        $bank = $this->openGate(['valid_until' => '2026-12-31']);
        $a = $this->advance($bank, [$lot->id => 40], ['way' => 'through', 'account_id' => $this->cash(), 'passed_on' => false]);
        $this->clockAt('2027-01-01 12:00');
        $this->assertSame('ended', AdvanceGate::closed($this->business, $bank));
        $this->refused('shut', fn () => $this->advance($bank, [$lot->id => 10]));
        // No new money for the farmer either; it goes back to the lender.
        $this->refused('shut', fn () => $this->step($a, 'given', ['paisa' => 20000_00, 'on_day' => '2027-01-01']));
        $this->step($a, 'passed', ['paisa' => 20000_00, 'on_day' => '2027-01-01']);
        $this->step($a, 'said', ['paisa' => 0, 'on_day' => '2027-01-01']);
        $this->step($a, 'freed', ['all' => true, 'on_day' => '2027-01-01']);
        $this->assertSame([0, 0, 'done'], [Holds::on($lot), $this->net('2240'), $a->fresh()->state('2027-01-01')]);

        $this->openGate(['valid_until' => '2027-12-31']);
        AdvancePermits::shut($this->permit($bank), 'চুক্তি শেষ হয়েছে', $this->admin());
        $this->assertSame('shut', AdvanceGate::closed($this->business));
        $this->openGate();
        AdvancePermits::shut(AdvancePermits::platform(), 'নতুন মত লাগবে', $this->admin());
        $this->assertSame('platform', AdvanceGate::closed($this->business));
    }

    public function test_money_straight_to_the_farmer_writes_nothing_in_the_books(): void
    {
        $lot = $this->lot();
        $a = $this->advance($this->openGate(), [$lot->id => 60]);
        $this->step($a, 'paid_direct', ['paisa' => 5000_00]);
        $this->step($a, 'said', ['paisa' => 15500_00]);
        $this->assertSame(0, Voucher::query()->withoutGlobalScope('business')->count());
        $this->assertSame(0, DB::table('ledger_lines')->where('business_id', $this->business->id)->count());
        $f = SackAdvances::figures($a->fresh()->load('steps'));
        $this->assertSame([20000_00, 5000_00, 15500_00, 0], [$f['given'], $f['back'], $f['said'], $f['here']]);
        $this->assertNull($a->fresh()->closed_on);
        $this->step($a, 'said', ['paisa' => 0, 'on_day' => '2026-12-26']);
        $this->assertSame('2026-12-26', $a->fresh()->closed_on->toDateString());
        // Paid, but the lender said nothing about the sacks: they stay.
        $this->assertSame(60, Holds::on($lot));
        // The word is taken back: it runs again.
        $said = $a->steps()->where('kind', 'said')->where('paisa', 0)->firstOrFail();
        SackAdvances::undoStep($this->business, $a, (string) $said->id, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertNull($a->fresh()->closed_on);
        $this->assertStringNotContainsString('15500', (string) AuditLog::query()->where('event', 'like', 'agri.rice_mill.advance.%')->get()->toJson());
    }

    public function test_money_through_us_stands_at_zero_when_all_is_passed_on(): void
    {
        $lot = $this->lot();
        $bank = $this->openGate();
        $wish = $this->wish($bank, [$lot->id => 60], ['way' => 'through', 'account_id' => $this->cash(), 'passed_on' => false]);
        $a = SackAdvances::record($this->business, $wish, (string) $this->user->id);
        // Sent twice: once.
        $this->assertSame($a->id, SackAdvances::record($this->business, $wish, (string) $this->user->id)->id);
        $this->assertSame([20000_00, 20000_00, -20000_00], [LenderMoney::held($this->business, $bank), $this->net('1010'), $this->net('2240')]);
        $this->refused('give_more', fn () => $this->step($a, 'given', ['paisa' => 20000_01]));
        $this->step($a, 'given', ['paisa' => 20000_00]);
        $this->assertSame([0, 0], [LenderMoney::held($this->business, $bank), $this->net('1010')]);
        $this->refused('pass_more', fn () => $this->step($a, 'passed', ['paisa' => 100]));

        // Paid back through us, with a charge of the lender in it, then passed on in two parts.
        $this->step($a, 'paid_in', ['paisa' => 21000_00]);
        $this->assertSame(21000_00, LenderMoney::held($this->business, $bank));
        $this->step($a, 'passed', ['paisa' => 15000_00]);
        $this->step($a, 'passed', ['paisa' => 6000_00]);
        $this->assertSame([0, 0], [$this->net('2240'), $this->net('1010')]);
        // Never an income, a loan or a due of the storage.
        $this->assertSame(['1010', '2240'], DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->distinct()->orderBy('a.code')->pluck('a.code')->all());

        // Money that was passed on cannot be taken back from under it, from whatever page.
        $in = $a->steps()->where('kind', 'paid_in')->firstOrFail();

        try {
            Vouchers::reverse($in->voucher, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
            $this->fail('More would have gone out than came.');
        } catch (VoucherException $e) {
            $this->assertSame(__('sack_advances.errors.gone'), $e->getMessage() === '' ? '' : Vouchers::message($e));
        }

        // The last one taken back on the common page: the step goes with it.
        $out = $a->steps()->where('kind', 'passed')->where('paisa', 6000_00)->firstOrFail();
        Vouchers::reverse($out->voucher, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertNotNull($out->fresh()->undone_at);
        $this->assertSame(6000_00, SackAdvances::figures($a->fresh()->load('steps'))['here']);
    }

    public function test_a_voucher_of_a_lender_is_written_from_an_advance_only(): void
    {
        $this->expectException(VoucherException::class);
        Vouchers::create($this->business, 'lender_money', ['voucher_date' => '2026-12-26', 'party_id' => $this->farmer, 'meta' => ['way' => 'in']], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) \App\Modules\Ledger\Support\SystemAccounts::ensure($this->business, '2240')->id, 'amount_paisa' => 100], ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->cash(), 'amount_paisa' => 100],
        ], (string) $this->user->id);
    }

    public function test_held_sacks_do_not_go_out(): void
    {
        $lot = $this->lot(100);
        $bank = $this->openGate();
        $a = $this->advance($bank, [$lot->id => 60]);
        $this->assertSame(60, Holds::on($lot));
        $this->openBusinessAs($this->user, $this->business);
        $this->assertStringContainsString('নমুনা কৃষি ব্যাংক', (string) Holds::why($lot));
        $out = fn (int $n) => OutDesk::letGo($this->business, ['form_key' => (string) Str::uuid(), 'party_id' => $this->farmer, 'sacks' => [$lot->id => $n], 'out_on' => '2026-12-26', 'taken_by' => null, 'owed_ok' => true, 'owed_word' => 'মৌসুম শেষে দেবেন'], (string) $this->user->id, true);

        try {
            $out(41);
            $this->fail('Held sacks went out.');
        } catch (ColdException $e) {
            $this->assertSame('held', $e->reason);
        }

        $out(40);
        $this->assertSame(60, ColdLots::left($lot));
        // One lender's sacks cannot stand for another, nor sacks that are gone.
        $mfi = $this->openGate(['lender_name' => 'নমুনা ক্ষুদ্রঋণ', 'kind' => 'mfi']);
        $this->refused('not_free', fn () => $this->advance($mfi, [$lot->id => 1]));

        // The lender lets some go, then the rest.
        $this->step($a, 'freed', ['sacks' => [$lot->id => 20]]);
        $this->assertSame(40, Holds::on($lot));
        $this->refused('go_more', fn () => $this->step($a, 'freed', ['sacks' => [$lot->id => 41]]));
        $this->refused('who', fn () => $this->step($a, 'freed', ['all' => true, 'who' => '']));
        $out(20);
        // Those that left cannot be held again.
        $freed = $a->steps()->where('kind', 'freed')->firstOrFail();
        $this->refused('not_free', fn () => SackAdvances::undoStep($this->business, $a, (string) $freed->id, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id));
        $this->step($a, 'freed', ['all' => true]);
        $this->assertSame([0, null], [Holds::on($lot), Holds::why($lot)]);
        $out(40);
    }

    public function test_what_is_refused_when_it_is_written(): void
    {
        $lot = $this->lot(50);
        $bank = $this->openGate();
        $theirs = $this->lot(50, $this->newPerson('রহিমা বেগম'));
        $this->refused('agreed', fn () => $this->advance($bank, [$lot->id => 5], ['agreed' => false]));
        $this->refused('not_free', fn () => $this->advance($bank, [$lot->id => 51]));
        $this->refused('sacks', fn () => $this->advance($bank, [$theirs->id => 5]));
        $this->refused('sacks', fn () => $this->advance($bank, []));
        $this->refused('due', fn () => $this->advance($bank, [$lot->id => 5], ['due_on' => '2026-12-01']));
        $this->refused('future', fn () => $this->advance($bank, [$lot->id => 5], ['given_on' => '2026-12-27', 'due_on' => '2027-01-27']));
        $this->refused('account', fn () => $this->advance($bank, [$lot->id => 5], ['way' => 'through']));
        $this->assertSame([0, 0], [SackAdvance::query()->withoutGlobalScope('business')->count(), Holds::on($lot)]);
    }

    public function test_a_wrong_entry_is_taken_back_with_its_money(): void
    {
        $lot = $this->lot();
        $bank = $this->openGate();
        $a = $this->advance($bank, [$lot->id => 60], ['way' => 'through', 'account_id' => $this->cash(), 'passed_on' => true]);
        $this->assertSame(2, SackAdvanceStep::query()->withoutGlobalScope('business')->count());
        $this->step($a, 'said', ['paisa' => 100]);
        $this->refused('has_steps', fn () => SackAdvances::undo($this->business, $a, 'ভুল কৃষকের নামে লেখা', (string) $this->user->id));
        SackAdvances::undoStep($this->business, $a, (string) $a->steps()->where('kind', 'said')->value('id'), 'ভুল কৃষকের নামে লেখা', (string) $this->user->id);
        SackAdvances::undo($this->business, $a, 'ভুল কৃষকের নামে লেখা', (string) $this->user->id);
        $this->assertSame([0, 0, 0, 0], [Holds::on($lot), $this->net('2240'), $this->net('1010'), Voucher::query()->withoutGlobalScope('business')->where('status', 'posted')->count()]);
        $this->refused('undone', fn () => $this->step($a, 'said', ['paisa' => 0]));
        $this->assertSame(2, $this->advance($bank, [$lot->id => 100])->number);
    }

    public function test_one_notice_the_day_before_without_names_and_sums(): void
    {
        $lot = $this->lot();
        $bank = $this->openGate();
        $this->advance($bank, [$lot->id => 10], ['due_on' => '2026-12-27']);
        $this->advance($bank, [$lot->id => 10], ['due_on' => '2026-12-27']);
        $done = $this->advance($bank, [$lot->id => 10], ['due_on' => '2026-12-27']);
        $this->step($done, 'said', ['paisa' => 0]);
        $this->assertSame([1, 0], [AdvanceNews::run(), AdvanceNews::run()]);
        $news = Notification::query()->withoutGlobalScopes()->where('type', 'sack_advance.due')->where('channel', Notification::IN_APP)->firstOrFail();
        $text = json_encode($news->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('২', $text);
        $this->assertStringNotContainsString('করিম', $text);
        $this->assertStringNotContainsString('20000', $text);
        $this->assertSame(0, AdvanceNews::run('2026-12-28'));
    }

    public function test_money_of_one_advance_is_never_taken_from_that_of_another(): void
    {
        $bank = $this->openGate();
        $lot = $this->lot(100);
        $through = ['way' => 'through', 'account_id' => $this->cash(), 'passed_on' => false];
        $a = $this->advance($bank, [$lot->id => 40], $through);
        $other = $this->advance($bank, [$lot->id => 40], $through);
        SackAdvances::step($this->business, $a, 'passed', $this->event(['paisa' => 20000_00]), (string) $this->user->id);
        // It went back to the lender: what lies here now is the money of the other advance.
        $this->refused('give_more', fn () => SackAdvances::step($this->business, $a->refresh(), 'given', $this->event(['paisa' => 20000_00]), (string) $this->user->id));
        $came = $a->refresh()->steps->firstWhere('kind', 'came');

        try {
            SackAdvances::undoStep($this->business, $a, (string) $came->id, 'Wrong entry', (string) $this->user->id);
            $this->fail('Money that was passed on was taken back.');
        } catch (VoucherException $e) {
            $this->assertSame('lender_money_gone', $e->codeKey);
        }

        $this->assertSame([0, 20000_00, -20000_00], [SackAdvances::figures($a->refresh())['here'], SackAdvances::figures($other->refresh())['here'], $this->net('2240')]);
    }
}
