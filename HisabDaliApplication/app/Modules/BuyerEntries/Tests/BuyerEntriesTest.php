<?php

namespace App\Modules\BuyerEntries\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Models\BuyerEntryReturn;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\SellerOrders\Tests\SellerOrderTestSetup;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Vat\Models\VatRate;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * M17.06 An online order in the buyer's own books: a purchase or an expense
 * of exactly the order's total, once, written while the SELLER's business is
 * open and never seen by the seller; products matched again; returns; and
 * every reason it can fail for. Added by hand (batch 13).
 */
class BuyerEntriesTest extends TestCase
{
    use RefreshDatabase;
    use SellerOrderTestSetup;

    private User $buyer;

    private Business $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার'], $this->ownerId);
        $this->buyer = User::factory()->create(['name' => 'করিম মিয়া', 'locale' => 'bn']);
        $this->shop = $this->businessOf($this->buyer, 'করিম স্টোর');
    }

    private function businessOf(User $user, string $name, string $type = 'retail'): Business
    {
        return BusinessSetup::create($user, ['name' => $name, 'type' => $type, 'district' => 'dhaka', 'upazila' => 'ধামরাই']);
    }

    /** @param array<string, mixed> $over */
    private function bought(int $kg = 5, array $over = []): SellerOrder
    {
        $data = $this->data($kg, $over);
        $data['buyer']['user_id'] = (string) $this->buyer->id;
        $part = SellerOrders::place($this->business, $data);
        $whole = new ShopOrder;
        $whole->forceFill([
            'number' => 'HD-261222-'.random_int(1000, 9999), 'client_key' => (string) Str::uuid(), 'buyer_user_id' => $this->buyer->id, 'buyer_name' => 'করিম মিয়া', 'buyer_mobile' => '+8801712345678',
            'buyer_district' => 'dhaka', 'sellers' => 1, 'items_paisa' => $part->items_paisa, 'vat_paisa' => $part->vat_paisa, 'delivery_paisa' => $part->delivery_paisa, 'total_paisa' => $part->total_paisa, 'placed_at' => now(),
        ])->save();
        $part->forceFill(['shop_order_id' => $whole->id])->save();

        return $part;
    }

    private function wanted(SellerOrder $part, string $kind = 'purchase', ?Business $in = null): SellerOrder
    {
        BuyerEntries::want($part, (string) ($in ?? $this->shop)->id, $kind, (string) $this->buyer->id);

        return $part;
    }

    /** The buyer has the goods; how the seller's side gets there is tested with SellerOrders. */
    private function arrive(SellerOrder $part): BuyerEntry
    {
        $part->forceFill(['state' => SellerOrder::DELIVERED, 'delivered_at' => now()])->save();
        BuyerEntries::arrived($part);

        return BuyerEntry::where('seller_order_id', $part->id)->firstOrFail();
    }

    /** Debit less credit of one account of a business, paisa. */
    private function balance(Business $business, string $code): int
    {
        $id = Account::withoutGlobalScope('business')->where('business_id', $business->id)->where('code', $code)->value('id');

        return (int) JournalLine::withoutGlobalScope('business')->where('account_id', $id)->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b');
    }

    private function onHand(Business $business, string $name): string
    {
        $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)->where('name', $name)->sole();

        return number_format($item->stockQty(), 3, '.', '');
    }

    private function vouchersOf(Business $business, ?string $type = null): int
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $business->id)->when($type, fn ($q) => $q->where('voucher_type', $type))->count();
    }

    // ------------------------------------------------------------- choosing

    public function test_choices_are_the_businesses_the_person_may_write_in(): void
    {
        $home = $this->businessOf($this->buyer, 'বাড়ির হিসাব', 'personal');
        $choices = BuyerEntries::choices($this->buyer);
        $this->assertSame(['purchase', 'expense'], $choices[(string) $this->shop->id]['kinds']);
        $this->assertSame(['name' => 'বাড়ির হিসাব', 'kinds' => ['expense']], $choices[(string) $home->id]);
        $this->assertArrayNotHasKey((string) $this->business->id, $choices);
        $this->assertSame([], BuyerEntries::choices(null));

        // Looking at them leaves the seller's page as it was.
        $this->assertSame((string) $this->business->id, (string) CurrentBusiness::id());
        $this->assertSame($this->ownerId, (string) Auth::id());

        $this->shop->forceFill(['status' => 'suspended'])->save();
        $this->assertSame([(string) $home->id], array_keys(BuyerEntries::choices($this->buyer)));
    }

    public function test_a_viewer_may_write_nothing_and_a_strangers_order_or_business_is_refused(): void
    {
        $viewer = User::factory()->create();
        $role = Role::withoutGlobalScope('business')->where('business_id', $this->shop->id)->where('key', 'viewer')->firstOrFail();
        (new Membership(['name' => 'দর্শক', 'mobile' => $viewer->mobile, 'role_id' => $role->id]))
            ->forceFill(['business_id' => $this->shop->id, 'user_id' => $viewer->id, 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->assertSame([], BuyerEntries::choices($viewer));

        $part = $this->bought();
        $tries = [
            [(string) $this->shop->id, 'purchase', (string) $viewer->id],
            [(string) $this->business->id, 'expense', $this->ownerId],
            [(string) $this->business->id, 'expense', (string) $this->buyer->id],
            [(string) $this->shop->id, 'gift', (string) $this->buyer->id],
        ];

        foreach ($tries as [$business, $kind, $user]) {
            try {
                BuyerEntries::want($part, $business, $kind, $user);
                $this->fail('Allowed: '.$kind);
            } catch (InvalidArgumentException) {
                $this->assertSame(0, BuyerEntry::count());
            }
        }
    }

    // -------------------------------------------------------------- writing

    public function test_a_purchase_is_the_orders_total_to_the_paisa_in_stock_and_ledger(): void
    {
        $part = $this->wanted($this->bought(5));
        $this->assertSame([55000, 5000, 60000], [$part->items_paisa, $part->delivery_paisa, $part->total_paisa]);
        $this->assertSame(BuyerEntry::WANTED, BuyerEntries::of($part)->state);
        $entry = $this->arrive($part);

        $this->assertSame([BuyerEntry::WRITTEN, null], [$entry->state, $entry->error]);
        $voucher = $entry->voucher;
        $this->assertSame([(string) $this->shop->id, 'purchase', 55000, 55000, now('Asia/Dhaka')->toDateString(), (string) $this->buyer->id],
            [(string) $voucher->business_id, $voucher->voucher_type, $voucher->total_paisa, $voucher->paid_paisa, $voucher->voucher_date->toDateString(), (string) $voucher->created_by]);
        // 60000 left the cash box and 60000 is in the stock: the delivery charge is in the cost of the goods.
        $this->assertSame([-60000, 60000, 0], [$this->balance($this->shop, '1010'), $this->balance($this->shop, '1200'), $this->balance($this->shop, '2010')]);
        $this->assertSame('5.000', $this->onHand($this->shop, 'মসুর ডাল'));
        $this->assertSame((string) $part->number, $voucher->meta['online_order']);

        $supplier = Party::withoutGlobalScope('business')->where('business_id', $this->shop->id)->sole();
        $this->assertSame([(string) $voucher->party_id, 'পরীক্ষার দোকান'], [(string) $supplier->id, $supplier->name]);
    }

    public function test_nothing_of_the_seller_is_touched_and_the_open_page_goes_on(): void
    {
        $part = $this->wanted($this->bought(5));
        $before = [$this->vouchersOf($this->business), $this->onHand($this->business, 'মসুর ডাল')];
        app()->setLocale('en');
        $request = app('request');
        $this->arrive($part);

        $this->assertSame($before, [$this->vouchersOf($this->business), $this->onHand($this->business, 'মসুর ডাল')]);
        $this->assertSame([(string) $this->business->id, $this->ownerId, 'en'], [(string) CurrentBusiness::id(), (string) Auth::id(), app()->getLocale()]);
        $this->assertSame($request, app('request'));
        $this->assertTrue(Access::allows('commerce.seller.order.update'));

        // The buyer's log names the buyer, never the seller or the seller's network address.
        $logs = AuditLog::query()->where('business_id', $this->shop->id)->where('event', 'like', 'core.purchase.%')->get();
        $this->assertNotEmpty($logs);
        $this->assertSame([(string) $this->buyer->id], $logs->pluck('actor_user_id')->map(fn ($id) => (string) $id)->unique()->all());
        $this->assertSame([null], $logs->pluck('ip')->unique()->all());
    }

    public function test_it_works_from_a_job_with_nobody_signed_in(): void
    {
        $part = $this->wanted($this->bought(5));
        auth()->logout();
        $this->freshAccess();
        $this->assertSame(BuyerEntry::WRITTEN, $this->arrive($part)->state);
        $this->assertNull(CurrentBusiness::id());
        $this->assertNull(Auth::guard('web')->user());
    }

    public function test_the_seller_never_sees_it(): void
    {
        $part = $this->wanted($this->bought(5));
        $this->arrive($part);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertDontSee('করিম স্টোর')->assertDontSee(__('buyer_entries.title'))->assertDontSee('data-buyer-books', false);
        $this->assertStringNotContainsString('buyer_entries', json_encode(array_map(fn ($s) => [$s['key'], $s['table']], ExportSets::business($this->business)['sets'])));
        $this->assertSame(0, AuditLog::query()->where('business_id', $this->business->id)->where('event', 'like', 'core.purchase.%')->count());
    }

    public function test_twice_arrived_is_one_voucher(): void
    {
        $part = $this->wanted($this->bought(5));
        $this->arrive($part);
        BuyerEntries::arrived($part);
        $this->wanted($part, 'expense');
        BuyerEntries::arrived($part);
        $this->assertSame([1, 1, 'purchase'], [$this->vouchersOf($this->shop), BuyerEntry::count(), BuyerEntry::sole()->kind]);
    }

    public function test_nothing_is_written_before_it_arrives_or_when_nobody_asked(): void
    {
        $part = $this->wanted($this->bought(5));
        BuyerEntries::arrived($part);
        $this->assertSame([BuyerEntry::WANTED, 0], [BuyerEntry::sole()->state, $this->vouchersOf($this->shop)]);

        $other = $this->bought(1);
        $other->forceFill(['state' => SellerOrder::DELIVERED])->save();
        BuyerEntries::arrived($other);
        $this->assertSame(1, BuyerEntry::count());
    }

    public function test_the_second_purchase_goes_to_the_same_product_even_after_it_was_renamed(): void
    {
        $this->arrive($this->wanted($this->bought(5)));
        Item::withoutGlobalScope('business')->where('business_id', $this->shop->id)->sole()->forceFill(['name' => 'দেশি মসুর'])->save();
        $this->arrive($this->wanted($this->bought(3)));

        $this->assertSame('8.000', $this->onHand($this->shop, 'দেশি মসুর'));
        $this->assertSame(1, Item::withoutGlobalScope('business')->where('business_id', $this->shop->id)->count());
        $this->assertSame(1, Party::withoutGlobalScope('business')->where('business_id', $this->shop->id)->count());
    }

    public function test_a_product_of_the_same_name_is_used(): void
    {
        $mine = $this->myItem(' মসুর  ডাল ');
        $this->arrive($this->wanted($this->bought(5)));
        $this->assertSame([1, 5.0], [Item::withoutGlobalScope('business')->where('business_id', $this->shop->id)->count(), $mine->refresh()->stockQty()]);
    }

    public function test_a_bag_of_another_size_is_written_in_the_base_unit_with_the_same_money(): void
    {
        $bag = Unit::query()->where('is_base', false)->where('key', 'bag')->first() ?? Unit::query()->where('is_base', false)->firstOrFail();
        // The seller's bag is 30 kg, the buyer's bag of the same rice 50 kg: ৳1,000 for 30 kg does not divide evenly.
        $rice = $this->makeItem('নাজিরশাইল চাল', 300);
        $rice->forceFill(['pack_unit_id' => $bag->id, 'pack_factor' => 30])->save();
        $listing = $this->makeListing($rice, [], ['unit_id' => (string) $bag->id, 'price' => '1000']);
        $mine = $this->myItem('নাজিরশাইল চাল', ['pack_unit_id' => $bag->id, 'pack_factor' => 50]);

        $part = $this->wanted($this->bought(1, ['lines' => [$this->line(7, $listing)]]));
        $this->assertSame(700000, $part->items_paisa);
        $entry = $this->arrive($part);

        $this->assertSame([BuyerEntry::WRITTEN, 210.0], [$entry->state, $mine->refresh()->stockQty()]);
        $this->assertSame([-$part->total_paisa, $part->total_paisa], [$this->balance($this->shop, '1010'), $this->balance($this->shop, '1200')]);

        // One bag back is 30 kg of the buyer's stock.
        BuyerEntries::cameBack($part, [(string) $part->lines()->value('id') => ['qty' => 1000, 'amount_paisa' => 100000]]);
        $this->assertSame([180.0, 100000 - $part->total_paisa], [$mine->refresh()->stockQty(), $this->balance($this->shop, '1010')]);
    }

    public function test_a_new_product_counted_in_another_unit_gets_a_name_of_its_own(): void
    {
        $this->myItem('মসুর ডাল', ['base_unit_id' => Unit::where('key', 'piece')->value('id')]);
        $entry = $this->arrive($this->wanted($this->bought(5)));
        $this->assertSame(BuyerEntry::WRITTEN, $entry->state);
        $names = Item::withoutGlobalScope('business')->where('business_id', $this->shop->id)->orderBy('created_at')->pluck('name')->all();
        $this->assertCount(2, $names);
        $this->assertStringStartsWith('মসুর ডাল (', $names[1]);
    }

    public function test_the_sellers_vat_is_in_the_cost_and_the_buyers_own_vat_changes_nothing(): void
    {
        $this->vatFor($this->business, false);
        $this->vatFor($this->shop, false);
        $part = $this->wanted($this->bought(5));
        $this->assertGreaterThan(0, $part->vat_paisa);
        $entry = $this->arrive($part);
        $this->assertSame([BuyerEntry::WRITTEN, null], [$entry->state, $entry->error]);
        $this->assertSame([-$part->total_paisa, $part->total_paisa], [$this->balance($this->shop, '1010'), $this->balance($this->shop, '1200')]);
    }

    public function test_an_expense_in_the_family_book(): void
    {
        $home = $this->businessOf($this->buyer, 'বাড়ির হিসাব', 'personal');
        $entry = $this->arrive($this->wanted($this->bought(5), 'expense', $home));
        $this->assertSame([BuyerEntry::WRITTEN, 'expense', 60000, 60000], [$entry->state, $entry->voucher->voucher_type, $entry->voucher->total_paisa, $entry->voucher->paid_paisa]);
        $this->assertSame([60000, -60000], [$this->balance($home, '5290'), $this->balance($home, '1010')]);
        $this->assertSame(0, Item::withoutGlobalScope('business')->where('business_id', $home->id)->count());
        $this->assertStringContainsString('মসুর ডাল', (string) $entry->voucher->notes);
    }

    // -------------------------------------------------------------- failing

    public function test_a_right_lost_since_is_kept_as_a_plain_reason_and_can_be_tried_again(): void
    {
        $part = $this->wanted($this->bought(5));
        $mine = Membership::withoutGlobalScope('business')->where('business_id', $this->shop->id)->where('user_id', $this->buyer->id)->sole();
        $mine->forceFill(['status' => Membership::REMOVED])->save();

        $entry = $this->arrive($part);
        $this->assertSame([BuyerEntry::FAILED, __('buyer_entries.errors.not_member', [], 'bn'), 0], [$entry->state, $entry->error, $this->vouchersOf($this->shop)]);
        $this->assertSame((string) $this->business->id, (string) CurrentBusiness::id());

        $mine->forceFill(['status' => Membership::ACTIVE])->save();
        $this->actingAs($this->buyer);
        $url = route('account.order_books.retry', [$part->shopOrder->number, $part->number]);
        $this->post($url)->assertRedirect()->assertSessionHas('status', __('buyer_entries.done'));
        $this->assertSame([BuyerEntry::WRITTEN, null, 1], [$entry->refresh()->state, $entry->error, $this->vouchersOf($this->shop)]);
        $this->post($url)->assertRedirect();
        $this->assertSame(1, $this->vouchersOf($this->shop));
    }

    public function test_an_unexpected_fault_stops_nobody(): void
    {
        $part = $this->wanted($this->bought(5));
        // The voucher engine refuses it after the product and the party were made.
        config(['hisabdali.vouchers.max_lines' => 1]);
        $entry = $this->arrive($part);
        $this->assertSame([BuyerEntry::FAILED, __('vouchers.errors.too_many_lines', ['max' => 1], 'bn')], [$entry->state, $entry->error]);
        // Nothing half done: no product, no party.
        $this->assertSame(0, Item::withoutGlobalScope('business')->where('business_id', $this->shop->id)->count());
        $this->assertSame(0, Party::withoutGlobalScope('business')->where('business_id', $this->shop->id)->count());

        // Something nobody thought of: general words, and the seller's page still goes on.
        config(['hisabdali.vouchers.max_lines' => 100, 'hisabdali.vouchers.types.purchase' => \stdClass::class, 'hisabdali.buyer_entries.new_item_category' => 'none']);
        ProductCategory::query()->whereKey($this->item->category_id)->update(['status' => ProductCategory::ARCHIVED]);
        BuyerEntries::arrived($part);
        $this->assertSame(__('buyer_entries.errors.unknown', [], 'bn'), $entry->refresh()->error);
        $this->assertSame((string) $this->business->id, (string) CurrentBusiness::id());
    }

    // -------------------------------------------------------------- returns

    public function test_goods_back_are_a_purchase_return_for_the_money_that_came(): void
    {
        $part = $this->wanted($this->bought(5));
        $entry = $this->arrive($part);
        $line = (string) $part->lines()->value('id');

        BuyerEntries::cameBack($part, [$line => ['qty' => 2000, 'amount_paisa' => 22000]]);
        $return = BuyerEntryReturn::sole();
        $this->assertSame([BuyerEntryReturn::DONE, null, 'purchase_return', 22000], [$return->state, $return->error, $return->voucher->voucher_type, $return->voucher->total_paisa]);
        $this->assertSame([-38000, '3.000', BuyerEntry::WRITTEN], [$this->balance($this->shop, '1010'), $this->onHand($this->shop, 'মসুর ডাল'), $entry->refresh()->state]);

        // The rest back, with ৳50 more (the delivery charge) than the goods cost.
        BuyerEntries::cameBack($part, [$line => ['qty' => 3000, 'amount_paisa' => 38000]]);
        $this->assertSame([0, '0.000', BuyerEntry::REVERSED, 0], [$this->balance($this->shop, '1010'), $this->onHand($this->shop, 'মসুর ডাল'), $entry->refresh()->state, $this->balance($this->shop, '1200')]);
        $this->assertSame(-5000, $this->balance($this->shop, '4090'));
        $this->assertSame((string) $this->business->id, (string) CurrentBusiness::id());
    }

    public function test_money_back_for_an_expense(): void
    {
        $part = $this->wanted($this->bought(5), 'expense');
        $this->arrive($part);
        BuyerEntries::cameBack($part, [(string) $part->lines()->value('id') => ['qty' => 5000, 'amount_paisa' => 55000]]);
        $this->assertSame([-5000, 60000, -55000, BuyerEntry::REVERSED], [$this->balance($this->shop, '1010'), $this->balance($this->shop, '5290'), $this->balance($this->shop, '4090'), BuyerEntry::sole()->state]);
    }

    public function test_a_return_before_it_was_written_waits(): void
    {
        $part = $this->bought(5);
        $part->forceFill(['state' => SellerOrder::DELIVERED])->save();
        $line = (string) $part->lines()->value('id');
        BuyerEntries::cameBack($part, [$line => ['qty' => 2000, 'amount_paisa' => 22000]]);
        $this->assertSame(BuyerEntryReturn::WAITING, BuyerEntryReturn::sole()->state);

        BuyerEntries::writeNow($part, (string) $this->shop->id, 'purchase', (string) $this->buyer->id);
        $this->assertSame([BuyerEntryReturn::DONE, '3.000', -38000], [BuyerEntryReturn::sole()->state, $this->onHand($this->shop, 'মসুর ডাল'), $this->balance($this->shop, '1010')]);
    }

    public function test_everything_back_before_it_was_written_writes_nothing(): void
    {
        $part = $this->wanted($this->bought(5));
        $part->forceFill(['state' => SellerOrder::DELIVERED])->save();
        BuyerEntries::cameBack($part, [(string) $part->lines()->value('id') => ['qty' => 5000, 'amount_paisa' => 55000]]);
        BuyerEntries::arrived($part);
        $this->assertSame([BuyerEntry::REVERSED, 0], [BuyerEntry::sole()->state, $this->vouchersOf($this->shop)]);
    }

    public function test_goods_the_buyer_sold_already_cannot_be_taken_out_and_he_is_told_why(): void
    {
        $part = $this->wanted($this->bought(5));
        $entry = $this->arrive($part);
        Voucher::withoutGlobalScope('business')->whereKey($entry->voucher_id)->update(['status' => Voucher::REVERSED]);
        BuyerEntries::cameBack($part, [(string) $part->lines()->value('id') => ['qty' => 2000, 'amount_paisa' => 22000]]);
        $return = BuyerEntryReturn::sole();
        $this->assertSame([BuyerEntryReturn::FAILED, __('buyer_entries.errors.changed_by_hand', [], 'bn')], [$return->state, $return->error]);
    }

    // ---------------------------------------------------------------- pages

    public function test_write_it_now_from_the_order_page(): void
    {
        $part = $this->bought(5);
        $url = route('account.order_books.store', [$part->shopOrder->number, $part->number]);
        $book = $this->shop->id.':expense';

        // Not the seller, not a visitor, not before it arrived.
        $this->post($url, ['book' => $this->business->id.':expense'])->assertNotFound();
        $this->actingAs($this->buyer);
        $this->post($url, ['book' => $book])->assertNotFound();
        $part->forceFill(['state' => SellerOrder::DELIVERED, 'delivered_at' => now()])->save();
        $this->post($url, ['book' => $this->business->id.':expense'])->assertSessionHasErrors('book');
        $this->post($url, [])->assertSessionHasErrors('book');

        $html = view('buyer_entries::partials.part', ['part' => $part->fresh()])->render();
        $this->assertStringContainsString($book, $html);

        $this->post($url, ['book' => $book])->assertRedirect()->assertSessionHas('status', __('buyer_entries.done'));
        $entry = BuyerEntry::sole();
        $this->assertSame([BuyerEntry::WRITTEN, 'expense'], [$entry->state, $entry->kind]);

        $html = view('buyer_entries::partials.part', ['part' => $part->fresh()])->render();
        $this->assertStringContainsString($entry->voucher->number, $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->get($entry->voucherUrl())->assertOk()->assertSee($entry->voucher->number);

        auth()->logout();
        $this->assertSame('', trim(view('buyer_entries::partials.part', ['part' => $part->fresh()])->render()));
        $this->post($url, ['book' => $book])->assertRedirect(route('login'));
    }

    public function test_the_page_says_where_it_will_go_and_what_went_wrong(): void
    {
        $this->withViewErrors([]);
        $part = $this->wanted($this->bought(5));
        $this->actingAs($this->buyer);
        $this->assertStringContainsString(e(__('buyer_entries.will_write', ['business' => 'করিম স্টোর', 'kind' => __('buyer_entries.kinds.purchase')])), view('buyer_entries::partials.part', ['part' => $part->fresh()])->render());

        BuyerEntry::query()->update(['state' => BuyerEntry::FAILED, 'error' => 'কারণটা এই']);
        $part->forceFill(['state' => SellerOrder::DELIVERED])->save();
        $html = view('buyer_entries::partials.part', ['part' => $part->fresh()])->render();
        $this->assertStringContainsString('কারণটা এই', $html);
        $this->assertStringContainsString('/books/retry', $html);

        $part->forceFill(['state' => SellerOrder::CANCELLED])->save();
        $this->assertSame('', trim(view('buyer_entries::partials.part', ['part' => $part->fresh()])->render()));
    }

    public function test_the_sellers_pickup_and_the_buyers_purchase_side_by_side(): void
    {
        $part = $this->wanted($this->bought(5, ['method' => 'pickup']));
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $part = SellerOrders::pickedUp($this->business, $part, (string) array_key_first(MoneyAccounts::options()), $this->ownerId);
        BuyerEntries::arrived($part);

        $this->assertSame([55000, -55000], [$this->balance($this->business, '1010'), $this->balance($this->shop, '1010')]);
        $this->assertSame(['95.000', '5.000'], [$this->onHand($this->business, 'মসুর ডাল'), $this->onHand($this->shop, 'মসুর ডাল')]);
    }

    /** @param array<string, mixed> $over */
    private function myItem(string $name, array $over = []): Item
    {
        $item = new Item;
        $item->forceFill(array_replace([
            'business_id' => $this->shop->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => $this->item->category_id,
            'base_unit_id' => $this->kg(), 'track_stock' => true, 'status' => Item::ACTIVE,
        ], $over))->save();

        return $item;
    }

    private function vatFor(Business $business, bool $inclusive): void
    {
        $rate = new VatRate;
        $rate->forceFill(['business_id' => $business->id, 'name' => 'সাধারণ', 'kind' => 'standard', 'percent' => 15, 'active' => true])->save();
        $business->forceFill(['settings' => array_replace((array) $business->settings, ['bin' => '0001234560101', 'vat' => [
            'enabled' => true, 'registration' => 'registered', 'prices_include_vat' => $inclusive, 'purchase_vat' => true, 'default_rate_id' => (string) $rate->id,
        ]])])->save();
    }
}
