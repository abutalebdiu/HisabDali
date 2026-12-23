<?php

namespace App\Modules\LaundryClaims\Tests;

use App\Models\AuditLog;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Support\ClaimException;
use App\Modules\LaundryClaims\Support\ClaimReport;
use App\Modules\LaundryClaims\Support\ClaimRules;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.05 Claims: one for a piece, the proposal, agreeing, paying in parts, on the account, the washing let off, found again. Added by hand (batch 27). */
class ClaimTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    private LaundryOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
        $this->order = $this->laundryOrder();
    }

    /** @param array<string, mixed> $more */
    private function claim(int $piece = 0, array $more = [], ?LaundryOrder $order = null): LaundryClaim
    {
        return Claims::open($this->laundry, $more + ['form_key' => (string) Str::uuid(), 'piece_id' => (string) ($order ?? $this->order)->pieces[$piece]->getKey(), 'kind' => 'missing', 'seen_on' => '2026-12-23'], $this->laundryUserId);
    }

    /** @return array<string, mixed> */
    private function cash(?string $taka = null, int $onAccount = 0): array
    {
        return ['form_key' => (string) Str::uuid(), 'payments' => $taka === null && $onAccount > 0 ? [] : [['account_id' => $this->laundryCash, 'amount' => $taka]], 'auto_pay' => $taka === null, 'on_account' => $onAccount];
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (ClaimException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('laundry_claims.', $e->userMessage());
        }
    }

    private function owes(): int
    {
        return $this->laundryBalance('1100', (string) $this->rasheda->getKey());
    }

    public function test_one_claim_for_a_piece_and_nothing_is_proposed_without_a_rule(): void
    {
        $claim = $this->claim(0, ['form_key' => $key = (string) Str::uuid(), 'worth_paisa' => 120000, 'age_months' => 5]);
        $this->assertSame([1, 'open', null, (string) $this->rasheda->getKey()], [$claim->no, $claim->state, $claim->proposed_paisa, (string) $claim->party_id]);
        $this->assertTrue($claim->is($this->claim(0, ['form_key' => $key])));
        $this->refused('there', fn () => $this->claim());
        $this->assertSame(2, $this->claim(1)->no);
        $this->refused('seen_on', fn () => $this->claim(2, ['seen_on' => '2026-12-22']));
        $this->refused('piece', fn () => Claims::open($this->laundry, ['form_key' => (string) Str::uuid(), 'line_id' => (string) $this->order->lines[0]->getKey(), 'kind' => 'other', 'seen_on' => '2026-12-23'], $this->laundryUserId));

        // Clothes by weight: one for the line.
        $kilo = $this->laundryOrder([$this->kilos('2.5', 3)]);
        $line = ['piece_id' => null, 'line_id' => (string) $kilo->lines[0]->getKey()];
        $this->assertNull($this->claim(0, $line)->piece_id);
        $this->refused('there', fn () => $this->claim(0, $line));
        $this->assertStringContainsString('পাওয়া যাচ্ছে না', AuditLog::query()->where('event', 'service.laundry.claim.opened')->orderBy('id')->first()->summary);
    }

    public function test_the_rule_of_the_laundry_proposes_the_lower_sum(): void
    {
        ClaimRules::save($this->laundry, 10, [['months' => 24, 'percent' => 40], ['months' => 6, 'percent' => 80]]);
        $this->assertSame(['paisa' => 30000, 'how' => 'times'], ClaimRules::propose($this->laundry, 3000, 120000, 5));
        $this->assertSame(['paisa' => 16000, 'how' => 'age'], ClaimRules::propose($this->laundry, 3000, 40000, 24));
        $this->assertSame(['paisa' => 20000, 'how' => 'times'], ClaimRules::propose($this->laundry, 3000, 20000, 25));
        ClaimRules::save($this->laundry, null, [['months' => 6, 'percent' => 80]]);
        $this->assertNull(ClaimRules::propose($this->laundry, 3000, 20000, 7));
        $this->assertSame([16000, 'age'], [($c = $this->claim(0, ['worth_paisa' => 20000, 'age_months' => 6]))->proposed_paisa, $c->proposed_how]);
    }

    public function test_paid_in_parts_and_a_part_taken_back_from_the_voucher(): void
    {
        $claim = $this->claim();
        $this->refused('state', fn () => Claims::pay($claim, $this->cash('100'), $this->laundryUserId));
        $this->refused('nothing', fn () => Claims::agree($claim, 0, false, $this->laundryUserId));
        Claims::agree($claim, 80000, false, $this->laundryUserId);
        $this->assertSame([LaundryClaim::AGREED, $this->laundryUserId], [$claim->state, (string) $claim->decided_by]);
        $this->refused('too_much', fn () => Claims::pay($claim, $this->cash('801'), $this->laundryUserId));

        $one = Claims::pay($claim, $form = $this->cash('300'), $this->laundryUserId);
        $this->assertTrue($one->is(Claims::pay($claim, $form, $this->laundryUserId)));
        $this->assertSame([30000, -30000, 'agreed', 0], [$this->laundryBalance('5991'), $this->laundryBalance('1010') ?: $this->laundryBalance('1011'), $claim->fresh()->state, $this->owes()]);
        $this->assertStringStartsWith('LM-', $one->voucher->number);
        $this->refused('paid', fn () => Claims::agree($claim, 100, false, $this->laundryUserId));
        $this->refused('paid', fn () => Claims::refuse($claim, 'আগেই ছেঁড়া ছিল', $this->laundryUserId));
        Claims::pay($claim, $this->cash(), $this->laundryUserId);
        $this->assertSame([80000, 'settled'], [$this->laundryBalance('5991'), $claim->fresh()->state]);
        $this->assertNotNull($claim->fresh()->closed_at);

        Vouchers::reverse($one->voucher, 'ভুল করে লেখা হয়েছিল', $this->laundryUserId);
        $claim = $claim->fresh();
        $this->assertSame([50000, 'agreed', 30000, null], [$this->laundryBalance('5991'), $claim->state, $claim->left(), $claim->closed_at]);
    }

    public function test_on_the_account_it_pays_the_bill_or_the_next_one(): void
    {
        $bill = Bills::create($this->order, [], $this->laundryUserId);
        $claim = Claims::agree($this->claim(), 34000, false, $this->laundryUserId);
        $payment = Claims::pay($claim, $this->cash('40', 30000), $this->laundryUserId);
        $this->assertSame([34000, -6000, 'settled'], [$this->laundryBalance('5991'), $this->owes(), $claim->fresh()->state]);
        $this->assertSame([(string) $bill->voucher_id, 24000], [$payment->voucher->metaValue('allocations')[0]['voucher_id'], $payment->voucher->metaValue('allocations')[0]['amount_paisa']]);
        $this->assertSame([0, 6000], [Bills::figures($this->order->fresh())['due'], Bills::credit($this->laundry, (string) $this->rasheda->getKey())]);
        $next = $this->laundryOrder();
        Bills::create($next, [], $this->laundryUserId);
        $this->assertSame([18000, 18000], [Bills::figures($next->fresh())['due'], $this->owes()]);
    }

    public function test_washing_is_let_off_before_the_bill(): void
    {
        $claim = Claims::agree($this->claim(), 0, true, $this->laundryUserId);
        $this->assertSame(['settled', 'bill', 3000, 0], [$claim->state, $claim->letoff_how, $claim->letoff_paisa, $claim->toPay()]);
        $f = Bills::figures($this->order->fresh());
        $this->assertSame([21000, 3000, 21000], [$f['total'], $f['letoff'], $f['due']]);
        // Put right while nothing is paid and nothing is billed.
        Claims::agree($claim, 50000, false, $this->laundryUserId);
        $this->assertSame([24000, null], [Bills::figures($this->order->fresh())['total'], $claim->fresh()->letoff_how]);
        Claims::agree($claim, 50000, true, $this->laundryUserId);

        $bill = Bills::create($this->order, [], $this->laundryUserId);
        $this->assertSame([21000, 3000, 6000], [$bill->total_paisa, $bill->lines[0]->letoff_paisa, $bill->lines[0]->net_paisa]);
        $this->refused('letoff_billed', fn () => Claims::agree($claim, 50000, false, $this->laundryUserId));
        $this->assertSame(3000, $claim->fresh()->letoff_paisa);

        // Everything let off: there is nothing to bill, and nothing in the way of handing over the rest.
        $small = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron)]);
        Claims::agree($this->claim(0, [], $small), 0, true, $this->laundryUserId);
        $this->assertSame([0, 0, true], [($f = Bills::figures($small->fresh()))['total'], $f['due'], $f['billed']]);
        $this->assertNull(Bills::take($small, [], $this->laundryUserId));
    }

    public function test_washing_is_let_off_after_the_bill_by_a_return(): void
    {
        $bill = Bills::create($this->order, [], $this->laundryUserId);
        $claim = Claims::agree($this->claim(), 10000, true, $this->laundryUserId);
        $this->assertSame(['return', 3000, 10000], [$claim->letoff_how, $claim->letoff_paisa, $claim->toPay()]);
        $this->assertSame([21000, 21000], [$this->owes(), Bills::figures($this->order->fresh())['due']]);

        SalesService::reverseReturn($claim->letoffVoucher, 'ভুল করে বাদ দেওয়া হয়েছিল', $this->laundryUserId);
        $this->assertSame([null, 0, 24000], [$claim->fresh()->letoff_how, $claim->fresh()->letoff_paisa, $this->owes()]);
        $this->assertSame(24000, $bill->total_paisa);
    }

    public function test_washing_without_an_account_or_by_weight_is_paid_with_the_rest(): void
    {
        $order = $this->laundryOrder([$this->kilos('2.5', 2)], ['party_id' => null, 'name' => 'করিম']);
        Bills::create($order, [['account_id' => $this->laundryCash, 'amount' => '200']], $this->laundryUserId);
        $claim = Claims::agree($this->claim(1, ['kind' => 'shrunk'], $order), 50000, true, $this->laundryUserId);
        $this->assertSame(['claim', 10000, 60000], [$claim->letoff_how, $claim->letoff_paisa, $claim->toPay()]);
        $this->refused('credit_party', fn () => Claims::pay($claim, $this->cash(null, 1000), $this->laundryUserId));
        Claims::pay($claim, $this->cash(), $this->laundryUserId);
        $this->assertSame([60000, 'settled'], [$this->laundryBalance('5991'), $claim->fresh()->state]);
    }

    public function test_found_again_with_or_without_the_money_back(): void
    {
        Bills::create($this->order, [], $this->laundryUserId);
        $claim = Claims::agree($this->claim(), 10000, true, $this->laundryUserId);
        Claims::pay($claim, $this->cash(), $this->laundryUserId);
        Claims::found($claim, true, $this->laundryUserId);
        $this->assertSame(['found', 0, 24000], [$claim->fresh()->state, $this->laundryBalance('5991'), $this->owes()]);

        // It is lost sight of once more: the old one is closed, so there may be a new one.
        $second = Claims::agree($this->claim(), 5000, false, $this->laundryUserId);
        Claims::pay($second, $this->cash(), $this->laundryUserId);
        Claims::found($second, false, $this->laundryUserId);
        $this->assertSame(['found', 5000], [$second->fresh()->state, $this->laundryBalance('5991')]);
        $this->refused('state', fn () => Claims::pay($second, $this->cash('1'), $this->laundryUserId));
        Claims::reopen($second, $this->laundryUserId);
        $this->assertSame('settled', $second->fresh()->state);
        $this->refused('there', fn () => Claims::reopen($claim, $this->laundryUserId));
    }

    public function test_refused_with_a_reason_and_open_again(): void
    {
        $claim = Claims::agree($this->claim(), 0, true, $this->laundryUserId);
        $this->refused('state', fn () => Claims::refuse($claim, 'আগেই ছেঁড়া ছিল', $this->laundryUserId));
        Claims::agree($claim, 100, true, $this->laundryUserId);
        Claims::refuse($claim, 'আগেই ছেঁড়া ছিল', $this->laundryUserId);
        $this->assertSame(['refused', 0, 24000], [$claim->fresh()->state, $claim->fresh()->letoff_paisa, Bills::figures($this->order->fresh())['total']]);
        Claims::reopen($claim, $this->laundryUserId);
        $this->assertSame(['open', null], [$claim->fresh()->state, $claim->fresh()->reason]);
    }

    public function test_the_month(): void
    {
        Bills::create($this->order, [], $this->laundryUserId);
        Claims::pay(Claims::agree($this->claim(), 12000, false, $this->laundryUserId), $this->cash(), $this->laundryUserId);
        $this->claim(1);
        $this->claim(3, ['kind' => 'colour']);
        $r = ClaimReport::of($this->laundry, '2026-12');
        $this->assertSame([3, 12000, 24000, 0], [$r['count'], $r['cost'], $r['income'], $r['washing']]);
        $this->assertSame(['garment' => 'শার্ট', 'kind' => 'missing', 'n' => 2, 'agreed' => 12000, 'closed' => 1], $r['rows'][0]);
        $this->assertSame(0, ClaimReport::of($this->laundry, '2026-11')['count']);
    }

    public function test_the_tables_go_with_rows_in_them(): void
    {
        Bills::create($this->order, [], $this->laundryUserId);
        Claims::pay(Claims::agree($this->claim(), 1000, false, $this->laundryUserId), $this->cash(), $this->laundryUserId);

        foreach (['LaundrySms/Database/Migrations/2027_01_01_104200_create_laundry_sms_tables', 'LaundryClaims/Database/Migrations/2027_01_01_104100_create_laundry_claim_tables', 'LaundryBills/Database/Migrations/2027_01_01_104000_create_laundry_bill_tables'] as $file) {
            (require app_path('Modules/'.$file.'.php'))->down();
        }

        $this->assertFalse(Schema::hasTable('laundry_claims') || Schema::hasTable('laundry_bills') || Schema::hasTable('laundry_messages'));
    }
}
