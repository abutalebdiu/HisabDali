<?php

namespace App\Modules\GatewayRecon\Tests;

use App\Models\AuditLog;
use App\Modules\GatewayRecon\Models\GatewayStatement;
use App\Modules\GatewayRecon\Models\GatewayStatementLine as Line;
use App\Modules\GatewayRecon\Support\GatewayStatements;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\OnlinePayments\Tests\OnlinePaymentTestSetup;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** M18.06 The company's list against ours, both ways. Added by hand (batch 16). */
class GatewayStatementTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    /** @param list<list<string>> $rows */
    private function csv(array $rows, string $name = 'trx.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "\xEF\xBB\xBF".implode("\r\n", array_map(fn ($r) => implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $r)), $rows)));
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    /** @param list<list<string>> $rows @param array<string, mixed> $over */
    private function put2(array $rows, array $over = [])
    {
        return $this->post(route('admin.gateway_statements.store'), $over + ['gateway' => 'test', 'from_on' => $this->today(), 'to_on' => $this->today(), 'file' => $this->csv($rows)]);
    }

    /** @return array{0: OnlinePayment, 1: SellerOrder} ৳110 a kilo and ৳50 */
    private function paid(int $kg): array
    {
        $order = $this->paidOrder($kg);

        return [$this->last(), $order];
    }

    public function test_theirs_against_ours(): void
    {
        $this->gateway('test', ['fee_bp' => 150]);
        [$a] = $this->paid(5);
        [$b] = $this->paid(2);
        [$c, $lost] = $this->paid(1);
        [$d] = $this->paid(3);
        SellerOrders::cancel($this->business, $lost, 'আর লাগবে না', null, 'buyer');
        $refund = Refunds::done(PaymentRefund::query()->sole(), 'RFUND-9', $this->today(), null);
        $day = now('Asia/Dhaka')->format('d/m/Y h:i A');

        $this->asAdmin(['finance']);
        $this->get(route('admin.gateway_statements.index'))->assertOk()->assertSee(__('gateway_statement.empty'));
        $this->put2([
            ['bKash merchant report', '', '', '', '', ''],
            ['Date Time', 'Trx ID', 'Transaction Amount', 'Charge', 'Transaction Type', 'Status'],
            [$day, $a->txn_id, '600.00', '9.00', 'Payment', 'Completed'],
            // ৳20 less than ours.
            [$day, $b->txn_id, 'BDT 250.00', '4.05', 'Payment', 'Completed'],
            [$day, $c->txn_id, '160.00', '2.40', 'Payment', 'Completed'],
            [$day, 'RFUND-9', '160.00', '', 'Refund', 'Completed'],
            [$day, $a->txn_id, '600.00', '9.00', 'Payment', 'Completed'],
            [$day, 'NOBODY1', '১,০০০.০০', '15.00', 'Payment', 'Completed'],
            [$day, 'GONE22', '500.00', '', 'Payment', 'Failed'],
            [$day, 'BAD33', 'abc', '', 'Payment', 'Completed'],
            ['Total', '', '2,770.00', '', '', ''],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $row = GatewayStatement::query()->sole();
        $this->assertSame(['ok', 'amount', 'ok', 'ok', 'twice', 'unknown'], $row->lines()->pluck('result')->all());
        $this->assertSame([[60000, 60000], [25000, 27000], [16000, 16000], [-16000, -16000], [60000, 60000], [100000, null]], $row->lines()->get()->map(fn (Line $l) => [$l->amount_paisa, $l->ours_paisa])->all());
        $this->assertSame($this->today(), $row->lines()->first()->happened_on->toDateString());
        $this->assertSame([1, 'amount'], [count($row->left_out), $row->left_out[0]['why']]);
        // ৳380 of ours is not in their list.
        $this->assertSame([[$d->number, 38000]], GatewayStatements::missing($row)->map(fn ($m) => [$m['number'], $m['paisa']])->all());
        $sums = GatewayStatements::sums($row);
        $this->assertSame([['n' => 4, 'paisa' => 161000], ['n' => 1, 'paisa' => -16000], ['n' => 1, 'paisa' => 100000]], [$sums['payments'], $sums['refunds'], $sums['other']]);
        // Fee 9.00 + 4.05 + 2.40 + 9.00 + 15.00; 1.5% of 600, 250, 160 and 600.
        $this->assertSame([3945, 2415, 3], [$sums['fee']['paisa'], $sums['fee_expected']['paisa'], $sums['problems']['n']]);
        $page = $this->get(route('admin.gateway_statements.show', $row->id))->assertOk()->assertSee('NOBODY1')->assertSee($d->number)->assertSee('BAD33')->assertDontSee('RFUND-9');
        $page->assertSee(__('gateway_statement.results.twice'));
        $this->get(route('admin.gateway_statements.show', [$row->id, 'show' => 'all']))->assertOk()->assertSee('RFUND-9');

        // Nothing was changed in the payments themselves.
        $this->assertSame([OnlinePayment::PAID, 27000], [$b->refresh()->state, $b->received_paisa]);

        // Finished only when every difference has a reason.
        $close = route('admin.gateway_statements.close', $row->id);
        $this->post($close, ['note' => 'সব দেখা হয়েছে'])->assertSessionHas('error', __('gateway_statement.errors.open_lines'));
        foreach ($row->lines()->where('result', '!=', 'ok')->get() as $line) {
            $this->post(route('admin.gateway_statements.note', [$row->id, $line->id]), ['note' => 'কোম্পানিকে জানানো হয়েছে'])->assertSessionHas('success');
        }
        $this->post($close, ['note' => ''])->assertSessionHas('error', __('gateway_statement.errors.note'));
        $this->post($close, ['note' => 'বাকিটা কালকের তালিকায় আসবে'])->assertSessionHas('success');
        $row->refresh();
        $this->assertSame([GatewayStatement::CLOSED, 1], [$row->state, $row->sheet['missing']['n']]);
        $this->post(route('admin.gateway_statements.look', $row->id))->assertSessionHas('error');
        $this->delete(route('admin.gateway_statements.destroy', $row->id), ['note' => 'ভুল ফাইল'])->assertSessionHas('error');
        $this->get(route('admin.gateway_statements.show', $row->id))->assertOk()->assertSee('বাকিটা কালকের তালিকায় আসবে');
        $this->assertSame(PaymentRefund::DONE, $refund->refresh()->state);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->whereIn('event', ['platform.gateway_statement.made', 'platform.gateway_statement.closed'])->count());
    }

    public function test_one_that_was_not_written_as_paid_and_one_put_right_meanwhile(): void
    {
        [$a, $order] = $this->paid(5);
        SellerOrders::cancel($this->business, $order, 'আর লাগবে না', null, 'buyer');
        $refund = PaymentRefund::query()->sole();
        $this->visitor();
        $waiting = $this->waiting(1);
        $this->asAdmin();
        // The refund carries the payment's own number; the second payment is still open with us.
        $this->put2([['Transaction ID', 'Amount'], [$a->txn_id, '600'], [$a->txn_id, '-600'], [$waiting->number, '160']])->assertSessionHasNoErrors();
        $row = GatewayStatement::query()->sole();
        $this->assertSame([['payment', 'ok'], ['refund', 'state'], ['payment', 'state']], $row->lines()->get()->map(fn (Line $l) => [$l->kind, $l->result])->all());
        Refunds::done($refund, 'HAND-১', $this->today(), null);
        $this->visitor();
        $this->pays($waiting);
        $this->asAdmin();
        $this->post(route('admin.gateway_statements.look', $row->id))->assertSessionHas('success');
        $this->assertSame(['ok', 'ok', 'ok'], $row->lines()->pluck('result')->all());
        $this->get(route('admin.gateway_statements.show', $row->id))->assertOk()->assertSee(__('gateway_statement.all_ok'));
        $this->post(route('admin.gateway_statements.close', $row->id), [])->assertSessionHas('success');
    }

    public function test_files_that_cannot_be_used(): void
    {
        [$a] = $this->paid(5);
        $this->asAdmin();
        $plain = [['Kobe', 'Ki', 'Koto'], ['x', $a->txn_id, '600']];
        $this->put2($plain)->assertSessionHasErrors('file');
        $this->put2([['Transaction ID', 'Amount']])->assertSessionHasErrors('file');
        $this->put2($plain, ['to_on' => now('Asia/Dhaka')->addDays(2)->toDateString()])->assertSessionHasErrors('to_on');
        $this->put2($plain, ['gateway' => 'paypal'])->assertSessionHasErrors('gateway');
        $this->put2($plain, ['file' => UploadedFile::fake()->create('trx.pdf', 10)])->assertSessionHasErrors('file');
        $this->put2($plain, ['columns' => ['txn' => 'দুই']])->assertSessionHasErrors('columns.txn');
        $this->assertSame(0, GatewayStatement::query()->count());
        // The person says which column holds what, in Bangla digits as well.
        $this->put2($plain, ['columns' => ['txn' => '২', 'amount' => '3']])->assertSessionHasNoErrors();
        $row = GatewayStatement::query()->sole();
        $this->assertContains('ok', $row->lines()->pluck('result')->all());
        // The same days again would count everything twice; the wrong file can be taken away.
        $this->put2($plain, ['columns' => ['txn' => '2', 'amount' => '3']])->assertSessionHasErrors('from_on');
        $this->delete(route('admin.gateway_statements.destroy', $row->id), ['note' => ''])->assertSessionHasErrors('note');
        $this->delete(route('admin.gateway_statements.destroy', $row->id), ['note' => 'ভুল ফাইল'])->assertSessionHas('success');
        $this->assertSame([0, 0], [GatewayStatement::query()->count(), Line::query()->count()]);
    }

    public function test_who_may_and_both_languages(): void
    {
        [$a] = $this->paid(5);
        $this->paid(1);
        $this->asAdmin(['operations']);
        $this->get(route('admin.gateway_statements.index'))->assertOk()->assertDontSee('name="file"', false);
        $this->put2([['Transaction ID', 'Amount'], [$a->txn_id, '600']])->assertForbidden();
        $this->asAdmin(['support']);
        $this->get(route('admin.gateway_statements.index'))->assertForbidden();
        $this->asAdmin();
        $this->put2([['Transaction ID', 'Amount', 'Date'], [$a->txn_id, '500', '2026-12-22'], ['ZZ1', '-5', '']])->assertSessionHasNoErrors();
        $row = GatewayStatement::query()->sole();
        foreach (['bn', 'en'] as $locale) {
            foreach ([route('admin.gateway_statements.index'), route('admin.gateway_statements.show', $row->id), route('admin.gateway_statements.show', [$row->id, 'show' => 'all'])] as $url) {
                $this->withSession(['locale' => $locale])->get($url)->assertOk()->assertDontSee('gateway_statement.')->assertDontSee('online_payment.');
            }
        }
        $flat = fn (string $l) => array_keys(\Illuminate\Support\Arr::dot((array) trans('gateway_statement', [], $l)));
        $this->assertSame([], array_merge(array_diff($flat('bn'), $flat('en')), array_diff($flat('en'), $flat('bn'))));
    }
}
