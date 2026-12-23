<?php

namespace App\Modules\ServiceBills\Tests;

use App\Models\User;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillLine;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBills\Support\BillException;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.09 What a job comes to, and what is written on its bill. Added by hand (batch 23). */
class BillTest extends TestCase
{
    use BillTestSetup;
    use RefreshDatabase;

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
        } catch (BillException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('service_bill.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function take(ServiceBill $bill, int $taka, string $method = 'cash', ?string $key = null): ServiceBillPayment
    {
        return Bills::take($bill, $method, $taka * 100, null, $key ?? (string) Str::uuid(), (string) $this->cool->business->owner_id);
    }

    public function test_a_fixed_price_with_extra_parts_and_the_fee_of_the_buyer(): void
    {
        $b = $this->started(['quantity' => '2'], ['buyer_fee_paisa' => 2000]);
        $this->quote($b, [['labour', 'গ্যাস ভরা', '1', 700], ['part', 'তামার পাইপ', '1.5', 333]]);
        $this->quote($b, [['part', 'চায়নি', '1', 999]], ServiceQuote::REFUSED);
        $this->assertSame(100000 + 70000 + 49950 + 2000, Bills::preview($b)['total_paisa']);
        $this->assertSame(0, ServiceBill::query()->count());

        $bill = $this->done($b);
        $this->assertSame('SI-26-000001', $bill->number);
        $this->assertSame([170000, 49950, 0, 0, 2000, 221950, 'due', 221950], [$bill->labour_paisa, $bill->parts_paisa, $bill->visit_paisa, $bill->cancel_paisa, $bill->service_fee_paisa, $bill->total_paisa, $bill->state, $bill->left()]);
        $this->assertSame(['work', 'labour', 'part', 'fee'], $bill->lines->pluck('kind')->all());
        $this->assertSame([100000, 70000, 49950, 2000], $bill->lines->pluck('amount_paisa')->all());
        $this->assertSame('সেবা test-ac-wash, ১ টন', $bill->lines[0]->label());
        $this->assertSame('১.৫ টি', $bill->lines[2]->qtyLabel());
        // Again: the same one.
        $this->assertTrue($bill->is(Bills::make($b)));
        $this->assertSame(1, ServiceBill::query()->count());
        $this->assertStringContainsString('৳২,২১৯.৫০', $this->news($this->buyer, 'service.for_buyer')[0]);
        $this->assertSame(1, $b->steps()->where('action', 'billed')->count());
    }

    public function test_hours_at_the_locked_price_and_numbers_in_a_row(): void
    {
        $item = $this->serviceItem('test-electric', ServiceItem::HOURLY, [['প্রতি ঘণ্টা', 'Per hour']]);
        $p = $this->provider([[$item, [300]]], ['name' => 'ঘণ্টায় কাজ']);
        $this->item = $item;
        $b = $this->started(['quantity' => '3', 'provider' => $p->slug]);
        // The provider asks more now; this job keeps its price.
        DB::table('service_prices')->update(['price_paisa' => 99900]);
        $bill = $this->done($b);
        $this->assertSame([90000, '৩ ঘণ্টা'], [$bill->total_paisa, $bill->lines[0]->qtyLabel()]);
        $this->assertSame(['SI-26-000001', 'SI-26-000002'], [$bill->number, $this->done($this->started(['provider' => $p->slug, 'slot' => '16-18']))->number]);
        // A new year begins at one.
        $this->travelTo(now()->addDays(10));
        $this->assertSame('SI-27-000001', $this->done($this->started(['provider' => $p->slug, 'day' => '2027-01-12']))->number);
    }

    public function test_a_visit_alone_with_a_quote_and_left_out_when_the_terms_say_so(): void
    {
        $alone = $this->done($this->visited());
        $this->assertSame([20000, 20000, ['visit']], [$alone->visit_paisa, $alone->total_paisa, $alone->lines->pluck('kind')->all()]);
    }

    public function test_the_visit_comes_on_top_of_the_quote(): void
    {
        $b = $this->visited();
        $this->quote($b, [['labour', 'মেরামত', '1', 800]]);
        $this->assertSame([80000, 20000, 100000], [($bill = $this->done($b))->labour_paisa, $bill->visit_paisa, $bill->total_paisa]);
    }

    public function test_the_visit_is_left_out_when_the_buyer_said_yes_to_the_quote(): void
    {
        $b = $this->visited(200, ['visit_in_quote' => 1]);
        $this->assertSame(20000, Bills::preview($b)['total_paisa']);
        $this->quote($b, [['labour', 'মেরামত', '1', 800], ['part', 'ক্যাপাসিটর', '1', 350]]);
        $this->assertSame([80000, 35000, 0, 115000], [($bill = $this->done($b))->labour_paisa, $bill->parts_paisa, $bill->visit_paisa, $bill->total_paisa]);
    }

    public function test_a_free_visit_costs_nothing_and_no_fee_either(): void
    {
        $bill = $this->done($this->visited(0, ['buyer_fee_paisa' => 2000, 'job_fee_paisa' => 1000, 'commission_bp' => 1000]));
        $this->assertSame([0, 'paid', 0, 0], [$bill->total_paisa, $bill->state, $bill->service_fee_paisa, $bill->job_fee_paisa]);
        $this->assertNotNull($bill->paid_at);
        $this->assertSame(0, $bill->lines()->count());
        $this->refused('settled', fn () => $this->take($bill, 1));
    }

    public function test_commission_on_labour_or_on_everything_with_vat_and_the_fee_of_a_job(): void
    {
        CommissionSettings::fake(['vat_percent' => '15']);
        $b = $this->started([], ['commission_bp' => 750, 'buyer_fee_paisa' => 1500, 'job_fee_paisa' => 1000]);
        $this->quote($b, [['part', 'পাইপ', '1', 500]]);
        $bill = $this->done($b);
        $this->assertSame([750, 50000, 3750, 563, 1000, 1500], [$bill->commission_bp, $bill->commission_base_paisa, $bill->commission_paisa, $bill->vat_paisa, $bill->job_fee_paisa, $bill->service_fee_paisa]);
        $this->assertSame(['commission' => 3750, 'vat' => 563, 'service_fee' => 1500, 'job_fee' => 1000], $this->ledger());
        $this->assertSame(6813, $this->balance());

        $b = $this->started(['provider' => $this->cold->slug], ['commission_bp' => 750, 'commission_base' => 'all']);
        $this->quote($b, [['part', 'পাইপ', '1', 500]]);
        $this->assertSame([110000, 8250], [($bill = $this->done($b))->commission_base_paisa, $bill->commission_paisa]);
        $this->assertSame(8250 + 1238, $this->balance($this->cold));
    }

    public function test_money_in_parts_never_more_than_is_left_and_pressed_twice_counts_once(): void
    {
        $bill = $this->done($this->started());
        $first = $this->take($bill, 200, 'cash', $key = (string) Str::uuid());
        $this->assertTrue($first->is($this->take($bill, 200, 'cash', $key)));
        $this->assertSame(['part', 20000, 30000], [($bill->refresh())->state, $bill->paid_paisa, $bill->left()]);
        $this->assertStringContainsString('৳২০০', $this->news($this->buyer, 'service.for_buyer')[0]);
        $this->assertStringContainsString('ঠিক না হলে জানান', $this->news($this->buyer, 'service.for_buyer')[1]);
        $this->assertStringContainsString('বাকি ৳৩০০', $this->news($this->buyer, 'service.for_buyer')[1]);
        $this->refused('more', fn () => $this->take($bill, 301));
        $this->refused('amount', fn () => $this->take($bill, 0));
        $this->refused('method', fn () => $this->take($bill, 10, 'online'));
        $this->refused('again', fn () => $this->take($this->done($this->started(['slot' => '16-18'])), 100, 'cash', $key));

        $last = $this->take($bill, 300, 'bkash');
        $this->assertSame(['paid', 0], [($bill->refresh())->state, $bill->left()]);
        $this->assertNotNull($bill->paid_at);
        $this->assertSame(1, $bill->booking->steps()->where('action', 'bill_paid')->count());
        $this->refused('settled', fn () => $this->take($bill, 1));

        // Written by mistake: open again, and once only.
        Bills::undo($last, 'অন্য কাজের টাকা', (string) $this->cool->business->owner_id);
        Bills::undo($last->refresh(), 'আবার', null);
        $this->assertSame(['part', 20000, null], [($bill->refresh())->state, $bill->paid_paisa, $bill->paid_at]);
        $this->assertSame('অন্য কাজের টাকা', $last->refresh()->undone_why);
        $this->assertStringContainsString('৳৩০০', $this->news($this->buyer, 'service.for_buyer')[0]);
        // Nothing of the buyer in the log of the business.
        $log = DB::table('audit_logs')->where('business_id', $this->cool->business_id)->where('event', 'like', 'commerce.service.bill.%')->get();
        $this->assertEqualsCanonicalizing(['made', 'taken', 'made', 'taken', 'undone'], $log->pluck('event')->map(fn ($e) => Str::afterLast($e, '.'))->all());
        $this->assertStringNotContainsString('01755667788', $log->toJson());
        $this->assertStringNotContainsString('করিম', $log->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_letting_off_a_part_or_all_leaves_what_hisabdali_gets(): void
    {
        $bill = $this->done($this->started([], ['commission_bp' => 1000]));
        $by = (string) $this->cool->business->owner_id;
        Bills::letOff($bill, 10000, 'পুরোনো ক্রেতা', $by, 50000);
        // Pressed twice: the page said ৳500 was left.
        $this->refused('moved', fn () => Bills::letOff($bill, 10000, 'পুরোনো ক্রেতা', $by, 50000));
        $this->refused('more', fn () => Bills::letOff($bill, 40001, 'পুরোনো ক্রেতা', $by));
        $this->assertSame(['part', 40000], [($bill->refresh())->state, $bill->left()]);
        $this->take($bill, 400);
        $this->assertSame(['paid', 10000, 40000, 5000], [($bill->refresh())->state, $bill->let_off_paisa, $bill->paid_paisa, $this->balance()]);

        $all = $this->done($this->started(['slot' => '16-18']));
        Bills::letOff($all, 50000, 'কাজ ঠিক হয়নি', $by);
        $this->assertSame(['let_off', 0], [($all->refresh())->state, $all->left()]);
        $this->assertSame(['৳৫০০.০০ আর দিতে হবে না', 'কুল কেয়ার ৳৫০০.০০ মাফ করেছেন। আর কিছু বাকি নেই।'], $this->news($this->buyer, 'service.for_buyer'));
    }

    public function test_a_late_cancel_is_a_bill_of_its_own_without_commission(): void
    {
        $b = $this->booking();
        $b->forceFill(['state' => 'cancelled', 'terms' => ['commission_bp' => 1000, 'buyer_fee_paisa' => 500, 'job_fee_paisa' => 100]])->save();
        $this->refused('amount', fn () => Bills::cancelled($b, 0));
        $bill = Bills::cancelled($b, 15000);
        $this->assertTrue($bill->is(Bills::cancelled($b, 99900)));
        $this->assertSame(['cancel', 15000, 15000, 0, 0], [$bill->kind, $bill->total_paisa, $bill->cancel_paisa, $bill->commission_paisa, $bill->service_fee_paisa]);
        $this->assertSame([], $this->ledger());
        $this->assertSame([$bill->id], Bills::owedBy((string) $this->buyer->getKey())->modelKeys());
        $this->assertCount(0, Bills::owedBy((string) User::factory()->create()->getKey()));
        $this->take($bill, 150);
        $this->assertCount(0, Bills::owedBy((string) $this->buyer->getKey()));
    }

    public function test_the_database_holds_the_sums_together(): void
    {
        $bill = $this->done($this->started());
        foreach ([['total_paisa' => 1], ['paid_paisa' => 50001], ['state' => 'gone'], ['let_off_paisa' => -1]] as $bad) {
            try {
                DB::transaction(fn () => DB::table('service_bills')->where('id', $bill->id)->update($bad));
                $this->fail('Taken: '.json_encode($bad));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_person_goes_and_the_bill_stays(): void
    {
        $bill = $this->done($this->started());
        Bills::forget((string) $this->buyer->getKey());
        $this->assertSame([null, 'due', 50000], [($bill->refresh())->user_id, $bill->state, $bill->left()]);
        $this->assertSame(1, ServiceBillLine::query()->count());
    }
}
