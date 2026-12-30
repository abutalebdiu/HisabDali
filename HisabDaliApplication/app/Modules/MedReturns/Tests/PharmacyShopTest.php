<?php

namespace App\Modules\MedReturns\Tests;

use App\Models\Voucher;
use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Support\CompanyNews;
use App\Modules\ExpiryWatch\Support\ExpiredSaleException;
use App\Modules\FeedGoods\Support\ShopWords;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Licences\Support\LicenceList;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\Medicines;
use App\Modules\MedReturns\Support\Returns;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M83.02, M83.04, M83.05 What a pharmacy uses of the feed shop's pages: batches and expiry on every way out, buying, companies, papers. Added by hand (batch 46). */
class PharmacyShopTest extends TestCase
{
    use PharmacySetup;
    use RefreshDatabase;

    /** Tablets by the piece, strip of 10 and box of 5 strips. */
    private function tablets(string $brand = 'নমুনা ট্যাব'): MedDetail
    {
        return Medicines::create($this->business, ['brand' => $brand, 'generic' => 'Sample A', 'strength' => '500 mg', 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => 10, 'box_count' => 5, 'sell_piece' => '2'], null, (string) $this->user->id);
    }

    private function left(string $lot): float
    {
        return (float) $this->lot($lot)->qty_balance;
    }

