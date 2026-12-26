<?php

namespace App\Modules\FeedDealers\Tests;

use App\Models\Voucher;
use App\Modules\FeedDealers\Database\Seeders\FeedDealersDemo;
use App\Modules\FeedDealers\Models\FeedDealer;
use App\Modules\FeedDealers\Support\Dealers;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\Loans\Support\Loans;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\SetOffs\Support\SetOffs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M57.06 Bags on credit, and the three accounts with a dealer out of the ledger. Added by hand (batch 35). */
class DealerMoneyTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup {
        setUp as farmSetUp;
    }

    private FeedDealer $dealer;

    protected function setUp(): void
    {
        $this->farmSetUp();
        $this->seedDealer();
    }

    protected function farmType(): string
    {
        return 'poultry';
    }

    private function seedDealer(): void
    {
        $this->dealer = Dealers::add($this->business, ['party_name' => 'করিম ফিড', 'takes_birds' => true, 'credit_limit_paisa' => 5000000], (string) $this->user->id);
    }

    public function test_bags_into_the_store_and_the_same_form_twice(): void
    {
        $key = (string) Str::uuid();
        $this->get(route('panel.feed_dealers.feed', $this->dealer->party_id))->assertOk()->assertSee('স্টোরে রাখলাম')->assertDontSee('সোজা এক ব্যাচে দিলাম');
        $this->take(['form_key' => $key, 'item_name' => 'ব্রয়লার স্টার্টার', 'bags' => '১০', 'rate' => '৩,২৭৫'])->assertSessionHasNoErrors();
        $this->take(['form_key' => $key, 'item_name' => 'ব্রয়লার স্টার্টার', 'bags' => '১০', 'rate' => '৩,২৭৫'])->assertSessionHasNoErrors();
        $item = Item::query()->sole();
        $this->assertSame([500.0, 'ব্রয়লার স্টার্টার', 3275000, 1], [$this->stock($item), $item->name, Dealers::account($this->business, (string) $this->dealer->party_id)['goods'], Voucher::query()->ofType('purchase')->count()]);

        // A bag of another size: by the kilo, and still the sum he told.
        $this->take(['item_id' => $item->id, 'bags' => '3', 'bag_kg' => '35', 'rate' => '1999.99'])->assertSessionHasNoErrors();
        $this->assertSame([605.0, 3275000 + 599997], [$this->stock($item), Dealers::account($this->business, (string) $this->dealer->party_id)['goods']]);
        $this->take(['item_name' => 'গামবোরো টিকা', 'kind' => 'medicine', 'bags' => '2', 'bag_kg' => '', 'rate' => '450'])->assertSessionHasNoErrors();
        $this->assertSame(3275000 + 599997 + 90000, Dealers::account($this->business, (string) $this->dealer->party_id)['goods']);
        $this->assertSame(0, $this->balance('5981'), 'Feed in the store is no cost yet.');

        $this->take([])->assertSessionHasErrors(['bags', 'rate', 'item_id']);
        $this->take(['item_name' => 'x', 'bags' => '1', 'bag_kg' => '0', 'rate' => '5'])->assertSessionHasErrors('bag_kg');
    }

    public function test_bags_of_a_feed_kept_by_the_maund_come_in_by_weight(): void
    {
        $item = $this->feed('ভুট্টা', '1', '2000');
        $item->forceFill(['base_unit_id' => \App\Models\Unit::query()->where('key', 'maund')->value('id')])->save();
        // 20 bags of 50 kg are 1,000 kg, that is 25 maund.
        $this->take(['item_id' => $item->id, 'bags' => '২০', 'rate' => '২,৩৩৩.৩৩'])->assertSessionHasNoErrors();
        $this->assertSame([26.0, 4666660], [$this->stock($item), Dealers::account($this->business, (string) $this->dealer->party_id)['goods']]);
    }

    public function test_bags_straight_to_a_flock_are_its_cost_at_once(): void
    {
        $flock = $this->hens(1000);
        $this->take(['to' => 'flock', 'batch_id' => $flock->id, 'item_name' => 'গ্রোয়ার', 'bags' => '2', 'rate' => '3000'])->assertSessionHasNoErrors();
        $record = LivestockRecord::query()->where('kind', 'feed')->sole();
        $this->assertSame([100.0, 600000, 600000, 600000], [$record->qty, $record->cost_paisa, $this->balance('5981', null, (string) $flock->operation_id), Dealers::account($this->business, (string) $this->dealer->party_id)['goods']]);
        $this->take(['to' => 'flock', 'batch_id' => (string) Str::uuid(), 'bags' => '2', 'rate' => '3000'])->assertSessionHasErrors('batch_id');
        $this->take(['to' => 'flock', 'kind' => 'medicine', 'batch_id' => $flock->id, 'bags' => '2', 'rate' => '3000'])->assertSessionHasErrors('kind');
        $rows = Dealers::statement($this->business, (string) $this->dealer->party_id);
        $this->assertSame([[(string) $flock->id => 'প্রথম ব্যাচ'], 600000], [$rows[0]['flocks'], $rows[0]['left']]);
    }

    public function test_everything_with_a_dealer_in_order_and_who_sees_the_dadon(): void
    {
        $party = (string) $this->dealer->party_id;
        $flock = $this->hens(1000);
        $this->trade('buy', $flock, ['heads' => 1000, 'amount_paisa' => 4000000], ['counted' => true, 'pay' => 'due', 'party_id' => $party, 'done_on' => '2026-12-01']);
        $loan = Loans::create($this->business, ['loan_kind' => 'dadan_taken', 'party_id' => $party, 'started_on' => '2026-12-05', 'amount_paisa' => 2000000, 'account_id' => $this->account('1010')], (string) $this->user->id);
        PurchaseBook::payment($this->business, ['party_id' => $party, 'voucher_date' => '2026-12-10', 'payments' => [['account_id' => $this->account('1010'), 'amount' => '10000']]], (string) $this->user->id);
        $wrong = $this->trade('sale', $flock, ['heads' => 1, 'amount_paisa' => 100], ['pay' => 'due', 'party_id' => $party, 'done_on' => '2026-12-19']);
        \App\Modules\LivestockBooks\Support\Trades::undo($wrong, 'ভুল লেখা হয়েছে', (string) $this->user->id);
        $this->trade('sale', $flock, ['heads' => 400, 'qty' => '700', 'amount_paisa' => 7000000], ['pay' => 'part', 'paid_paisa' => 1000000, 'party_id' => $party, 'done_on' => '2026-12-20']);
        SetOffs::write($this->business, $party, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'goods_paisa' => 3000000, 'loans' => [$loan->operation_id => 500000]], (string) $this->user->id);

        $this->assertSame(['left' => -1000000, 'goods' => 0, 'dadon' => 1500000, 'owes_us' => 2500000], Dealers::account($this->business, $party));
        $rows = Dealers::statement($this->business, $party);
        $this->assertSame(['livestock_purchase', 'loan_received', 'supplier_payment', 'livestock_sale', 'party_set_off'], array_column($rows, 'type'));
        $this->assertSame([4000000, 6000000, 5000000, -1000000, -1000000], array_column($rows, 'left'));

        $this->get(route('panel.feed_dealers.show', $party))->assertOk()->assertSee('দাদন বাকি')->assertSee('সব মিলিয়ে পাবো')->assertSee('৳১০,০০০.০০')->assertSee(route('panel.set_offs.create', ['party' => $party]), false);
        $this->get(route('panel.feed_dealers.show', [$party, 'flock' => $flock->id]))->assertOk()->assertDontSee('টাকা নিলাম');
        $this->get(route('panel.feed_dealers.index'))->assertOk()->assertSee('করিম ফিড')->assertSee('৳২৫,০০০.০০');
        $this->assertStringContainsString('পাবো ৳১০,০০০.০০', Dealers::options($this->business)[$party]);
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.feed_dealers.show', [$party, 'export' => $format]))->assertOk();
        }

        // A helper who may see dealers but no loans.
        $this->signInStaff($this->business, 'data_entry');
        $role = \App\Models\Membership::withoutGlobalScope('business')->where('user_id', auth()->id())->first()->role;
        $role->syncPermissions(['agri.livestock.unit.view', 'agri.livestock.dealer.view']);
        $this->freshAccess();
        $this->get(route('panel.feed_dealers.show', $party))->assertOk()->assertDontSee('দাদন বাকি')->assertDontSee('ঋণ')->assertDontSee('২০,০০০')->assertDontSee(route('panel.set_offs.create'), false);
        $this->get(route('panel.feed_dealers.index'))->assertOk()->assertDontSee('দাদন বাকি');
        $this->get(route('panel.feed_dealers.create'))->assertForbidden();
        $this->get(route('panel.feed_dealers.feed', $party))->assertForbidden();
    }

    public function test_the_demo_and_the_hint_when_a_flock_is_over(): void
    {
        FeedDealer::query()->delete();
        $flock = $this->hens(1000);
        \App\Modules\PoultryFlocks\Models\PoultryFlock::query()->exists() || (new \App\Modules\PoultryFlocks\Models\PoultryFlock)->forceFill(['business_id' => $this->business->id, 'livestock_batch_id' => $flock->id, 'use' => 'broiler'])->save();
        FeedDealersDemo::fill($this->business, (string) $this->user->id);
        FeedDealersDemo::fill($this->business, (string) $this->user->id);
        $dealer = FeedDealer::query()->sole();
        $this->assertSame(['left' => 1960000 + 2500000 - 305000, 'goods' => 1960000, 'dadon' => 2500000, 'owes_us' => 305000], Dealers::account($this->business, (string) $dealer->party_id));
        $this->get(route('panel.feed_dealers.index'))->assertOk()->assertDontSee('প্রথম ব্যাচ শেষ হয়েছে');
        $this->get(route('panel.poultry_flocks.finish', $flock))->assertOk()->assertSee(route('panel.feed_dealers.index'), false);
        \App\Modules\Livestock\Support\Batches::finish($flock->load(['operation', 'unit.asset']), '2026-12-22', 'বাকিগুলো গোনায় ভুল', (string) $this->user->id);
        $this->get(route('panel.feed_dealers.index'))->assertOk()->assertSee('প্রথম ব্যাচ শেষ হয়েছে');
    }

    /** @param array<string, mixed> $data */
    private function take(array $data): TestResponse
    {
        return $this->post(route('panel.feed_dealers.feed.store', $this->dealer->party_id), $data + ['form_key' => (string) Str::uuid(), 'to' => 'store', 'kind' => 'feed', 'bag_kg' => '৫০', 'done_on' => '2026-12-21']);
    }
}
