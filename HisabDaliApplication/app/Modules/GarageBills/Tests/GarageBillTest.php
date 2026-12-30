<?php

namespace App\Modules\GarageBills\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageBills\Support\GarageItems;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.03 The bill of a job card and its money. Added by hand (batch 47). */
class GarageBillTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    public function test_the_bill_is_one_sale_and_the_parts_leave_the_stock(): void
    {
        $job = $this->job();
        $this->labour($job, 300);
        $this->part($job);
        $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'ক্লাচ তার', 'qty' => '1', 'cost_paisa' => 15000, 'price_paisa' => 25000]]);
        $this->assertSame(10, $this->inStock());
        $job = $this->ready($job);
        $bill = $this->bill($job, ['amount' => '1000']);

        $this->assertSame(8, $this->inStock());
        $this->assertSame([1250, 1000, 250], $this->sums($job));
        $this->assertSame(-30000, $this->balance('4010', (string) $job->getKey()), 'labour is income of services');
        $this->assertSame(-95000, $this->balance('4020', (string) $job->getKey()), 'parts of the shop and from outside are sold goods');
        $this->assertSame(40000, $this->balance('5010', (string) $job->getKey()));
        $this->assertSame(15000, $this->balance('5944', (string) $job->getKey()));
        $this->assertSame(['ব্রেক ঠিক করা', 'ব্রেক শু', 'ক্লাচ তার (বাইরে থেকে)'], SalesBook::lines($bill->voucher, 'item')->pluck('description')->all());
        $this->assertSame([30000, 70000, 25000], $bill->lines->pluck('net_paisa')->all());
        $this->assertSame(['labour', 'part', 'outside'], $bill->lines->pluck('kind')->all());
        $this->assertSame(GarageJob::READY, $job->refresh()->step, 'the vehicle is handed back by an own press');
        $this->refused('billed', fn () => $this->bill($job));
    }

    public function test_the_same_form_makes_one_bill_and_one_payment(): void
    {
        $job = $this->readyJob();
        $key = (string) Str::uuid();
        $one = $this->bill($job, ['form_key' => $key, 'amount' => '400', 'deliver' => true, 'taken_by' => 'ভাই']);
        $two = $this->bill($job, ['form_key' => $key, 'amount' => '400', 'deliver' => true]);
        $this->assertTrue($one->is($two));
        $this->assertSame([1000, 400, 600], $this->sums($job));
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'collection')->count());
        $this->assertSame([GarageJob::DELIVERED, 'ভাই'], [$job->refresh()->step, $job->taken_by]);

        $pay = (string) Str::uuid();
        JobMoney::take($job, ['form_key' => $pay, 'amount' => '600'], $this->by);
        JobMoney::take($job, ['form_key' => $pay, 'amount' => '600'], $this->by);
        $this->assertSame([1000, 1000, 0], $this->sums($job));
        $this->refused('over_left', fn () => JobMoney::take($job, ['form_key' => (string) Str::uuid(), 'amount' => '1'], $this->by));
    }

    public function test_discounts_reach_the_lines_to_the_paisa(): void
    {
        $job = $this->job();
        $a = $this->labour($job, 333, 'ইঞ্জিন টিউনিং');
        $b = $this->labour($job, 100, 'চেইন ঠিক করা');
        $this->part($job, '1');
        $bill = $this->bill($this->ready($job), ['lines' => [(string) $a->getKey() => ['discount_type' => 'amount', 'discount_value' => '33']], 'discount_type' => 'percent', 'discount_value' => '7.5']);
        // 300 + 100 + 350 = 750, less 7.5 percent.
        $this->assertSame(69375, (int) $bill->voucher->total_paisa);
        $this->assertSame(69375, (int) $bill->lines->sum('net_paisa'));
        $this->assertSame(27750, $bill->lines->firstWhere('job_line_id', $a->getKey())->net_paisa);
        $this->assertSame(9250, $bill->lines->firstWhere('job_line_id', $b->getKey())->net_paisa);
    }

    public function test_free_lines_cost_nothing_and_still_leave_the_stock(): void
    {
        $job = $this->readyJob();
        $bill = $this->bill($job, ['lines' => Lines::of($job)->mapWithKeys(fn ($l) => [(string) $l->getKey() => ['free' => true]])->all(), 'deliver' => true]);
        $this->assertSame([0, 0, 0], $this->sums($job));
        $this->assertSame(8, $this->inStock());
        $this->assertSame([true, true], $bill->lines->pluck('free')->all());
        $this->assertSame(40000, $this->balance('5010', (string) $job->getKey()), 'the parts are a cost of the job');

        $labour = $this->job();
        $line = $this->labour($labour, 200);
        $bill = $this->bill($this->ready($labour), ['lines' => [(string) $line->getKey() => ['free' => true]]]);
        $this->assertNull($bill->voucher_id, 'nothing to pay, nothing out of the stock: no sale');
        JobMoney::undo($bill, 'ভুল হয়েছে', $this->by);
        $this->assertFalse($bill->refresh()->stands());
    }

    public function test_what_is_not_there_yet_is_asked_for(): void
    {
        $job = $this->job();
        $this->labour($job, 300);
        $this->refused('not_ready', fn () => $this->bill($job));
        $line = Lines::add($job, ['kind' => 'outside', 'name' => 'লুকিং গ্লাস', 'qty' => '1'], $this->by);
        $job = $this->ready($job);
        $this->assertSame(1, JobMoney::draft($job)['missing']);
        $this->refused('rate', fn () => $this->bill($job));
        // Now it is more than he agreed to.
        $prices = ['lines' => [(string) $line->getKey() => ['rate_paisa' => 40000]]];
        $this->refused('ask_yes', fn () => $this->bill($job, $prices));
        $this->bill($job, $prices + ['yes_how' => 'phone', 'yes_by' => 'ছেলে']);
        $this->assertSame([700, 0, 700], $this->sums($job));
        $this->assertSame([30000, 70000], $job->consents()->pluck('agreed_paisa')->map(fn ($p) => (int) $p)->all());
    }

    public function test_not_enough_in_the_stock_is_the_answer_of_a_sale(): void
    {
        $job = $this->job();
        $this->part($job, '11');
        $job = $this->ready($job);

        try {
            $this->bill($job);
            $this->fail('Sold what is not there.');
        } catch (StockException|SalesException|VoucherException) {
            $this->assertSame(10, $this->inStock());
            $this->assertSame(0, GarageBill::query()->count());
        }
    }

    public function test_an_advance_waits_and_is_set_against_the_bill(): void
    {
        $job = $this->readyJob();
        $this->take($job, '300');
        $this->take($job, '200');
        $this->assertSame([1000, 500, 500], $this->sums($job));
        $this->assertSame(-50000, $this->balance('1100'), 'an advance is no income');
        $this->bill($job, ['amount' => '100']);
        $this->assertSame([1000, 600, 400], $this->sums($job));
        $this->assertSame(40000, $this->balance('1100'));
        $this->assertSame(40000, SalesBook::openOn(JobMoney::standing($job)->voucher));
    }

    public function test_an_advance_that_is_over_goes_back_stays_or_is_kept(): void
    {
        $back = $this->readyJob();
        $this->take($back, '1500');
        $this->bill($back, ['rest' => 'back']);
        $this->assertSame([1000, 1000, 0], $this->sums($back));
        $this->assertSame(0, $this->balance('1100'));

        $stays = $this->readyJob();
        $this->take($stays, '1500');
        $this->bill($stays, ['rest' => 'later']);
        $this->assertSame(50000, JobMoney::figures($stays)['over']);
        $this->refused('back_over', fn () => JobMoney::giveBack($stays, 50001, null, $this->by));
        JobMoney::giveBack($stays, 50000, null, $this->by);
        $this->refused('nothing_left', fn () => JobMoney::giveBack($stays, 100, null, $this->by));

        // Before any bill too: what he paid in may go back, or be kept by an own press.
        $kept = $this->job();
        $this->take($kept, '200');
        JobMoney::giveBack($kept, 15000, null, $this->by);
        JobMoney::keep($kept, 5000, $this->by);
        $this->assertSame(0, JobMoney::figures($kept)['free']);
        $this->assertSame(-5000, $this->balance('4090'));
        $this->assertSame(0, $this->balance('1100'));
        // The paper of what went back is undone on another page: the money stands for him again.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'income')->firstOrFail(), 'ভুল হয়েছে', $this->by);
        $this->assertSame(5000, JobMoney::figures($kept)['free']);
        $this->expectException(VoucherException::class);
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'collection')->where('party_id', $kept->party_id)->where('total_paisa', 20000)->firstOrFail(), 'ভুল হয়েছে', $this->by);
    }

    public function test_a_bill_is_taken_back_from_its_page_and_from_the_page_of_the_sale(): void
    {
        $job = $this->readyJob();
        $bill = $this->bill($job, ['amount' => '1000', 'deliver' => true]);
        $this->refused('reason', fn () => JobMoney::undo($bill, ' x ', $this->by));
        JobMoney::undo($bill, 'দাম ভুল ছিল', $this->by);
        $this->assertSame([GarageJob::READY, 10], [$job->refresh()->step, $this->inStock()]);
        $this->assertSame(100000, JobMoney::figures($job)['free'], 'the money stays for the job');
        $this->refused('reversed', fn () => JobMoney::undo($bill, 'দাম ভুল ছিল', $this->by));

        $again = $this->bill($job, ['deliver' => true]);
        $this->assertSame([1000, 1000, 0], $this->sums($job));
        SalesService::reverseSale($again->voucher, 'বিক্রি বাতিল', $this->by);
        $this->assertFalse($again->refresh()->stands());
        $this->assertSame([GarageJob::READY, 10], [$job->refresh()->step, $this->inStock()]);
        $this->assertSame(0, $this->balance('4010'));
        $this->assertSame(0, $this->balance('5010'));
    }

    public function test_a_part_that_comes_back_lowers_the_bill(): void
    {
        $job = $this->readyJob();
        $bill = $this->bill($job, ['deliver' => true]);
        $line = SalesBook::lines($bill->voucher, 'item')->firstWhere('item_id', $this->shoe->getKey());
        SalesService::createReturn($this->garage, $bill->voucher, ['voucher_date' => '2026-12-26', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => '1', 'stock_location_id' => (string) $line->stock_location_id]]], $this->by);
        $this->assertSame([650, 0, 650], $this->sums($job));
        $this->assertSame(9, $this->inStock());
        $this->assertSame(70000, GarageBillLine::query()->where('kind', 'part')->value('net_paisa'), 'the commission is counted from the bill as it was');
        $this->expectException(SalesException::class);
        JobMoney::undo($bill, 'ভুল হয়েছে', $this->by);
    }

    public function test_other_garages_and_the_log(): void
    {
        $job = $this->readyJob();
        $this->bill($job, ['amount' => '1000']);
        $row = AuditLog::query()->where('event', 'service.garage.bill.made')->firstOrFail();
        $this->assertStringNotContainsString('রহিম', json_encode($row->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertCount(2, GarageItems::ids($this->garage->refresh()) + ['outside' => 'x']);

        $this->signInOwner('garage');
        $this->assertSame(0, GarageBill::query()->count());
        $this->get(route('panel.garage_bills.show', GarageBill::query()->withoutGlobalScope('business')->firstOrFail()))->assertNotFound();
        $this->post(route('panel.garage_bills.take', $job), ['form_key' => (string) Str::uuid(), 'paid' => '1'])->assertNotFound();
    }

    public function test_vat_is_on_the_bill_and_not_in_what_a_line_came_to(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->garage->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $vat = fn (bool $inside) => $this->garage->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->garage->fresh()->settings])->save();

        foreach ([[false, 115000, 30000], [true, 100000, 26087]] as [$inside, $total, $labour]) {
            $vat($inside);
            $job = $this->readyJob();
            $this->assertSame($total, JobMoney::draft($job)['total']);
            $bill = $this->bill($job);
            $this->assertSame([$total, $labour], [(int) $bill->voucher->total_paisa, $bill->lines->firstWhere('kind', 'labour')->net_paisa]);
        }
    }

    public function test_the_job_is_locked_before_its_papers_and_the_books(): void
    {
        $job = $this->readyJob();
        $paid = $this->take($job, '100');
        $order = function (\Closure $do): array {
            $seen = [];
            DB::listen(function ($q) use (&$seen) {
                preg_match('/from "(garage_jobs|vouchers|businesses)".* for (no key )?update/', $q->sql, $m) === 1 && ! in_array($m[1], $seen, true) && $seen[] = $m[1];
            });
            $do();
            [$out, $seen] = [$seen, ['garage_jobs', 'vouchers', 'businesses']];

            return $out;
        };
        $this->assertSame(['garage_jobs', 'businesses'], array_values(array_diff($order(fn () => $this->bill($job)), ['vouchers'])));
        $bill = JobMoney::standing($job);
        $this->assertSame(['garage_jobs', 'vouchers', 'businesses'], $order(fn () => SalesService::reverseSale($bill->voucher, 'বিক্রি বাতিল হলো', $this->by)));
        $this->assertSame(['garage_jobs', 'vouchers', 'businesses'], $order(fn () => Vouchers::reverse($paid, 'টাকা নেওয়া হয়নি', $this->by)));
        $this->assertSame(0, JobMoney::figures($job)['paid']);
    }

    private function take(GarageJob $job, string $taka): Voucher
    {
        return JobMoney::take($job, ['form_key' => (string) Str::uuid(), 'amount' => $taka], $this->by);
    }
}
