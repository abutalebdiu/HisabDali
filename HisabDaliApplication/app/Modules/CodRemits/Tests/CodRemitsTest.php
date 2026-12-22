<?php

namespace App\Modules\CodRemits\Tests;

use App\Models\Voucher;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\Cod\Support\CodRecords;
use App\Modules\CodRemits\Models\CodRemit;
use App\Modules\CodRemits\Support\CarriedMoney;
use App\Modules\CodRemits\Support\CodRemits;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M18.07 What couriers hand over: full, short, more, with charges, from a file, taken back, late, and who may do it. The figures are worked out by hand. Added by hand (batch 16). */
class CodRemitsTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private const COURIER = 'সুন্দরবন কুরিয়ার';

    protected function setUp(): void
    {
        $this->setUpShop();
        CodRemitSettings::fake();
        CommissionSettings::fake(['enabled' => false]);
    }

    protected function tearDown(): void
    {
        CodRemitSettings::fake(null);
        CommissionSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** So many kilos (৳110 each and ৳50 delivery) with the buyer, the money with the courier. */
    private function carried(int $kg = 5, string $mobile = '01712345678', ?string $tracking = null, string $courier = self::COURIER, string $kind = 'courier'): SellerOrder
    {
        $order = $this->order($kg, ['buyer' => ['name' => 'করিম মিয়া', 'mobile' => $mobile, 'district' => 'dhaka', 'upazila' => 'ধামরাই', 'address' => 'বাসা ৫, কলেজ রোড', 'note' => null]]);
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => $kind, 'carrier_name' => $courier, 'carrier_mobile' => '+8801812345678', 'tracking_no' => $tracking], $this->ownerId);

        return SellerOrders::delivered($this->business, $order->refresh(), null, $this->ownerId, ['holder' => 'carrier']);
    }

    /** @param list<SellerOrder> $orders */
    private function draft(array $orders, array $over = []): CodRemit
    {
        $this->post(route('panel.cod_remits.store'), array_replace($this->top(), ['orders' => array_map(fn ($o) => (string) $o->id, $orders)], $over))->assertSessionHasNoErrors()->assertRedirect();

        return $this->newest();
    }

    private function top(): array
    {
        return ['carrier_kind' => 'courier', 'holder_name' => self::COURIER, 'remitted_on' => now('Asia/Dhaka')->toDateString(), 'account_id' => $this->cash, 'reference' => 'INV-77'];
    }

    private function newest(): CodRemit
    {
        return CodRemit::query()->withoutGlobalScopes()->orderByDesc('number')->firstOrFail()->load('lines.order');
    }

    /** @param array<string, array<string, mixed>> $lines order number => handed, charge, reason, note */
    private function save(CodRemit $remit, array $lines, array $over = [], string $do = 'confirm')
    {
        $typed = [];
        foreach ($remit->lines as $line) {
            $typed[(string) $line->id] = ($lines[$line->order->number] ?? []) + ['handed' => number_format($line->handed_paisa / 100, 2, '.', '')];
        }

        return $this->put(route('panel.cod_remits.update', $remit), $over + ['remitted_on' => now('Asia/Dhaka')->toDateString(), 'account_id' => $this->cash, 'reference' => 'INV-77', 'lines' => $typed, 'do' => $do]);
    }

    private function expense(): string
    {
        return (string) array_key_first(CategoryVouchers::categoryOptions('expense'));
    }

    private function income(): string
    {
        return (string) array_key_first(CategoryVouchers::categoryOptions('income'));
    }

    /** Debit less credit, paisa. */
    private function books(string $accountId): int
    {
        return (int) DB::table('ledger_lines')->where('account_id', $accountId)->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    private function left(SellerOrder $order): int
    {
        return SellerOrders::leftToPay($this->business, $order->refresh());
    }

    private function owed(SellerOrder $order): int
    {
        return SalesBook::receivable((string) $this->business->id, (string) $order->sale->party_id);
    }

    public function test_full_short_and_not_given_with_charges_then_the_rest_later(): void
    {
        [$a, $b, $c] = [$this->carried(5), $this->carried(2), $this->carried(1)];
        $this->asSeller();
        $this->get(route('panel.cod_remits.index'))->assertOk()->assertSee(self::COURIER)->assertSee('৳১,০৩০');
        $this->get(route('panel.cod_remits.create', ['kind' => 'courier', 'name' => 'সুন্দরবন  কুরিয়ার ']))->assertOk()->assertSee($a->number)->assertSee($c->number);
        $remit = $this->draft([$a, $b, $c]);
        $this->assertSame(['CR-'.now('Asia/Dhaka')->format('y').'-000001', 103000, 103000, 'draft'], [$remit->number, $remit->sums()['expected'], $remit->came_paisa, $remit->state]);
        // Nothing is in the books for a draft.
        $this->assertSame([0, 60000], [$this->books($this->cash), $this->left($a)]);
        $this->get(route('panel.cod_remits.show', $remit))->assertOk()->assertSee($b->number);

        // ৳600 with ৳60 off, ৳200 of ৳270 with ৳30 off, ৳160 not at all: ৳710 came.
        $lines = [$a->number => ['handed' => '৬০০', 'charge' => '৬০'], $b->number => ['handed' => '২০০', 'charge' => '30'], $c->number => ['handed' => '0']];
        $this->save($remit, $lines, ['came' => '৭১০', 'charge_category_id' => $this->expense()])->assertSessionHas('error', __('cod_remit.errors.why_short', ['number' => $b->number]));
        $lines[$b->number]['reason'] = 'short';
        $lines[$c->number]['reason'] = 'not_given';
        $this->save($remit, $lines, ['came' => '৭১০'])->assertSessionHas('error', __('cod_remit.errors.charge_heading'));
        $this->save($remit, $lines, ['came' => '800', 'charge_category_id' => $this->expense()])->assertSessionHas('error', __('cod_remit.errors.sum', ['net' => '৳৭১০.০০', 'came' => '৳৮০০.০০']));
        $this->get(route('panel.cod_remits.show', $remit))->assertOk()->assertSee('৳৭১০.০০');
        $this->assertSame([CodRemit::DRAFT, 0], [$remit->refresh()->state, $this->books($this->cash)]);
        $this->save($remit, $lines, ['came' => '৭১০', 'charge_category_id' => $this->expense()])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame([CodRemit::CONFIRMED, 71000, 9000], [$remit->refresh()->state, $this->books($this->cash), $this->books($this->expense())]);
        $this->assertSame([true, false, false], [$a->refresh()->isPaid(), $b->refresh()->isPaid(), $c->refresh()->isPaid()]);
        $this->assertSame([0, 7000, 16000], [$this->left($a), $this->left($b), $this->left($c)]);
        // All three are one buyer: ৳1,030 less ৳800.
        $this->assertSame(23000, $this->owed($a));
        $this->assertSame([CodRecord::RECEIVED, 60000, CodRecord::CARRIED, 20000], [CodRecords::of($a)->state, CodRecords::of($a)->received_paisa, CodRecords::of($b)->state, CodRecords::of($b)->received_paisa]);
        $this->assertSame(23000, (int) CodRecords::summary($this->business)['carried']->sum('paisa'));
        $this->get(route('panel.cod_remits.index', ['tab' => 'short']))->assertOk()->assertSee($b->number)->assertSee(__('cod_remit.reasons.short'))->assertSee(__('cod_remit.still_out'));
        $this->get(route('panel.seller_orders.show', $b))->assertOk()->assertSee('৳৭০.০০');
        $this->save($remit, $lines, ['came' => '710'])->assertSessionHas('error');

        // The rest comes the next time.
        $this->get(route('panel.cod_remits.create', ['kind' => 'courier', 'name' => self::COURIER]))->assertOk()->assertViewHas('orders', fn ($o) => $o->pluck('number')->all() === [$b->number, $c->number])->assertSee(__('cod_remit.before', ['why' => __('cod_remit.reasons.short')]));
        $second = $this->draft([$b, $c]);
        $this->assertSame([7000, 16000], $second->lines->sortBy('expected_paisa')->pluck('expected_paisa')->values()->all());
        $this->save($second, [], ['came' => '230'])->assertSessionHas('success');
        $this->assertSame([true, true, 0, 94000], [$b->refresh()->isPaid(), $c->refresh()->isPaid(), $this->owed($a), $this->books($this->cash)]);
        $this->assertSame([27000, 0], [CodRecords::of($b)->received_paisa, CarriedMoney::holders($this->business)->count()]);
        $this->get(route('panel.cod_remits.index', ['tab' => 'short']))->assertOk()->assertSee(__('cod_remit.came_since'));

        // Taken back: the later one first.
        $this->post(route('panel.cod_remits.take_back', $remit), ['why' => 'ভুল কুরিয়ার'])->assertSessionHas('error');
        $this->post(route('panel.cod_remits.take_back', $second), ['why' => 'x'])->assertSessionHasErrors('why');
        $this->post(route('panel.cod_remits.take_back', $second), ['why' => 'ভুল কুরিয়ার'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([71000, 7000, 16000], [$this->books($this->cash), $this->left($b), $this->left($c)]);
        $this->post(route('panel.cod_remits.take_back', $remit), ['why' => 'ভুল কুরিয়ার'])->assertSessionHas('success');
        $this->assertSame([0, 0, 60000, 27000, 16000, 103000], [$this->books($this->cash), $this->books($this->expense()), $this->left($a), $this->left($b), $this->left($c), $this->owed($a)]);
        $this->assertSame([CodRemit::TAKEN_BACK, CodRecord::CARRIED, 0], [$remit->refresh()->state, CodRecords::of($a)->state, CodRecords::of($a)->received_paisa]);
        $this->get(route('panel.cod_remits.show', $remit))->assertOk()->assertSee('ভুল কুরিয়ার');
        $this->get(route('panel.seller_orders.show', $a))->assertOk()->assertSee(__('seller_order.action.unpaid'))->assertSee(__('cod.move.taken_back'));
    }

    public function test_more_than_expected_needs_a_reason_and_a_heading(): void
    {
        $a = $this->carried(5);
        $this->asSeller();
        $remit = $this->draft([$a]);
        $this->save($remit, [$a->number => ['handed' => '650']], ['came' => '650'])->assertSessionHas('error', __('cod_remit.errors.why_more', ['number' => $a->number]));
        $income = $this->books($this->income());
        $line = [$a->number => ['handed' => '650', 'note' => 'আগের কম টাকাসহ']];
        $this->save($remit, $line, ['came' => '650'])->assertSessionHas('error', __('cod_remit.errors.extra_heading'));
        $this->save($remit, $line, ['came' => '650', 'extra_category_id' => $this->income()])->assertSessionHas('success');
        $this->assertSame([65000, -5000, true, 0], [$this->books($this->cash), $this->books($this->income()) - $income, $a->refresh()->isPaid(), $this->owed($a)]);
    }

    public function test_what_changed_meanwhile_is_not_written(): void
    {
        [$a, $b] = [$this->carried(5), $this->carried(2)];
        $this->asSeller();
        $remit = $this->draft([$a, $b]);
        // Two kilos came back: ৳220 less.
        OrderReturns::receive($this->business, OrderReturns::ask($a, [(string) $a->lines()->value('id') => 2000], 'wrong', null, null), null, [], $this->ownerId);
        $this->assertSame([38000, 38000], [$this->left($a), CarriedMoney::orders($this->business, 'courier', self::COURIER)->firstWhere('order_id', (string) $a->id)->left]);
        SellerOrders::paid($this->business, $b, $this->cash, $this->ownerId);
        $this->assertSame(['changed', 'gone'], array_column(CodRemits::problems($this->business, $remit), 'reason'));
        $this->get(route('panel.cod_remits.show', $remit))->assertOk()->assertSee(__('cod_remit.errors.gone', ['number' => $b->number]));
        $drop = (string) $remit->lines->firstWhere('seller_order_id', $b->id)->id;
        // Saving follows the order: ৳380 is expected, ৳600 would be more.
        $this->save($remit, [$a->number => ['handed' => '380']], ['came' => '380', 'drop' => [$drop]])->assertSessionHas('success');
        $this->assertSame([1, true, 65000], [$remit->lines()->count(), $a->refresh()->isPaid(), $this->books($this->cash)]);

        // Goods that come back now give the buyer money, so the remit stays.
        OrderReturns::receive($this->business, OrderReturns::ask($a, [(string) $a->lines()->value('id') => 1000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        $this->post(route('panel.cod_remits.take_back', $remit), ['why' => 'ভুল হয়েছে'])->assertSessionHas('error', __('cod_remit.errors.returned_since', ['number' => $a->number]));
        $this->assertSame(CodRemit::CONFIRMED, $remit->refresh()->state);
    }

    public function test_the_rest_written_on_the_order_itself_keeps_the_part(): void
    {
        $a = $this->carried(5);
        $this->asSeller();
        $remit = $this->draft([$a]);
        $this->save($remit, [$a->number => ['handed' => '400', 'reason' => 'disputed']], ['came' => '400'])->assertSessionHas('success');
        $this->post(route('panel.seller_orders.paid', $a), ['account_id' => $this->cash])->assertSessionHas('success');
        $this->assertSame([60000, 60000, 0], [$this->books($this->cash), CodRecords::of($a)->received_paisa, $this->owed($a)]);
        $this->assertSame('paid_since', CodRemits::whyNotBack($remit->refresh())['reason']);
    }

    public function test_the_couriers_own_file(): void
    {
        $a = $this->carried(5, '01712345678', 'SBN-1001');
        $b = $this->carried(2, '01812345679', 'SBN-1002');
        $c = $this->carried(1, '01912345670');
        // The same mobile and amount twice.
        [$d, $e] = [$this->carried(3, '01512345671'), $this->carried(3, '01512345671')];
        $other = $this->carried(1, '01612345672', 'PK-9', 'পথিক কুরিয়ার');
        $back = $this->order(1);
        SellerOrders::accept($this->business, $back, $this->ownerId);
        SellerOrders::pack($this->business, $back, $this->ownerId);
        $back = SellerOrders::handOver($this->business, $back, ['carrier_kind' => 'courier', 'carrier_name' => self::COURIER, 'tracking_no' => 'SBN-1009'], $this->ownerId);
        SellerOrders::cameBack($this->business, $back, 'নেননি', [], $this->ownerId, 'buyer');
        $this->asSeller();
        $rows = [
            ['Sundarban Courier Payment Sheet'],
            ['Consignment No', 'Order ID', 'Customer Phone', 'Collected Amount (BDT)', 'Delivery Fee', 'COD Fee'],
            ['sbn1001', '', '', '৬০০', '60', '6'],
            ['', $b->number, '', '270.00', '50', '2.70'],
            ['', '', '01912345670', '160', '40', '1.60'],
            ['', '', '01512345671', '380', '45', ''],
            ['', '', '01912345670', '99', '', ''],
            ['PK-9', '', '', '160', '40', ''],
            ['SBN-1009', '', '', '0', '35', ''],
            ['X-1', '', '', 'n/a', '', ''],
            ['', $b->number, '', '270', '', ''],
            ['Total', '', '', '1939', '', ''],
        ];
        $csv = UploadedFile::fake()->createWithContent('sheet.csv', implode("\n", array_map(fn ($r) => implode(',', $r), $rows)));
        $this->post(route('panel.cod_remits.store'), $this->top() + ['file' => $csv])->assertSessionHasNoErrors()->assertRedirect();
        $remit = $this->newest();
        $this->assertSame([$a->number => [60000, 6600], $b->number => [27000, 5270], $c->number => [16000, 4160]], $remit->lines->sortBy('order.number')->mapWithKeys(fn ($l) => [$l->order->number => [$l->handed_paisa, $l->charge_paisa]])->all());
        $this->assertSame(['many', 'other_amount', 'not_theirs', 'came_back', 'amount', 'twice'], array_column($remit->left_out, 'why'));
        // ৳1,030 less ৳160.30 and ৳35 for the goods that came back.
        $this->assertSame([3500, 83470], [$remit->other_charge_paisa, $remit->came_paisa]);
        $this->get(route('panel.cod_remits.show', $remit))->assertOk()->assertSee(__('cod_remit.left.many'))->assertSee($d->number)->assertSee($e->number);
        $this->save($remit, $remit->lines->mapWithKeys(fn ($l) => [$l->order->number => ['charge' => (string) ($l->charge_paisa / 100)]])->all(),
            ['came' => '834.70', 'other_charge' => '35', 'charge_category_id' => $this->expense(), 'add' => [(string) $d->id]], 'save')->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(4, $remit->lines()->count());
        $this->assertSame([false, 0], [$a->refresh()->isPaid(), $this->books($this->cash)]);

        $post = fn (string $text, string $name = 'x.csv') => $this->post(route('panel.cod_remits.store'), $this->top() + ['file' => UploadedFile::fake()->createWithContent($name, $text)]);
        $post("a,b\n1,2")->assertSessionHasErrors(['file' => __('cod_remit.errors.columns')]);
        $post("order,collected\nSO-26-999999,10")->assertSessionHasErrors(['file' => __('cod_remit.errors.no_match')]);
        $post('x', 'x.pdf')->assertSessionHasErrors('file');
        $post('not a zip', 'x.xlsx')->assertSessionHasErrors('file');
        $this->assertSame(1, CodRemit::query()->withoutGlobalScopes()->count());
        $this->delete(route('panel.cod_remits.destroy', $remit))->assertSessionHas('success');
        $this->assertSame([0, true], [CodRemit::query()->withoutGlobalScopes()->count(), $other->refresh()->exists]);
    }

    public function test_late_by_kind_of_carrier_and_what_hisabdali_sees(): void
    {
        $own = $this->carried(1, '01712345678', null, 'জলিল', 'own');
        $courier = $this->carried(5);
        $this->assertSame([0, 0], CarriedMoney::holders($this->business)->pluck('late_n')->all());
        $this->travel(2)->days();
        // One day for the seller's own man, seven for a courier.
        $this->assertSame(['জলিল' => 16000, self::COURIER => 0], CarriedMoney::holders($this->business)->pluck('late_paisa', 'name')->all());
        $this->signInAdmin(['support']);
        $this->get(route('admin.cod_remits.index'))->assertForbidden();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.cod_remits.index'))->assertOk()->assertSee('জলিল')->assertSee($this->business->name)->assertDontSee(self::COURIER)->assertDontSee('করিম মিয়া')->assertDontSee('01812345678')->assertDontSee('০১৮১২৩৪৫৬৭৮')->assertDontSee($own->number);
        $this->put(route('admin.cod_remits.settings.save'), CodRemitSettings::all())->assertForbidden();
        $this->travel(6)->days();
        $this->get(route('admin.cod_remits.index', ['q' => 'সুন্দরবন']))->assertOk()->assertSee(self::COURIER)->assertSee('৳৬০০.০০')->assertDontSee('জলিল');

        $this->asSeller();
        $remit = $this->draft([$courier]);
        $this->save($remit, [$courier->number => ['handed' => '500', 'reason' => 'disputed']], ['came' => '500'])->assertSessionHas('success');
        $this->signInAdmin();
        $this->get(route('admin.cod_remits.index', ['status' => 'short']))->assertOk()->assertSee(self::COURIER)->assertSee('৳১০০.০০')->assertDontSee('জলিল');
        $url = route('admin.cod_remits.settings');
        $this->get($url)->assertOk();
        $this->put($url, array_replace(CodRemitSettings::all(), ['late_own' => '০']))->assertSessionHasErrors('late_own');
        $this->put($url, array_replace(CodRemitSettings::all(), ['late_courier' => '১০']))->assertSessionHasNoErrors();
        CodRemitSettings::fake(null);
        $this->assertSame([10, 1, 3], [CodRemitSettings::lateDays('courier'), CodRemitSettings::lateDays('own'), CodRemitSettings::lateDays(null)]);
    }

    public function test_who_may_and_another_sellers_money(): void
    {
        $a = $this->carried(5);
        $this->asSeller();
        $remit = $this->draft([$a]);
        $this->visitor();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.cod_remits.show', $remit))->assertOk()->assertSee(__('cod_remit.ask_manager'));
        $this->save($remit, [], ['came' => '600'], 'save')->assertSessionHas('success');
        $this->save($remit, [], ['came' => '600'])->assertForbidden();
        $this->post(route('panel.cod_remits.take_back', $remit), ['why' => 'ভুল হয়েছে'])->assertForbidden();
        $this->visitor();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.cod_remits.show', $remit))->assertOk();
        $this->get(route('panel.cod_remits.create', ['kind' => 'courier', 'name' => self::COURIER]))->assertForbidden();
        $this->save($remit, [], ['came' => '600'], 'save')->assertForbidden();

        $this->visitor();
        $this->seller();
        $this->get(route('panel.cod_remits.show', $remit))->assertNotFound();
        $this->get(route('panel.cod_remits.index'))->assertOk()->assertDontSee(self::COURIER);
        // Somebody else's order, ticked by hand.
        $this->post(route('panel.cod_remits.store'), array_replace($this->top(), ['account_id' => (string) array_key_first(\App\Modules\Cashbook\Support\MoneyAccounts::options()), 'orders' => [(string) $a->id]]))->assertSessionHasErrors('orders');
    }

    public function test_every_page_paper_and_file_in_both_languages(): void
    {
        [$a, $b] = [$this->carried(5, tracking: '=SBN-1'), $this->carried(2)];
        $this->asSeller();
        $remit = $this->draft([$a, $b]);
        $draft = $this->draft([$b]);
        $this->save($remit, [$b->number => ['handed' => '100', 'reason' => 'short', 'note' => 'পরে দেবে']], ['came' => '700'])->assertSessionHas('success');
        $admin = null;

        foreach (['bn', 'en'] as $locale) {
            $clean = function (string $url) use ($locale) {
                $this->withSession(['locale' => $locale]);
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/(?<![\w\/.-])cod(_remit)?\.[a-z_]+\.?[a-z_.]*/', strip_tags($html), $url);
            };
            $this->asSeller();
            foreach ([['panel.cod_remits.index', []], ['panel.cod_remits.index', ['tab' => 'remits']], ['panel.cod_remits.index', ['tab' => 'short']], ['panel.cod_remits.create', ['kind' => 'courier', 'name' => self::COURIER]], ['panel.cod_remits.show', $draft],
                ['panel.cod_remits.show', $remit], ['panel.cod_remits.print', $remit], ['panel.cod_records.index', []], ['panel.seller_orders.show', $b]] as [$route, $with]) {
                $clean(route($route, $with));
            }
            $csv = $this->withSession(['locale' => $locale])->get(route('panel.cod_remits.csv', $remit))->assertOk()->streamedContent();
            $this->assertStringContainsString("'=SBN-1", $csv);
            $this->assertStringContainsString('270.00,100.00,0.00,170.00', $csv);
            $this->assertStringContainsString('170.00', $this->get(route('panel.cod_remits.who_csv'))->assertOk()->streamedContent());
            $admin = $this->signInAdmin();
            foreach (['late', 'short', 'all'] as $tab) {
                $clean(route('admin.cod_remits.index', ['status' => $tab]));
            }
            $clean(route('admin.cod_remits.settings'));
        }
        $this->assertNotNull($admin);

        $bn = Arr::dot(require app_path('Modules/CodRemits/lang/bn/cod_remit.php'));
        $en = Arr::dot(require app_path('Modules/CodRemits/lang/en/cod_remit.php'));
        $this->assertSame([], array_merge(array_diff_key($bn, $en), array_diff_key($en, $bn)));
        $this->assertSame([], array_filter($en, fn ($text) => preg_match('/\p{Bengali}/u', $text)));
        $this->assertSame([], array_filter([...$bn, ...$en], fn ($text) => str_contains($text, '—')));
        foreach (['CodRemits', 'RemitReader'] as $class) {
            preg_match_all("/(?:CodRemitException\(|\\\$say\(|'reason' => )'(\w+)'/", (string) file_get_contents(app_path('Modules/CodRemits/Support/'.$class.'.php')), $m);
            foreach (array_unique($m[1]) as $reason) {
                $this->assertArrayHasKey('errors.'.$reason, $bn);
            }
        }
        $this->assertSame(0, Voucher::query()->withoutGlobalScopes()->where('status', 'reversed')->count());
    }
}
