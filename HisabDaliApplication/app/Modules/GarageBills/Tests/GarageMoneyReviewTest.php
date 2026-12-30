<?php

namespace App\Modules\GarageBills\Tests;

use App\Models\Voucher;
use App\Modules\GarageBills\Support\GarageBillException;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Support\OutsideParts;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\GarageMechanics\Tests\MechanicSetup;
use App\Modules\GarageReports\Support\GarageBook;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.03, M84.04 The money of a garage from the first advance to nothing left, with odd sums. Added by hand (batch 47, review). */
class GarageMoneyReviewTest extends TestCase
{
    use MechanicSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    /** @return array<string, int> code => debits less credits in paisa, without zeros */
    private function books(): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->garage->getKey())->groupBy('a.code')->orderBy('a.code')->selectRaw('a.code, sum(l.debit - l.credit) as n')->pluck('n', 'code')->map(fn ($n) => (int) $n)->filter()->all();
    }

    private function vat(bool $inside): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->garage->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->garage->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->garage->fresh()->settings])->save();
    }

    private function take(GarageJob $job, string $taka): Voucher
    {
        return JobMoney::take($job, ['form_key' => (string) Str::uuid(), 'amount' => $taka], $this->by);
    }

    public function test_odd_sums_all_the_way_and_back_to_nothing(): void
    {
        $this->vat(false);
        $start = $this->books();
        $this->percent('12.5');
        [$a, $b, $c] = [$this->mechanic('ক', 'contract'), $this->mechanic('খ', 'contract'), $this->mechanic('গ')];
        $job = $this->job();
        $work = Lines::add($job, ['kind' => 'labour', 'name' => 'ইঞ্জিন', 'price_paisa' => 77777], $this->by);
        $free = Lines::add($job, ['kind' => 'labour', 'name' => 'ধোয়া', 'price_paisa' => 5000], $this->by);
        $part = $this->part($job, '3');
        Hands::put($work, [(string) $a->getKey() => 3, (string) $b->getKey() => 2, (string) $c->getKey() => 2], $this->by);
        Hands::lead($this->garage, (string) $job->getKey(), (string) $a->getKey(), $this->by);
        [$out] = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'ক্লাচ', 'qty' => '2', 'cost_paisa' => 150001, 'price_paisa' => 123456]], ['owed' => true, 'shop_name' => 'নমুনা দোকান'])->all();
        $this->take($job, '500.50');
        $this->ready($job);
        $bill = $this->bill($job, ['amount' => '1000', 'discount_type' => 'amount', 'discount_value' => '33.33', 'deliver' => true,
            'lines' => [(string) $free->getKey() => ['free' => true], (string) $work->getKey() => ['discount_type' => 'percent', 'discount_value' => '10']]]);

        // Labour 777.77 - 77.78 = 699.99; parts 1,050; outside 2,469.12; less 33.33 = 4,185.78; VAT 15 percent.
        $net = 69999 + 105000 + 246912 - 3333;
        $this->assertSame($net, (int) $bill->lines()->sum('net_paisa'));
        $total = (int) $bill->voucher->total_paisa;
        $this->assertEqualsWithDelta($net * 1.15, $total, 2);
        $this->assertSame($total - 150050, JobMoney::figures($job)['due']);
        $this->assertSame($total - 150050, $this->books()['1100'] ?? 0);
        $line = (int) $bill->lines()->where('job_line_id', $work->getKey())->value('net_paisa');
        $this->assertSame((int) round($line * 0.125), array_sum($this->commission($job)));

        $sums = GarageBook::sums($this->garage, '2026-12-01', '2026-12-31');
        $this->assertSame($net, $sums['labour'] + $sums['parts']);
        $this->assertSame($net - 60000 - 150001, $sums['left']);
        $this->assertSame($sums['left'] - array_sum($this->commission($job)), GarageBook::jobs($this->garage, '2026-12-01', '2026-12-31')[0]['left']);

        $this->take($job, '700');
        $last = $this->take($job, bcdiv((string) ($total - 220050), '100', 2));
        $this->assertSame(0, JobMoney::figures($job)['due']);
        try {
            $this->take($job, '0.01');
            $this->fail('more than all');
        } catch (GarageBillException $e) {
            $this->assertSame('over_left', $e->reason);
        }

        Vouchers::reverse($last, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame($total - 220050, JobMoney::figures($job)['due']);

        // Reckoned: the bill stays, from its page, from the sale and from the page of vouchers.
        $this->take($job, bcdiv((string) ($total - 220050), '100', 2));
        $run = $this->reckon($a);
        $sums = GarageBook::sums($this->garage, '2026-12-01', '2026-12-31');
        $this->assertSame([(int) $run->total_paisa, array_sum($this->commission($job)) - (int) $run->total_paisa], [$sums['pay'], $sums['counted']]);
        $this->assertSame((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->garage->getKey())->whereIn('a.account_type', ['income', 'expense'])->sum(DB::raw('l.credit - l.debit')), $sums['left']);
        foreach ([fn () => JobMoney::undo($bill, 'ভুল হয়েছে', $this->by), fn () => SalesService::reverseSale($bill->voucher->refresh(), 'ভুল হয়েছে', $this->by), fn () => Vouchers::reverse($bill->voucher->refresh(), 'ভুলে লেখা হয়েছিল', $this->by)] as $do) {
            try {
                $do();
                $this->fail('the bill went away under a reckoning');
            } catch (\Throwable $e) {
                $this->assertStringContainsString('ক', $e instanceof \PHPUnit\Framework\AssertionFailedError ? throw $e : (method_exists($e, 'userMessage') ? $e->userMessage() : $e->getMessage()));
            }
        }
        $this->assertSame([true, 'posted'], [$bill->refresh()->stands(), $bill->voucher->refresh()->status]);

        Vouchers::reverse($run->voucher, 'ভুলে হিসাব হয়েছিল', $this->by);
        Vouchers::reverse($bill->voucher->refresh(), 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame([GarageJob::READY, 10, false], [$job->refresh()->step, $this->inStock(), $bill->refresh()->stands()]);
        $this->assertSame([[], []], [$this->commission($job), $this->entries()]);
        $this->assertSame($total, JobMoney::figures($job)['free']);
        JobMoney::giveBack($job, $total, null, $this->by);
        OutsideParts::undo($out, 'ফেরত দেওয়া হয়েছে', true, $this->by);
        Jobs::cancel($job, 'ভুলে লেখা', $this->by);
        $this->assertSame($start, $this->books());
        $sums = GarageBook::sums($this->garage, '2026-12-01', '2026-12-31');
        $this->assertSame([], array_filter($sums));
        $this->assertSame([], GarageBook::jobs($this->garage, '2026-12-01', '2026-12-31'));
    }

    public function test_a_mechanic_who_left_does_not_stop_the_bill(): void
    {
        $this->percent('10');
        $m = $this->mechanic('করিম', 'contract');
        [$job] = $this->doneBy([[$m, 1]]);
        Mechanics::save($this->garage, $m, ['name' => 'করিম', 'kind' => 'contract', 'who' => (string) $m->party_id, 'is_active' => false], $this->by);
        $this->bill($job);
        $this->assertSame(['করিম' => 3000], $this->commission($job));
        $this->reckon($m);
        $this->assertSame(3000, $this->owed($m));
    }

    public function test_money_goes_back_once_when_the_form_is_sent_twice(): void
    {
        $job = $this->job();
        $this->take($job, '1000');
        $this->asOwner();
        $page = $this->get(route('panel.garage_bills.money', $job))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<form[^>]*'.preg_quote(route('panel.garage_bills.back', $job, false), '~').'".*?</form>~s', $page, $form));
        $this->assertSame(1, preg_match('/name="form_key" value="([^"]+)"/', $form[0], $key));

        foreach (['back', 'keep'] as $how) {
            $key = (string) Str::uuid();
            foreach ([1, 2] as $_) {
                $this->post(route('panel.garage_bills.back', $job), ['form_key' => $key, 'back' => '300', 'how' => $how])->assertSessionHasNoErrors();
            }
        }

        $this->assertSame(40000, JobMoney::figures($job)['free']);
        $this->assertSame(-40000, $this->balance('1100'));
        $this->assertSame(-30000, $this->balance('4090'));
    }

    public function test_a_part_that_comes_back_for_money_leaves_nothing_over(): void
    {
        $job = $this->readyJob();
        $bill = $this->bill($job, ['amount' => '1000', 'deliver' => true]);
        $line = SalesBook::lines($bill->voucher, 'item')->firstWhere('item_id', $this->shoe->getKey());
        $back = ['voucher_date' => '2026-12-26', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => '1', 'stock_location_id' => (string) $line->stock_location_id]]];
        $return = SalesService::createReturn($this->garage, $bill->voucher, $back + ['refunds' => [['account_id' => $this->cash, 'amount' => '350']]], $this->by);
        $m = JobMoney::figures($job);
        $this->assertSame([65000, 0, 0], [$m['total'], $m['due'], $m['over']]);
        Vouchers::reverse($return, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame([100000, 0, 0], array_values(array_intersect_key(JobMoney::figures($job), ['total' => 1, 'due' => 1, 'over' => 1])));

        // Without money: it stays for him, and goes back from the page of the garage.
        SalesService::createReturn($this->garage, $bill->voucher->refresh(), $back, $this->by);
        $this->assertSame(35000, JobMoney::figures($job)['over']);
        JobMoney::giveBack($job, 35000, null, $this->by);
        $this->assertSame([0, 0], [JobMoney::figures($job)['over'], $this->balance('1100')]);
    }

    public function test_two_parts_of_one_paper_changed_one_after_the_other(): void
    {
        $job = $this->job();
        $parts = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'তার', 'cost_paisa' => 10000], ['job_id' => (string) $job->getKey(), 'name' => 'বাল্ব', 'cost_paisa' => 5000]], ['day' => '2026-12-20']);
        OutsideParts::change($parts[1], '1', 7000, 'দোকান বেশি নিয়েছে', $this->by);
        OutsideParts::undo($parts[0]->refresh(), 'ফেরত দেওয়া হয়েছে', false, $this->by);
        $this->assertSame(7000, $this->balance('5944'));
        $this->assertSame([(string) $job->getKey() => 7000], OutsideParts::costs([(string) $job->getKey()]));
        Vouchers::reverse($parts[1]->refresh()->voucher, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame([0, []], [$this->balance('5944'), OutsideParts::costs([(string) $job->getKey()])]);
    }

    public function test_the_shop_takes_a_part_back_after_the_books_were_closed(): void
    {
        $job = $this->job();
        $parts = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'তার', 'cost_paisa' => 10000], ['job_id' => (string) $job->getKey(), 'name' => 'বাল্ব', 'cost_paisa' => 5000]], ['day' => '2026-12-20']);
        $this->garage->forceFill(['lock_date' => '2026-12-22'])->save();
        $this->asOwner();
        $this->put(route('panel.garage_outside.update', $parts[1]), ['cost' => '70', 'reason' => 'দোকান বেশি নিয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.garage_outside.undo', $parts[0]), ['reason' => 'ফেরত দেওয়া হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([7000, '2026-12-20'], [$this->balance('5944'), $parts[1]->refresh()->day->toDateString()]);
        $closed = fn (string $from, string $to) => GarageBook::sums($this->garage, $from, $to)['outside'];
        $this->assertSame([15000, -8000], [$closed('2026-12-01', '2026-12-22'), $closed('2026-12-23', '2026-12-31')]);
        $this->post(route('panel.garage_outside.undo', $parts[1]), ['reason' => 'ফেরত দেওয়া হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance('5944'));
    }

    public function test_a_part_paid_in_part_on_the_common_page_stays_so_when_it_is_changed(): void
    {
        $job = $this->job();
        [$part] = $this->buy([['job_id' => (string) $job->getKey(), 'name' => 'তার', 'cost_paisa' => 15000]], ['owed' => true, 'shop_name' => 'নমুনা দোকান'])->all();
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-26', 'party_id' => (string) $part->party_id, 'operation_id' => (string) $job->getKey(), 'lines' => [['account_id' => SalesBook::accountId((string) $this->garage->getKey(), '5944'), 'amount_paisa' => 15000]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 5000]]]);
        Vouchers::correct($part->voucher, 'কিছু টাকা দেওয়া হয়েছে', $header, $lines, $this->by);
        $code = (string) DB::table('accounts')->where('id', $this->cash)->value('code');
        $this->assertSame([-5000, -10000], [$this->balance($code), $this->balance('2010')]);
        OutsideParts::change($part->refresh(), '1', 17000, 'দোকান বেশি নিয়েছে', $this->by);
        $this->assertSame([-5000, -12000, 17000], [$this->balance($code), $this->balance('2010'), $this->balance('5944')]);
        OutsideParts::undo($part->refresh(), 'ফেরত দেওয়া হয়েছে', true, $this->by);
        $this->assertSame([0, 0, 0], [$this->balance($code), $this->balance('2010'), $this->balance('5944')]);
    }

    public function test_the_mechanic_of_the_job_is_put_right_after_the_bill(): void
    {
        $this->percent('10');
        [$a, $b] = [$this->mechanic('করিম', 'contract'), $this->mechanic('সেলিম', 'contract')];
        $job = $this->job();
        $this->labour($job, 300);
        $own = $this->labour($job, 200, 'রং');
        Hands::put($own, [(string) $a->getKey() => 1], $this->by);
        Hands::lead($this->garage, (string) $job->getKey(), (string) $a->getKey(), $this->by);
        $this->bill($this->ready($job));
        $this->assertSame(['করিম' => 5000], $this->entries());

        Hands::lead($this->garage, (string) $job->getKey(), (string) $b->getKey(), $this->by);
        $this->assertSame(['করিম' => 2000, 'সেলিম' => 3000], $this->entries());
        $this->assertEquals(['করিম' => 2000, 'সেলিম' => 3000], $this->commission($job));
        $this->reckon($b);
        $this->no('reckoned', fn () => Hands::lead($this->garage, (string) $job->getKey(), null, $this->by));
        $this->asOwner();
        $this->from(route('panel.garage_bills.show', JobMoney::standing($job)))->followingRedirects()->post(route('panel.garage_hands.lead', $job), ['mechanic_id' => (string) $a->getKey()])->assertSee('id="hands"', false)->assertSeeInOrder(['id="hands"', 'role="alert"', 'সেলিম'], false);
        $this->assertSame((string) $b->getKey(), Hands::leads([(string) $job->getKey()])[(string) $job->getKey()]['mechanic_id']);
    }

    public function test_a_new_owner_in_the_middle_and_home_without_paying(): void
    {
        $job = $this->job();
        $this->labour($job, 300);
        $this->take($job, '100');
        $first = (string) $job->party_id;
        $vehicle = Vehicles::changeOwner($job->vehicle, ['owner_name' => 'জামাল', 'mobile' => '+8801711559999'], '2026-12-26', $this->by);
        $this->part($job, '1');
        $bill = $this->bill($this->ready($job), ['deliver' => true]);
        $this->assertSame([$first, 55000], [(string) $bill->voucher->party_id, JobMoney::figures($job)['due']]);
        $this->assertSame(GarageJob::DELIVERED, $job->refresh()->step);
        $this->assertNotSame($first, (string) $vehicle->party_id);
        $next = $this->job(['vehicle_id' => (string) $vehicle->getKey(), 'km' => 12500]);
        $this->assertSame((string) $vehicle->party_id, (string) $next->party_id);
        // The advance of the first owner stays his.
        $this->assertSame([0, 0], [JobMoney::figures($next)['paid'], JobMoney::figures($next)['free']]);
    }

    public function test_the_yes_of_the_customer_is_asked_on_every_way(): void
    {
        $this->asOwner();
        $job = $this->job();
        $line = $this->labour($job, 300);
        $post = fn (GarageJob $j, array $more = []) => $this->post(route('panel.garage_bills.store', $j), $more + ['form_key' => (string) Str::uuid()]);
        Steps::step($job, 'taken', $this->by);
        Steps::step($job, 'looking', $this->by);
        $this->assertSame('waiting_yes', $job->refresh()->step);
        $this->ready($job);

        // A higher price on the form of the bill, a line that was free, a line without a price.
        $post($job, ['rates' => [(string) $line->getKey() => '৩০১']])->assertSessionHasErrors('yes_how');
        $late = Lines::add($job, ['kind' => 'labour', 'name' => 'তার বদল'], $this->by);
        $post($job, ['rates' => [(string) $late->getKey() => '1']])->assertSessionHasErrors('yes_how');
        Lines::change($line, ['price_paisa' => 10000]);
        $post($job, ['rates' => [(string) $late->getKey() => '200'], 'deliver' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(30000, JobMoney::figures($job)['total']);

        // Called off by the customer with a fee for looking: the bill asks for no more than that fee.
        $two = $this->job();
        $this->labour($two, 300);
        Steps::refuse($two, 'দাম বেশি', 10000, $this->by);
        $fee = Lines::of($two)->first();
        $post($two->refresh(), ['rates' => [(string) $fee->getKey() => '5000']])->assertSessionHasErrors('rates.'.$fee->getKey());
        $this->assertNull(JobMoney::standing($two)?->getKey(), 'a refused job billed for more than the fee');
        $post($two, ['rates' => [(string) $fee->getKey() => '100']])->assertSessionHasNoErrors();
        $this->assertSame(10000, JobMoney::figures($two)['total']);
    }
}
