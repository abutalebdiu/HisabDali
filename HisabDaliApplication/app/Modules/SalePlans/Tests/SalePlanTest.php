<?php

namespace App\Modules\SalePlans\Tests;

use App\Models\Voucher;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Support\PlanMoney;
use App\Modules\SalePlans\Support\PlanNews;
use App\Modules\SalePlans\Support\PlanReport;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\UsedPhones\Support\PhoneShopException;
use App\Modules\UsedPhones\Support\SellRow;
use App\Modules\UsedPhones\Tests\PhoneShopSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.05 A sale by instalments: the days, the money read from the books, change, returns, taking back. Added by hand (batch 38). */
class SalePlanTest extends TestCase
{
    use PhoneShopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPhones();
    }

    /** A Nova 9 at ৳16,000, ৳4,000 now, ৳12,000 in three months. */
    private function data(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->kamal->getKey(), 'items' => [['number' => $this->imei(1), 'price' => '16000']], 'down' => '4000', 'account_id' => $this->cash, 'freq' => 'monthly',
            'rows' => [['due_on' => '2027-01-26', 'paisa' => 400000], ['due_on' => '2027-02-26', 'paisa' => 400000], ['due_on' => '2027-03-26', 'paisa' => 400000]]];
    }

    private function plan(array $more = []): SalePlan
    {
        return SalePlans::make($this->shop, $this->data($more), $this->by);
    }

    /** @return array<string, mixed> */
    private function money(SalePlan $plan): array
    {
        return PlanMoney::of([$plan->fresh(['sale', 'rows'])])[(string) $plan->getKey()];
    }

    private function take(SalePlan $plan, int $taka, ?string $key = null): Voucher
    {
        return SalePlans::take($this->shop, $plan, ['form_key' => $key ?? (string) Str::uuid(), 'paisa' => $taka * 100, 'account_id' => null], $this->by);
    }

    /** What stands on 1100 is what the plan says is open. */
    private function agrees(SalePlan $plan, int $taka): void
    {
        $m = $this->money($plan);
        $this->assertSame($taka * 100, $m['open']);
        $this->assertSame($taka * 100, $this->balance('1100', (string) $this->kamal->getKey()));
        $plan->refresh()->state === SalePlan::ENDED || $this->assertSame($m['total'], $m['paid'] + $m['open']);
        $this->booksBalance();
    }

    public function test_the_days_and_sums(): void
    {
        // 31 August and on: the last day where there is no 31st; the last instalment takes what rounding leaves.
        $this->assertSame([['due_on' => '2026-08-31', 'paisa' => 333300], ['due_on' => '2026-09-30', 'paisa' => 333300], ['due_on' => '2026-10-31', 'paisa' => 333400]], PlanMoney::rows(1000000, 3, 'monthly', '2026-08-31'));
        $this->assertSame(['2026-12-28', '2027-01-04'], array_column(PlanMoney::rows(1000, 2, 'weekly', '2026-12-28'), 'due_on'));
    }

    public function test_one_ordinary_sale_and_no_money_of_its_own(): void
    {
        $data = $this->data();
        $plan = SalePlans::make($this->shop, $data, $this->by);
        $this->assertSame((string) $plan->getKey(), (string) SalePlans::make($this->shop, $data, $this->by)->getKey());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->assertSame([1600000, 400000, 1200000], [(int) $plan->sale->total_paisa, (int) $plan->sale->paid_paisa, (int) $plan->sale->due_paisa]);
        $this->assertSame(SerialUnit::SOLD, Serials::find($this->shop, $this->imei(1))->state);
        $this->agrees($plan, 12000);

        $key = (string) Str::uuid();
        $this->take($plan, 5000, $key);
        $this->take($plan, 5000, $key);
        $this->agrees($plan, 7000);
        $this->assertSame(['paid', 'coming', 'coming'], array_column($this->money($plan)['rows'], 'state'));
        $this->assertSame([400000, 100000, 0], array_column($this->money($plan)['rows'], 'paid'));

        // A collection of the common page counts too, and taking it back opens the plan again.
        $common = SalesService::createCollection($this->shop, ['party_id' => (string) $this->kamal->getKey(), 'voucher_date' => '2026-12-26', 'payments' => [['account_id' => $this->cash, 'amount' => '7000']]], $this->by);
        $this->agrees($plan, 0);
        $this->assertSame(SalePlan::DONE, $plan->refresh()->state);
        SalesService::reverseCollection($common, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame(SalePlan::ACTIVE, $plan->refresh()->state);
        $this->agrees($plan, 7000);
        $this->assertSame(3, $plan->rows()->count());

        $this->expectException(PhoneShopException::class);
        $this->take($plan, 7001);
    }

    public function test_a_wrong_list_or_no_due_is_refused_and_nothing_is_sold(): void
    {
        $why = function (array $more) {
            try {
                $this->plan($more);
            } catch (PhoneShopException $e) {
                return $e->key;
            }

            return null;
        };
        $this->assertSame('sale_plans.sum', $why(['rows' => [['due_on' => '2027-01-26', 'paisa' => 400000]]]));
        $this->assertSame('sale_plans.days', $why(['rows' => [['due_on' => '2027-02-26', 'paisa' => 600000], ['due_on' => '2027-01-26', 'paisa' => 600000]]]));
        $this->assertSame('sale_plans.no_rows', $why(['rows' => []]));
        $this->assertSame('sale_plans.nothing_open', $why(['down' => '16000']));
        $this->assertSame('used_phones.ask_number', $why(['items' => [['item_id' => (string) $this->nova->getKey(), 'price' => '16000']]]));
        $this->assertSame('sale_plans.same_guarantor', $why(['guarantor' => ['party_id' => (string) $this->kamal->getKey()]]));
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->assertSame(0, SalePlan::query()->count());
    }

    public function test_the_common_credit_limit_holds(): void
    {
        Party::query()->whereKey($this->kamal->getKey())->update(['credit_limit_paisa' => 1000000]);
        $helper = (string) $this->only(['commerce.phone_shop.plan.manage'])->getKey();
        $this->expectException(SalesException::class);
        SalePlans::make($this->shop, $this->data(), $helper);
    }

    public function test_goods_that_come_back_and_a_sale_taken_back(): void
    {
        $rows = [['due_on' => '2027-01-26', 'paisa' => 620000], ['due_on' => '2027-02-26', 'paisa' => 620000]];
        $plan = $this->plan(['items' => [['number' => $this->imei(1), 'price' => '16000'], ['item_id' => (string) $this->cover->getKey(), 'price' => '200', 'qty' => '2']], 'rows' => $rows]);
        $this->agrees($plan, 12400);
        $this->take($plan, 6200);
        $cover = SalesBook::lines($plan->sale, 'item')->firstWhere('item_id', $this->cover->getKey());
        $back = SalesService::createReturn($this->shop, $plan->sale, ['voucher_date' => '2026-12-26', 'return_reason' => 'লাগবে না', 'lines' => [(string) $cover->id => ['qty' => '1']], 'refunds' => []], $this->by);
        $this->agrees($plan, 6000);
        $this->assertSame([620000, 600000], $plan->rows()->pluck('amount_paisa')->all());
        $this->assertSame('goods', $plan->changes()->first()->kind);
        SalesService::reverseReturn($back, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->agrees($plan, 6200);

        $other = SalePlans::make($this->shop, $this->data(['party_id' => null, 'name' => 'জসিম', 'mobile' => '+8801811223344', 'items' => [['number' => $this->imei(2), 'price' => '16000']]]), $this->by);
        SalesService::reverseSale($other->sale, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame(SalePlan::ENDED, $other->refresh()->state);
        $this->assertSame(0, $this->money($other)['open']);
        $this->clean($this->get(route('panel.sale_plans.show', $other)))->assertSee('বিক্রি ফেরত হওয়ায় এই কিস্তি বন্ধ');
        $this->booksBalance();
    }

    public function test_money_from_before_the_plan_taken_back_and_paid_again_counts_as_paid(): void
    {
        $sale = SalesService::createSale($this->shop, ['voucher_date' => '2026-12-26', 'party_id' => (string) $this->kamal->getKey(), 'items' => [SellRow::of($this->shop, ['number' => $this->imei(1), 'price' => '15000'], 'x')], 'payments' => []], $this->by)[0];
        $before = SalesService::createCollection($this->shop, ['party_id' => (string) $this->kamal->getKey(), 'voucher_date' => '2026-12-26', 'payments' => [['account_id' => $this->cash, 'amount' => '3000']]], $this->by);
        $plan = SalePlans::make($this->shop, ['form_key' => (string) Str::uuid(), 'sale_id' => (string) $sale->getKey(), 'rows' => [['due_on' => '2027-01-26', 'paisa' => 600000], ['due_on' => '2027-02-26', 'paisa' => 600000]]], $this->by);
        SalesService::reverseCollection($before, 'টাকা আসলে আসেনি', $this->by);
        $this->agrees($plan, 15000);
        $this->take($plan, 3000);
        $this->agrees($plan, 12000);
        $this->assertSame(300000, $this->money($plan)['paid']);
        $this->assertSame([300000, 0], array_column($this->money($plan)['rows'], 'paid'));
    }

    public function test_everything_back_ends_it(): void
    {
        $plan = $this->plan();
        $line = SalesBook::lines($plan->sale, 'item')->first();
        $back = SalesService::createReturn($this->shop, $plan->sale, ['voucher_date' => '2026-12-26', 'return_reason' => 'লাগবে না', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => [['account_id' => $this->cash, 'amount' => '4000']]], $this->by);
        $this->assertSame(SalePlan::ENDED, $plan->refresh()->state);
        SalesService::reverseReturn($back, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame(SalePlan::ACTIVE, $plan->refresh()->state);
        $this->agrees($plan, 12000);
    }

    public function test_changed_with_a_word_and_paid_early(): void
    {
        $plan = $this->plan();
        $this->take($plan, 5000);
        SalePlans::change($this->shop, $plan, [['due_on' => '2027-02-10', 'paisa' => 300000], ['due_on' => '2027-04-10', 'paisa' => 400000]], 'বেতন দেরিতে হয়', $this->by);
        $this->agrees($plan, 7000);
        $this->assertSame([400000, 100000, 300000, 400000], $plan->rows()->pluck('amount_paisa')->all());
        $this->assertSame([['2027-01-26', 400000], ['2027-02-26', 400000], ['2027-03-26', 400000]], $plan->changes()->first()->rows_before);
        $this->take($plan, 7000);
        $this->assertSame(SalePlan::DONE, $plan->refresh()->state);

        $this->expectException(PhoneShopException::class);
        SalePlans::change($this->shop, $plan, [['due_on' => '2027-05-10', 'paisa' => 100]], 'আবার', $this->by);
    }

    public function test_a_plan_for_a_credit_sale_that_is_there(): void
    {
        $sale = SalesService::createSale($this->shop, ['voucher_date' => '2026-12-26', 'party_id' => (string) $this->kamal->getKey(), 'items' => [SellRow::of($this->shop, ['number' => $this->imei(1), 'price' => '15000'], 'x')], 'payments' => []], $this->by)[0];
        SalesService::createCollection($this->shop, ['party_id' => (string) $this->kamal->getKey(), 'voucher_date' => '2026-12-26', 'payments' => [['account_id' => $this->cash, 'amount' => '3000']]], $this->by);
        $this->get(route('panel.sales.show', $sale))->assertOk()->assertSee('কিস্তিতে ভাগ করি');
        $this->clean($this->get(route('panel.sale_plans.create', ['sale' => $sale->getKey()])))->assertSee('১২,০০০');
        $form = ['form_key' => (string) Str::uuid(), 'sale_id' => (string) $sale->getKey(), 'count' => '৩', 'freq' => 'monthly', 'first_on' => '2027-01-10'];
        $this->from(route('panel.sale_plans.create', ['sale' => $sale->getKey()]))->post(route('panel.sale_plans.store'), $form + ['show' => '1'])->assertSessionHasInput('rows', fn ($rows) => count($rows) === 3 && $rows[2] === ['due_on' => '2027-03-10', 'amount' => '4000']);
        $this->post(route('panel.sale_plans.store'), $form + ['rows' => [['due_on' => '2027-01-10', 'amount' => '৫০০০'], ['due_on' => '2027-02-10', 'amount' => '৭০০০'], ['due_on' => null, 'amount' => null]]])->assertSessionHasNoErrors();
        $plan = SalePlan::query()->firstOrFail();
        $this->agrees($plan, 12000);
        $this->take($plan, 5000);
        $this->assertSame([500000, 700000], [$this->money($plan)['paid'], $this->money($plan)['open']]);
        $this->get(route('panel.sale_plans.create', ['sale' => $sale->getKey()]))->assertRedirect(route('panel.sale_plans.show', $plan));
        $this->get(route('panel.sales.show', $sale))->assertSee('কিস্তি দেখি');
    }

    public function test_the_report_agrees_with_1100_and_the_notice_tells_how_many(): void
    {
        $plan = $this->plan();
        $this->take($plan, 1000);
        SalePlans::make($this->shop, $this->data(['party_id' => null, 'name' => 'জসিম', 'mobile' => '+8801811223344', 'items' => [['number' => $this->imei(2), 'price' => '16000']]]), $this->by);
        $this->clock('2027-01-28 09:00');

        foreach (PlanReport::BY as $by) {
            $sums = PlanReport::report($this->shop, ReportPeriod::make('custom', '2026-12-01', '2027-01-28'), $by)['sums'];
            $this->assertSame(['n' => 2, 'sold' => 3200000, 'taken' => 900000, 'open' => 2300000, 'late' => 700000], $sums);
        }

        $this->assertSame(2300000, $this->balance('1100'));
        $this->assertSame(2300000, array_sum(array_column(array_filter(InstalmentBook::open('2027-01-28'), fn ($i) => $i['kind'] === 'sold'), 'left')));
        $this->get(route('panel.instalments.index'))->assertOk()->assertSee('কিস্তিতে বিক্রি');
        $this->assertSame(1, PlanNews::run());
        PlanNews::run();
        $told = Notification::query()->where('type', 'phone_shop.plan_due')->where('channel', Notification::IN_APP)->get();
        $this->assertCount(1, $told);
        $this->assertStringContainsString('২টা কিস্তির দিন পেরিয়েছে', $told[0]->body);
        $this->assertStringNotContainsString('কামাল', $told[0]->title.$told[0]->body);
    }

    public function test_the_pages_and_who_may_see_them(): void
    {
        $this->clean($this->get(route('panel.sale_plans.index')));
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'কামাল হোসেন', 'mobile' => '০১৭১১২২৩৩৪৪', 'items' => [['number' => $this->imei(1), 'price' => '১৬০০০', 'qty' => '1'], ['number' => null, 'price' => null, 'qty' => null]], 'cash_price' => '১৫০০০', 'down' => '৪০০০', 'account_id' => $this->cash, 'count' => '৩', 'freq' => 'monthly', 'first_on' => '2027-01-26', 'guarantor' => ['name' => 'হাবিব', 'mobile' => '০১৯১১২২৩৩৪৪']];
        $this->followingRedirects()->from(route('panel.sale_plans.create'))->post(route('panel.sale_plans.store'), $form + ['show' => '1'])->assertOk()->assertSee('কোন দিন কত')->assertSee('2027-03-26');
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->post(route('panel.sale_plans.store'), $form + ['rows' => [['due_on' => '2027-01-26', 'amount' => '৪০০০'], ['due_on' => '2027-02-26', 'amount' => '৪০০০'], ['due_on' => '2027-03-26', 'amount' => '৪০০০']]])->assertSessionHasNoErrors();
        $plan = SalePlan::query()->firstOrFail();
        $this->assertSame((string) $this->kamal->getKey(), (string) $plan->party_id);
        $this->assertSame('হাবিব', $plan->guarantor->name);
        $this->post(route('panel.sale_plans.pay', $plan), ['form_key' => (string) Str::uuid(), 'amount' => '৪৫০০', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->put(route('panel.sale_plans.update', $plan), ['rows' => [['due_on' => '2027-02-20', 'amount' => '৭৫০০']], 'word' => 'একবারে দেবেন'])->assertSessionHasNoErrors();
        $this->put(route('panel.sale_plans.details', $plan), ['remind_days' => '৩', 'note' => 'দুপুরে ফোন'])->assertSessionHasNoErrors();
        $this->assertSame([3, null], [$plan->refresh()->remind_days, $plan->guarantor_id]);
        $paper = Voucher::query()->where('voucher_type', 'collection')->firstOrFail();

        foreach (['bn', 'en'] as $lang) {
            $this->owner->forceFill(['locale' => $lang])->save();
            $this->withSession(['locale' => $lang]);

            foreach (['index', 'create', 'report'] as $page) {
                $this->clean($this->get(route('panel.sale_plans.'.$page)));
            }

            foreach (['show', 'edit', 'card'] as $page) {
                $this->clean($this->get(route('panel.sale_plans.'.$page, $plan)))->assertDontSee('1911223344');
            }

            $this->clean($this->get(route('panel.sale_plans.receipt', [$plan, $paper])));

            foreach (['soon', 'active', 'done'] as $tab) {
                $this->clean($this->get(route('panel.sale_plans.index', ['tab' => $tab])));
            }
        }

        // Among all instalments, and by themselves.
        $this->get(route('panel.instalments.index', ['kind' => 'sold']))->assertOk()->assertSee('value="sold"', false);
        $this->clean($this->get(route('panel.sale_plans.index', ['q' => 'কামাল'])))->assertSee('কামাল হোসেন');
        $this->get(route('panel.sale_plans.report', ['export' => 'csv', 'period' => 'this_month']))->assertOk();

        $this->only(['commerce.phone_shop.plan.view']);
        $this->clean($this->get(route('panel.sale_plans.show', $plan)))->assertDontSee('টাকা নিলাম');
        $this->get(route('panel.sale_plans.create'))->assertForbidden();
        $this->post(route('panel.sale_plans.pay', $plan), [])->assertForbidden();
        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.sale_plans.index'))->assertForbidden();
        $this->get(route('panel.sales.show', $plan->voucher_id))->assertOk()->assertDontSee('কিস্তিতে ভাগ করি')->assertDontSee(route('panel.sale_plans.show', $plan), false);
        $this->only(['core.sales.sale.view', 'commerce.phone_shop.plan.view']);
        $this->get(route('panel.sales.show', $plan->voucher_id))->assertOk()->assertSee(route('panel.sale_plans.show', $plan), false);
    }
}
