<?php

namespace App\Modules\FeedGoods\Tests;

use App\Models\Voucher;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\CompanyDues\Support\Targets;
use App\Modules\FarmerCredits\Support\FarmerBook;
use App\Modules\FeedGoods\Database\Seeders\FeedShopDemoSeeder;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M60 The demo shop fills once and its pages open. Added by hand (batch 36). */
class FeedShopDemoTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup;

    public function test_the_demo_is_filled_once_and_every_page_of_it_opens(): void
    {
        \Illuminate\Support\Facades\Storage::fake((string) config('hisabdali.documents.disk'));
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(FeedShopDemoSeeder::class);
        $shop = FeedShopDemoSeeder::business();
        $count = fn () => [FeedGood::query()->withoutGlobalScopes()->where('business_id', $shop->id)->count(), Voucher::query()->withoutGlobalScopes()->where('business_id', $shop->id)->count()];
        $first = $count();
        $this->assertSame(6, $first[0]);
        $this->seed(FeedShopDemoSeeder::class);
        $this->assertSame($first, $count());

        $this->asMember($this->user, $shop);
        $accounts = Companies::accounts($shop, Companies::all($shop));
        // 40 + 20 bags 38 days ago with 30 days to pay, less ৳1,00,000 paid: ৳80,000 of it is late.
        $this->assertContains(8000000, array_column($accounts, 'late'));
        $this->assertCount(1, Targets::running($shop));
        // What a new feed shop has on by itself: goods, buying and selling.
        $this->assertSame([true, true, true], array_map(fn (string $m) => ModuleSwitch::on($shop, $m), ['core.inventory', 'core.purchase', 'core.sales']));

        // Batch 37: one lot over, one that soon will be, one licence paper.
        $this->assertSame(['over' => 1, '30' => 1], array_slice(\App\Modules\ExpiryWatch\Support\Watch::counts($shop, [], '2026-12-22'), 0, 2, true));
        $this->assertSame(['ok', 'missing', 'missing'], array_column(\App\Modules\Licences\Support\LicenceList::rows($shop), 'state'));

        foreach (['panel.expiry_watch.index', 'panel.licences.index', 'panel.home', 'panel.feed_goods.index', 'panel.feed_goods.lots', 'panel.company_dues.index'] as $page) {
            $this->clean($this->get(route($page)));
        }

        foreach (FeedGood::query()->withoutGlobalScopes()->where('business_id', $shop->id)->pluck('item_id') as $id) {
            $this->clean($this->get(route('panel.feed_goods.show', $id)))->assertSee('নমুনা');
        }

        foreach (Companies::options($shop) as $id => $name) {
            $this->clean($this->get(route('panel.company_dues.show', $id)))->assertSee($name);
        }
    }

    /** The migrations of batch 36 taken back and made again: the shop, its items, dues and sales are still there. */
    public function test_new_tables_take_the_demo_shop_as_it_is_and_no_money_is_written_twice(): void
    {
        \Illuminate\Support\Facades\Storage::fake((string) config('hisabdali.documents.disk'));
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(FeedShopDemoSeeder::class);
        $shop = FeedShopDemoSeeder::business();
        $rows = fn (string $table) => DB::table($table)->where('business_id', $shop->id)->count();
        $books = fn () => [$rows('vouchers'), $rows('parties'), $rows('items'), $rows('lots'), $rows('stock_movements'), DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $shop->id)->groupBy('a.code')->orderBy('a.code')->selectRaw('a.code, sum(l.debit - l.credit) as net')->pluck('net', 'code')->all()];
        $ours = fn () => array_map($rows, ['feed_goods', 'company_terms', 'company_targets', 'farmer_farms', 'farmer_batches', 'farmer_batch_sales']);
        $days = fn () => FarmerBook::days($shop)['sums'];
        [$before, $had, $due] = [$books(), $ours(), $days()];
        $this->assertSame([6, 2, 1, 2, 2, 3], $had);
        $this->assertGreaterThan(0, (int) $before[5]['1010'], 'The demo cash is not below zero.');

        // Only what goes first when it is taken back, then all of it.
        foreach ([['company_bonuses', 'company_targets', 'company_terms'], ['company_bonuses', 'company_targets', 'company_terms', 'feed_goods', 'farmer_batch_sales', 'farmer_batch_days', 'farmer_batches', 'farmer_farms']] as $gone) {
            foreach ($gone as $table) {
                DB::table($table)->delete();
            }

            $this->seed(FeedShopDemoSeeder::class);
            $this->seed(FeedShopDemoSeeder::class);
            $this->assertSame([$before, $had, $due], [$books(), $ours(), $days()]);
        }
    }
}