    public function test_out_of_date_is_not_sold_on_any_way_and_the_first_to_end_goes_first(): void
    {
        $party = (string) $this->company()->party_id;
        $med = $this->tablets();
        $item = $med->item;
        $this->buy($party, $item, '2026-06-01', '2', '12', 'OLD', '2026-12-10');
        $this->buy($party, $item, '2026-12-01', '2', '12', 'LATER', '2028-05-31');
        $this->buy($party, $item, '2026-12-05', '1', '12', 'SOON', '2027-02-28');

        // A strip and a half: the batch that ends in February first, then the later one, never the old one.
        $this->sell('2026-12-22', [[$item, 'strip', '1', '20'], [$item, 'piece', '5', '2']]);
        $this->assertSame([20.0, 0.0, 15.0], [$this->left('OLD'), $this->left('SOON'), $this->left('LATER')]);

        // More than is good: refused, with the words of a pharmacy.
        foreach ([fn () => $this->sell('2026-12-22', [[$item, 'strip', '2', '20']]), fn () => $this->sell('2026-12-22', [[$item, 'piece', '16', '2']])] as $do) {
            $e = rescue(fn () => $do() && null, fn ($e) => $e, false);
            $this->assertInstanceOf(ExpiredSaleException::class, $e);
            $this->assertStringContainsString('ব্যাচ OLD', $e->userMessage());
        }

        // The counter and the sale form.
        $this->asMember($this->user, $this->business);
        $outlet = PosOutlets::ensureDefault($this->business, (string) $this->user->id);
        $bill = ['kind' => 'retail', 'party_id' => null, 'items' => [['item_id' => (string) $item->id, 'unit_id' => $this->unit('box'), 'qty' => '1', 'rate' => '100', 'discount_type' => 'amount', 'discount_value' => null]], 'bill_discount_type' => 'amount', 'bill_discount_value' => null, 'payments' => [['account_id' => $this->account('1010'), 'amount' => '100']], 'auto_pay' => false];
        $this->postJson(route('panel.pos.store', $outlet), $bill)->assertStatus(422);
        $this->assertSame([20.0, 15.0], [$this->left('OLD'), $this->left('LATER')]);

        // A bill of a counter that was offline is kept, and the owner hears of it.
        $bill['items'][0]['unit_id'] = $this->unit('strip');
        SalesService::createSale($this->business, ['voucher_date' => '2026-12-22', 'party_id' => null, 'items' => [['item_id' => (string) $item->id, 'unit_id' => $this->unit('strip'), 'qty' => '2', 'rate' => '20', 'stock_location_id' => $this->store()]], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '40']]], (string) $this->user->id, 'pos', Posting::SYNC);
        $this->assertSame(0.0, $this->left('LATER'));
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('type', 'feed_shop.expiry')->where('channel', 'in_app')->count());
    }

    public function test_buying_by_box_with_free_strips_and_a_batch(): void
    {
        $party = (string) $this->company()->party_id;
        $med = $this->tablets();
        $this->asMember($this->user, $this->business);
        $this->get(route('panel.purchases.create', ['party' => $party]))->assertOk()->assertSee('batch_no', false)->assertSee('expiry_date', false);
        $row = ['item_id' => (string) $med->item_id, 'batch_no' => 'p-77', 'expiry_date' => '2028-03-31', 'store_id' => ''];
        // Two boxes at 100, and one strip free ("10+1") on a line of its own with price 0.
        $this->from(route('panel.purchases.create'))->post(route('panel.purchases.store'), ['voucher_date' => '2026-12-22', 'party_id' => $party, 'pay_mode' => 'none', 'confirm_warnings' => '1', 'client_uuid' => (string) Str::uuid(),
            'lines' => [$row + ['unit_id' => $this->unit('box'), 'qty' => '২', 'rate' => '১০০'], $row + ['unit_id' => $this->unit('strip'), 'qty' => '১', 'rate' => '0']]])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect();
        $this->assertSame(['P-77'], DB::table('lots')->where('business_id', $this->business->id)->pluck('lot_no')->all());
        $this->assertSame([110.0, 1], [$this->left('P-77'), DB::table('lots')->where('business_id', $this->business->id)->count()]);
        // 200 taka over 110 pieces.
        $cost = DB::table('item_costs')->where('item_id', $med->item_id)->first();
        $this->assertSame([20000, 20000, '1.8182'], [(int) $cost->value_paisa, $this->stock(), number_format((float) $cost->avg_unit_cost, 4, '.', '')]);
        $this->assertSame(-20000, $this->net('2010', $party));
        // A strip sold: 181.82 of it is what ten pieces cost.
        $this->sell('2026-12-22', [[$med->item, 'strip', '1', '25']]);
        $this->assertSame(1818, $this->net('5010'));
    }

    public function test_the_companies_of_a_pharmacy(): void
    {
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.company_dues.index')))->assertSee('পরিবেশক');
        $company = $this->company('নমুনা ফার্মা', 3);
        $party = (string) $company->party_id;
        $this->buy($party, $this->tablets()->item, '2026-12-22', '5', '20', 'A1', '2028-01-31');

        foreach (['panel.company_dues.index' => [], 'panel.company_dues.create' => [], 'panel.company_dues.show' => [$party], 'panel.company_dues.edit' => [$party], 'panel.company_dues.targets.create' => [$party], 'panel.company_dues.bonuses.create' => [$party]] as $route => $args) {
            $this->clean($this->get(route($route, $args)));
        }

        $send = fn (array $data) => $this->from(route('panel.company_dues.targets.create', $party))->post(route('panel.company_dues.targets.store', $party), $data + ['form_key' => (string) Str::uuid(), 'span' => 'month', 'target' => '১০০০', 'reward_percent' => '২']);
        $send(['measure' => 'bags'])->assertSessionHasErrors('measure');
        $send(['measure' => 'money'])->assertSessionHasNoErrors();
        $this->assertSame(1, CompanyTarget::query()->count());
        $this->clean($this->get(route('panel.company_dues.show', $party)));
        $this->get(route('panel.company_dues.index', ['export' => 'xlsx']))->assertOk();
        // The last day to pay comes: one notice, for who may see the companies of a pharmacy.
        $this->assertSame([1, 0], [CompanyNews::run(), CompanyNews::run()]);
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('type', CompanyNews::MEDICINE)->where('channel', Notification::IN_APP)->count());

        $this->only(['commerce.pharmacy.company.view']);
        $this->get(route('panel.company_dues.index'))->assertOk()->assertDontSee(route('panel.company_dues.create'), false);
        $this->get(route('panel.company_dues.create'))->assertForbidden();
        $this->only(['commerce.pharmacy.company.manage', 'commerce.pharmacy.company.view']);
        $this->get(route('panel.company_dues.create'))->assertOk();
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.company_dues.index'))->assertForbidden();
    }

    public function test_what_stays_shut_and_the_words_of_the_house(): void
    {
        $this->asMember($this->user, $this->business);
        $this->assertTrue(ShopWords::pharmacy($this->business));

        foreach (['panel.feed_goods.index', 'panel.farmer_credits.index', 'panel.vet_visits.index'] as $route) {
            $this->assertContains($this->get(route($route))->status(), [302, 403, 404], $route);
        }

        foreach (['panel.expiry_watch.index', 'panel.expiry_watch.days', 'panel.licences.index', 'panel.med_returns.index', 'panel.med_returns.create'] as $route) {
            $this->clean($this->get(route($route)))->assertDontSee(route('panel.feed_goods.index'), false)->assertDontSee(route('panel.farmer_credits.index'), false);
        }

        $this->clean($this->get(route('panel.licences.index')))->assertSee('অনলাইনে ওষুধ বিক্রি এখন বন্ধ')->assertSee('ধারা ২, ১৪, ১৫');
        $this->assertSame(['drug_license', 'trade_license'], LicenceList::kinds($this->business));
        $this->put(route('panel.expiry_watch.days.save'), ['days' => ['medicine' => '৯০', 'vaccine' => '৩০', 'supplement' => '৪৫'], 'again_days' => '৭'])->assertSessionHasNoErrors();
        // A shop that sells feed too reads the words of the shop.
        $this->pharmacyOn($this->business, ['M60']);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->assertSame(ShopWords::SHOP, ShopWords::house($this->business->refresh()));
    }

    public function test_the_general_pages_know_the_vouchers_and_a_closed_account_forgets_the_names(): void
    {
        $party = (string) $this->company()->party_id;
        $purchase = $this->buy($party, $this->tablets()->item, '2026-06-01', '7', '33.33', 'B1', '2026-12-10');
        $paper = Returns::give($this->business, ['form_key' => (string) Str::uuid(), 'party_id' => $party, 'given_on' => '2026-12-20', 'given_to' => 'নমুনা প্রতিনিধি', 'note' => 'নমুনা নোট', 'rows' => [['lot_id' => (string) $this->lot('B1')->id, 'store_id' => $this->store(), 'qty' => '2', 'unit_id' => $this->unit('strip'), 'why' => 'over']]], (string) $this->user->id);
        $answer = Returns::answer($this->business, $paper, ['form_key' => (string) Str::uuid(), 'answered_on' => '2026-12-22', 'note' => 'নমুনা উত্তর', 'less_paisa' => 5000, 'all' => 'money'], (string) $this->user->id);
        $this->asMember($this->user, $this->business);

        foreach ([$paper->voucher_id, $answer->voucher_id] as $id) {
            $this->clean($this->get(route('panel.vouchers.show', $id)));
        }

        $this->get(route('panel.vouchers.index'))->assertOk();
        // The purchase it was taken off names it, and the account with the company too.
        $this->get(route('panel.purchases.show', $purchase))->assertOk()->assertSee(Voucher::query()->findOrFail($answer->voucher_id)->number);
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee(__('vouchers.types.med_return_end'));
        $this->get(route('panel.lots.show', $this->lot('B1')))->assertOk();

        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Returns::forget((string) $this->user->id);
        $this->assertSame([null, null, null], [DB::table('med_returns')->value('given_to'), DB::table('med_returns')->value('note'), DB::table('med_return_answers')->value('note')]);
    }
}
