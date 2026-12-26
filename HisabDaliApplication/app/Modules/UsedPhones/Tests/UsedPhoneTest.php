<?php

namespace App\Modules\UsedPhones\Tests;

use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Support\NeirAsk;
use App\Modules\UsedPhones\Support\PhoneShopException;
use App\Modules\UsedPhones\Support\SellRow;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Modules\UsedPhones\Support\UsedFigures;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.04 Buying, selling and taking back a used phone, and that the figures are those of the books. Added by hand (batch 38). */
class UsedPhoneTest extends TestCase
{
    use PhoneShopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPhones();
    }

    private function sold(UsedPhone $phone, string $price, array $more = []): Voucher
    {
        return SalesService::createSale($this->shop, $more + ['voucher_date' => UsedBook::today(), 'items' => [SellRow::of($this->shop, ['number' => $phone->unit->number, 'price' => $price], 'x')], 'payments' => [['account_id' => $this->cash, 'amount' => $price]]], $this->by)[0];
    }

    public function test_one_buying_makes_one_item_one_purchase_and_one_imei(): void
    {
        $cash = $this->balance('1010');
        $phone = $this->bought(11, ['paid' => '5000', 'warranty_days' => 15]);

        $this->assertSame('Samsung A54 · পুরোনো · …'.strtr(substr($this->imei(11), -4), array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))), $phone->item->name);
        $this->assertSame(1.0, $phone->item->stockQty());
        $this->assertSame(800000, (int) $phone->voucher->total_paisa);
        $this->assertSame(300000, Suppliers::owed($this->shop, (string) $this->kamal->getKey()));
        $this->assertSame(-500000, $this->balance('1010') - $cash);
        $this->assertSame((string) $phone->item_id, (string) Serials::find($this->shop, $this->imei(11))->item_id);
        $f = UsedFigures::of($this->shop, [$phone])[(string) $phone->getKey()];
        $this->assertSame(['here', 800000, null], [$f['state'], $f['cost'], $f['profit']]);
        $this->booksBalance();
    }

    public function test_the_same_form_twice_buys_once(): void
    {
        $data = $this->used();
        $a = UsedBook::buy($this->shop, $data, $this->by);
        $b = UsedBook::buy($this->shop, $data, $this->by);
        $this->assertSame((string) $a->getKey(), (string) $b->getKey());
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'purchase')->count());
    }

    public function test_a_number_that_is_known_is_said(): void
    {
        $phone = $this->bought();
        $reason = function (array $more) {
            try {
                $this->bought(11, $more);
            } catch (PhoneShopException $e) {
                return $e->reason();
            }

            return null;
        };
        $this->assertSame('stands_here', $reason([]));
        $this->sold($phone, '10000');
        $this->assertSame('known_sold', $reason([]));
        UsedBook::trouble($this->shop, $phone, 'মালিক দাবি করেছেন');
        $this->assertSame('known_trouble', $reason([]));
        $this->assertNull($reason(['known_ok' => true]));
        $this->assertSame(2, UsedPhone::query()->count());
    }

    public function test_sold_with_profit_of_that_very_phone_and_the_report_agrees_with_the_books(): void
    {
        $cheap = $this->bought(11, ['price' => '6000', 'paid' => '6000']);
        $dear = $this->bought(12, ['price' => '9000', 'paid' => '9000']);
        UsedFigures::spend($this->shop, $dear, ['form_key' => (string) Str::uuid(), 'what' => 'নতুন ব্যাটারি', 'paisa' => 50000, 'account_id' => $this->cash], $this->by);
        $this->sold($dear, '11000');
        $f = UsedFigures::of($this->shop, [$cheap, $dear->refresh()]);
        $this->assertSame('here', $f[(string) $cheap->getKey()]['state']);
        $this->assertSame(['sold', 900000, 50000, 1100000, 150000], array_values(array_intersect_key($f[(string) $dear->getKey()], array_flip(['state', 'cost', 'extra', 'paisa', 'profit']))));
        // Off the lists people sell from.
        $this->assertSame(Item::ARCHIVED, $dear->item()->first()->status);

        foreach (UsedFigures::BY as $by) {
            $r = UsedFigures::report($this->shop, ReportPeriod::make('this_month'), $by);
            $this->assertSame(['sold' => 1, 'paisa' => 1100000, 'cost' => 900000, 'extra' => 50000, 'profit' => 150000], $r['sums']);
        }

        $this->assertSame(-1100000, $this->group('40'));
        $this->assertSame(950000, $this->group('5'));
        $this->assertSame(['n' => 1, 'paisa' => 600000], UsedFigures::stock($this->shop));
    }

    public function test_a_return_brings_it_back_and_a_sold_one_cannot_go_back_to_the_seller(): void
    {
        $phone = $this->bought();
        $sale = $this->sold($phone, '10000');

        try {
            UsedBook::undo($this->shop, $phone, 'ভুলে লেখা হয়েছিল', $this->by);
            $this->fail();
        } catch (VoucherException $e) {
            $this->assertSame('used_phone_sold', $e->codeKey);
        }

        SalesService::reverseSale($sale, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame(Item::ACTIVE, $phone->item()->first()->status);
        UsedBook::undo($this->shop, $phone, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertTrue($phone->refresh()->isUndone());
        $this->assertSame(Item::ARCHIVED, $phone->item()->first()->status);
        $this->assertNotSame(SerialUnit::IN_STOCK, $phone->unit()->first()?->state);
        $this->assertSame('undone', UsedFigures::of($this->shop, [$phone])[(string) $phone->getKey()]['state']);
        $this->booksBalance();
        // The number is free again.
        $this->assertNotNull($this->bought(11, ['known_ok' => true]));
    }

    public function test_the_price_put_right_on_the_common_page_stays_with_the_phone(): void
    {
        $phone = $this->bought();
        $line = $phone->voucher->lines()->where('line_kind', 'item')->first();
        PurchaseBook::correct($this->shop, $phone->voucher, ['voucher_date' => '2026-12-26', 'party_id' => (string) $this->kamal->getKey(), 'lines' => [['item_id' => (string) $phone->item_id, 'qty' => '1', 'unit_id' => (string) $line->unit_id, 'rate' => '7000']], 'payments' => [['account_id' => $this->cash, 'amount' => '7000']]], 'দাম ভুল লেখা ছিল', $this->by);
        $phone->refresh();
        $this->assertFalse($phone->isUndone());
        $this->assertSame(700000, UsedFigures::of($this->shop, [$phone])[(string) $phone->getKey()]['cost']);
        $this->assertSame(1.0, $phone->item()->first()->stockQty());
    }

    public function test_the_pages(): void
    {
        $this->clean($this->get(route('panel.used_phones.index')))->assertSee('দোকানে এখন কোনো পুরোনো ফোন নেই');
        $this->clean($this->get(route('panel.used_phones.create')))->assertSee('বিক্রেতার পরিচয়ের কাগজ রাখবেন?');
        // Bangla digits, a new person by name and mobile.
        $bn = fn (string $s) => strtr($s, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯')));
        $this->post(route('panel.used_phones.store'), $this->used(11, ['party_id' => null, 'name' => 'রফিক মিয়া', 'mobile' => '০১৮১২৩৪৫৬৭৮', 'number' => $bn($this->imei(11)), 'price' => '৮০০০', 'paid' => '৮০০০', 'warranty_days' => '৭']))->assertSessionHasNoErrors()->assertRedirect();
        $phone = UsedPhone::query()->firstOrFail();
        $this->assertSame('রফিক মিয়া', $phone->party->name);
        $this->assertSame(800000, (int) $phone->voucher->total_paisa);

        foreach (['bn', 'en'] as $lang) {
            $this->owner->forceFill(['locale' => $lang])->save();
            $this->withSession(['locale' => $lang]);

            foreach (['index', 'create', 'exchange', 'report', 'settings'] as $page) {
                $this->clean($this->get(route('panel.used_phones.'.$page)));
            }

            foreach (['show', 'edit', 'paper'] as $page) {
                $this->clean($this->get(route('panel.used_phones.'.$page, $phone)))->assertDontSee('1812345678');
            }

            $this->clean($this->get(route('panel.used_phones.index', ['q' => substr($this->imei(11), -5)])))->assertSee('A54');
        }

        $this->get(route('panel.used_phones.report', ['export' => 'csv']))->assertOk();
        $this->put(route('panel.used_phones.update', $phone), ['brand' => 'Samsung', 'model' => 'A55', 'grade' => 'fair', 'wanted' => '৯৫০০'])->assertRedirect(route('panel.used_phones.show', $phone));
        $this->assertStringStartsWith('Samsung A55', $phone->item()->first()->name);
        $this->assertSame(9500.0, (float) $phone->item()->first()->sell_price);
        $this->post(route('panel.used_phones.trouble', $phone), ['trouble' => 'দেখতে হবে'])->assertRedirect();
        $this->post(route('panel.used_phones.spend', $phone), ['form_key' => (string) Str::uuid(), 'what' => 'পলিশ', 'cost' => '১৫০', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame(15000, UsedFigures::of($this->shop, [$phone])[(string) $phone->getKey()]['extra']);
    }

    public function test_selling_asks_once_more_while_neir_was_not_looked_at(): void
    {
        $phone = $this->bought();
        $this->get(route('panel.used_phones.show', $phone))->assertSee('neir.btrc.gov.bd')->assertSee('BTRC-তে মিলিয়ে নিন');
        $this->followingRedirects()->post(route('panel.used_phones.sell', $phone))->assertSee('তবু এখন বিক্রি করবেন?');
        $sale = ['voucher_date' => '2026-12-26', 'form_key' => (string) Str::uuid(), 'items' => [['item_id' => (string) $phone->item_id, 'unit_id' => (string) $phone->item->base_unit_id, 'qty' => '1', 'rate' => '10000', 'stock_location_id' => SellRow::store($this->shop, (string) $phone->item_id), 'numbers' => $this->imei(11), 'discount_type' => 'amount']], 'payments' => [['account_id' => $this->cash, 'amount' => '10000']], 'party_id' => (string) $this->kamal->getKey()];
        $this->followingRedirects()->from(route('panel.sales.create'))->post(route('panel.sales.store'), $sale)->assertSee('আবার সেভ চাপুন');
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->flushHeaders();
        $this->post(route('panel.sales.store'), $sale)->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());
        // Seen: nothing is asked.
        $other = $this->bought(12, ['neir' => true]);
        $this->assertSame('2026-12-26', $other->neir_on->toDateString());
        $this->post(route('panel.used_phones.sell', $other))->assertRedirect(route('panel.sales.create'));
        $this->get(route('panel.sales.create'))->assertOk()->assertSee($this->imei(12));
    }

    public function test_nothing_is_asked_in_a_shop_that_switched_the_module_off(): void
    {
        $phone = $this->bought();
        DB::table('business_modules')->where('business_id', $this->shop->getKey())->where('module', 'M63')->update(['enabled' => false]);
        ModuleSwitch::flush();
        NeirAsk::check($this->shop, [['item_id' => (string) $phone->item_id]]);
        $this->assertNull(session('used_phones.neir_asked'));
    }

    public function test_an_imei_that_does_not_add_up_is_kept_only_knowingly(): void
    {
        $wrong = substr($this->imei(11), 0, 14).((int) substr($this->imei(11), -1) + 1) % 10;
        $form = $this->used(11, ['number' => $wrong]);
        $this->from(route('panel.used_phones.create'))->post(route('panel.used_phones.store'), $form)->assertSessionHasErrors('number');
        $this->assertSame(0, UsedPhone::query()->count());
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'purchase')->count());
        $this->clean($this->get(route('panel.used_phones.create')))->assertSee('তবু রাখব');
        $this->post(route('panel.used_phones.store'), $form + ['anyway' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, UsedPhone::query()->count());
        // More paid than it cost comes back under its box.
        $this->from(route('panel.used_phones.create'))->post(route('panel.used_phones.store'), $this->used(12, ['paid' => '8001']))->assertSessionHasErrors('paid');
    }

    /** The paper says what was paid: for who sees costs, and for who wrote it down and typed the price himself. */
    public function test_the_paper_with_the_price_is_not_for_every_helper(): void
    {
        $phone = $this->bought(11, ['price' => '7654', 'paid' => '7654']);
        $helper = $this->only(['commerce.phone_shop.used.manage']);
        $this->get(route('panel.used_phones.paper', $phone))->assertForbidden();
        $this->get(route('panel.used_phones.show', $phone))->assertOk()->assertDontSee(route('panel.used_phones.paper', $phone), false);
        $phone->forceFill(['created_by' => $helper->getKey()])->save();
        $this->get(route('panel.used_phones.paper', $phone))->assertOk()->assertSee('৭,৬৫৪');
        $this->get(route('panel.used_phones.show', $phone))->assertSee(route('panel.used_phones.paper', $phone), false);
    }

    public function test_who_may_see_what(): void
    {
        $phone = $this->bought(11, ['price' => '7654', 'paid' => '7654']);
        $this->only(['commerce.phone_shop.used.manage']);
        $this->clean($this->get(route('panel.used_phones.show', $phone)))->assertDontSee('৭,৬৫৪')->assertDontSee('কেনা দাম');
        $this->clean($this->get(route('panel.used_phones.index')))->assertDontSee('৭,৬৫৪');
        $this->get(route('panel.used_phones.report'))->assertForbidden();
        $this->get(route('panel.used_phones.papers', $phone))->assertForbidden();
        $this->post(route('panel.used_phones.sell', $phone))->assertForbidden();

        $this->only(['commerce.phone_shop.used.view']);
        $this->clean($this->get(route('panel.used_phones.show', $phone)))->assertSee('৭,৬৫৪');
        $this->get(route('panel.used_phones.create'))->assertForbidden();
        $this->post(route('panel.used_phones.undo', $phone), ['reason' => 'ভুল হয়েছে'])->assertForbidden();

        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.used_phones.index'))->assertForbidden();

        // Another shop never sees it.
        ['business' => $other] = $this->signInOwner('electronics');
        DB::table('business_modules')->updateOrInsert(['business_id' => $other->getKey(), 'module' => 'M63'], ['id' => (string) Str::uuid(), 'enabled' => true]);
        $this->get(route('panel.used_phones.show', $phone))->assertNotFound();
    }
}
