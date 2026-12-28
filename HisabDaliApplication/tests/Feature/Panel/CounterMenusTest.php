<?php

namespace Tests\Feature\Panel;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Panel\PanelMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Batch 39 (M64, M65, M66): every entry of the menu and of the dashboard of these shops opens; an agent has no pages of selling until sales (M12) are on. Added by hand (batch 39). */
class CounterMenusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
    }

    /** @param list<string> $modules */
    private function shop(string $type, array $modules): Business
    {
        ['business' => $b] = $this->signInOwner($type);
        BusinessModule::query()->where('business_id', $b->getKey())->whereNotIn('module', $modules)->update(['enabled' => false]);

        foreach ($modules as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $b->getKey(), 'module' => $module], ['enabled' => true]);
        }

        return $b->fresh();
    }

    /** @return list<string> keys of the entries that are built; each opens */
    private function opens(Business $b): array
    {
        $keys = [];

        foreach (collect(PanelMenu::groups($b))->pluck('items')->flatten(1) as $item) {
            $item['soon'] || $keys[] = $item['key'];
            $this->assertContains($this->get($item['url'])->getStatusCode(), [200, 302], $item['key'].' '.$item['url']);
        }

        $html = (string) $this->get('/panel')->assertOk()->getContent();
        $this->assertStringNotContainsString('mfs_floats.', strip_tags($html));

        return $keys;
    }

    public function test_an_agent_of_mobile_banking(): void
    {
        $keys = $this->opens($this->shop('mfs_agent', ['M65', 'M41']));
        $this->assertSame([], array_diff(['mfs_floats', 'mfs_entries', 'mfs_commissions', 'mfs_days', 'mfs_recharges', 'cashbook', 'expenses', 'money_accounts'], $keys));
        $this->assertSame([], array_intersect(['sales', 'collections', 'quotations', 'purchases', 'supplier_payments', 'dues_age', 'price_lists'], $keys));
    }

    public function test_an_agent_who_sells_goods_too(): void
    {
        $keys = $this->opens($this->shop('mfs_agent', ['M65', 'M41', 'M09', 'M11', 'M12']));
        $this->assertSame([], array_diff(['mfs_floats', 'sales', 'collections', 'quotations', 'purchases'], $keys));
    }

    public function test_a_shop_of_books_and_one_of_building_materials(): void
    {
        $keys = $this->opens($this->shop('books', ['M66', 'M09', 'M11', 'M12', 'M14']));
        $this->assertSame([], array_diff(['book_goods', 'school_orders', 'small_goods', 'items', 'stock', 'pos', 'sales', 'purchases'], $keys));
        $keys = $this->opens($this->shop('hardware', ['M64', 'M09', 'M11', 'M12', 'M14']));
        $this->assertSame([], array_diff(['build_goods', 'build_quotes', 'price_changes', 'site_credits', 'site_deliveries', 'sales', 'quotations'], $keys));
        // Another type of shop has none of them.
        $keys = $this->opens($this->shop('retail', ['M09', 'M11', 'M12', 'M14']));
        $this->assertSame([], array_intersect(['book_goods', 'school_orders', 'small_goods', 'price_changes', 'build_quotes', 'mfs_floats'], $keys));
        $this->assertContains('dues_age', $keys);
    }
}
