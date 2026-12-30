<?php

namespace App\Modules\ModuleRegistry\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Billing\Models\BillingPriceRule;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Prices;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\BusinessTypes\Database\Seeders\BusinessTypeSeeder;
use App\Modules\BusinessTypes\Models\BusinessType;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\ModuleRegistry\Support\ModuleSettings;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Site\BusinessGuide;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M31.03 What the owner can switch and set, for every type of business. Added by hand (batch 49). */
class ModulesOfBusinessTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        $this->business = $this->signInOwner()['business'];
    }

    private function isOn(string $code, ?Business $b = null): bool
    {
        ModuleSwitch::flush();

        return ModuleSwitch::on($b ?? $this->business->fresh(), $code);
    }

    private function press(string $code, bool $on, array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->put(route('panel.modules.update', $code), ['on' => $on ? '1' : '0', 'version' => (string) $this->business->fresh()->config_version, 'confirm_dependencies' => '1'] + $more);
    }

    public function test_every_type_opens_and_offers_only_what_is_built_and_has_a_switch(): void
    {
        $built = PlatformModule::query()->where('status', PlatformModule::BUILT)->where('always_on', false)->pluck('key')->all();

        foreach (array_column(BusinessGuide::all(), 'code') as $type) {
            $codes = BusinessGuide::moduleCodes($type);
            DB::table('businesses')->where('id', $this->business->id)->update(['type' => $type]);
            DB::table('business_modules')->where('business_id', $this->business->id)->delete();
            foreach ([...$codes['own'], ...$codes['signup'], ...$codes['optional']] as $code) {
                BusinessModule::query()->updateOrCreate(['business_id' => $this->business->id, 'module' => $code], ['enabled' => ! in_array($code, $codes['optional'], true)]);
            }
            ModuleSwitch::flush();
            $business = $this->business->fresh();
            $offered = array_keys(BusinessModules::offered($business));

            $this->assertSame([], array_diff($offered, $built), $type);
            $this->assertSame([], array_intersect($offered, ['M16', 'M17', 'M18', 'M19', 'M21', 'M41', ...PlatformModuleSeeder::ALWAYS_ON]), $type);
            $this->assertSame([], array_diff(array_diff([...$codes['signup'], ...$codes['optional']], ['M16', 'M17', 'M18', 'M19', 'M21', 'M41', ...PlatformModuleSeeder::ALWAYS_ON]), $offered), $type);
            $this->assertSame(match ($type) {
                'farm' => ['M07', 'M08'], 'transport' => ['M38'], default => [] }, array_values(array_intersect($codes['own'], $offered)), $type);

            $page = $this->get(route('panel.modules.index'));
            $page->assertOk()->assertDontSee('business_modules.')->assertSee('এগুলো চালুই থাকে');
        }
    }

    public function test_every_offered_part_has_words_in_both_languages(): void
    {
        $codes = array_unique(array_merge((array) config('hisabdali.business.owner_modules'), ...array_map(fn (string $t) => [...BusinessGuide::moduleCodes($t)['signup'], ...BusinessGuide::moduleCodes($t)['optional']], array_column(BusinessGuide::all(), 'code'))));

        foreach (array_diff($codes, array_keys(ModuleCatalog::PART_OF), ['M41']) as $code) {
            foreach (['bn', 'en'] as $locale) {
                $this->assertTrue(__('business_modules.about.'.$code, [], $locale) !== 'business_modules.about.'.$code, $code.' '.$locale);
            }
        }

        BusinessModules::switch($this->business, 'M34', true, null, true);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        foreach ([route('panel.modules.index'), route('panel.modules.ask', 'M15'), route('panel.modules.ask', 'M34'), route('panel.modules.ask', 'M36'), route('panel.modules.settings', 'M09'), route('panel.modules.settings', 'M11')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/business_modules\.[a-z]/', strip_tags($html), $url);
        }
    }

    public function test_the_online_shop_goes_on_and_the_application_can_be_sent(): void
    {
        Storage::fake('local');
        $this->get(route('panel.seller.show'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('অনলাইনে বিক্রি (Seller Center)')->assertSee('অফার ও কুপন');
        $this->get(route('panel.modules.ask', 'M15'))->assertOk()->assertSee('বিক্রেতা হিসেবে আবেদন করুন')->assertSee('কাগজপত্র ও মেয়াদ');
        $this->press('M15', true)->assertRedirect(route('panel.modules.index'))->assertSessionHas('success');
        $this->assertTrue($this->isOn('M15') && $this->isOn('M34'));

        $this->get(route('panel.modules.index'))->assertOk()->assertSee(route('panel.seller.show'));
        $this->get(route('panel.seller.show'))->assertOk();
        $this->put(route('panel.seller.update'), $this->details() + ['papers' => ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300), 'nid_front' => $this->pdf('front'), 'nid_back' => $this->pdf('back')]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('seller_profiles', 1);

        // Papers stay while the shop stands on them.
        $this->press('M34', false)->assertSessionHas('error', __('business_modules.needed', ['name' => ModuleCatalog::name('M34'), 'modules' => ModuleCatalog::name('M15')]));
        $this->assertTrue($this->isOn('M34'));
        $this->press('M15', false)->assertSessionHas('success');
        $this->get(route('panel.seller.show'))->assertRedirect(route('panel.home'));
        $this->assertDatabaseCount('seller_profiles', 1);
    }

    public function test_the_ai_is_off_at_the_start_and_only_goes_on_when_it_is_connected(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertDontSee(route('panel.ai_drafts.create'));
        $this->get(route('panel.ai_drafts.create'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('নিজে সম্মতি দিলে');

        app()->detectEnvironment(fn () => 'production');
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('AI এখনো সংযুক্ত হয়নি')->assertDontSee(route('panel.modules.ask', 'M36'));
        $this->get(route('panel.modules.ask', 'M36'))->assertRedirect(route('panel.modules.index'));
        $refused = BusinessModules::switch($this->business, 'M36', true, null, true);
        app()->detectEnvironment(fn () => 'testing');
        $this->assertSame([false, 'ai'], [$refused['done'], $refused['why']]);
        $this->assertFalse($this->isOn('M36'));

        $this->get(route('panel.modules.ask', 'M36'))->assertOk()->assertSee('নিজে সম্মতি দিলে');
        $this->press('M36', true)->assertSessionHas('success');
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.ai_drafts.create'));
        $this->get(route('panel.ai_drafts.create'))->assertOk();
    }

    public function test_the_farm_advice_goes_on_without_the_ai(): void
    {
        $farm = $this->signInOwner('farm')['business'];
        $this->assertNotContains('M36', BusinessModules::state($farm, 'M27')['needs']);
        $this->assertTrue(BusinessModules::switch($farm, 'M27', true, null, true)['done']);
        $this->assertSame([true, false], [$this->isOn('M27', $farm), $this->isOn('M36', $farm)]);
        $this->get(route('panel.farm_knowledge.index'))->assertOk();
        $this->get(route('panel.crop_photos.index'))->assertOk();
    }

    public function test_a_page_opened_before_somebody_elses_change_is_refused(): void
    {
        $this->assertSame(1, (int) $this->business->fresh()->config_version);
        $this->press('M79', true)->assertSessionHas('success');
        $this->assertSame(2, (int) $this->business->fresh()->config_version);

        // The second tab still has the first number.
        $this->put(route('panel.modules.update', 'M33'), ['on' => '1', 'version' => '1'])->assertSessionHas('error', __('business_modules.version'));
        $this->assertFalse($this->isOn('M33'));
        // The same press twice changes nothing and says nothing wrong; one audit row, one step of the number.
        $this->put(route('panel.modules.update', 'M79'), ['on' => '1', 'version' => '১'])->assertSessionHas('success');
        $this->assertSame([2, 1], [(int) $this->business->fresh()->config_version, AuditLog::query()->withoutGlobalScopes()->where('event', 'core.registry.module.enabled')->count()]);
        $this->put(route('panel.modules.settings.update', 'M09'), ['version' => '1', 'settings' => ['allow_negative_stock' => '1']])->assertSessionHas('error', __('business_modules.version'));
        $this->assertFalse(StockSettings::allowsNegative($this->business->fresh()));
    }

    public function test_a_suspended_business_changes_nothing(): void
    {
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'suspended']);
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('ব্যবসাটা এখন স্থগিত')->assertDontSee('/panel/modules/M', false);
        $this->press('M33', true)->assertSessionHas('error', __('business_modules.suspended'));
        $this->put(route('panel.modules.settings.update', 'M09'), ['version' => '1', 'settings' => ['allow_negative_stock' => '1']])->assertSessionHas('error');
        $this->assertSame([false, 1], [$this->isOn('M33'), (int) $this->business->fresh()->config_version]);
    }

    public function test_a_pilot_district_and_a_chosen_business(): void
    {
        $module = PlatformModule::query()->where('key', 'M33')->firstOrFail();
        PlatformModule::query()->where('key', 'M33')->update(['rollout' => 'pilot', 'pilot_districts' => json_encode(['sylhet'])]);
        ModuleCatalog::flush();
        $this->assertArrayNotHasKey('M33', BusinessModules::offered($this->business));
        // QR needs assets, and says so.
        $this->press('M35', true)->assertSessionHas('error');

        PlatformModule::query()->where('key', 'M33')->update(['pilot_districts' => json_encode(['dhaka'])]);
        ModuleCatalog::flush();
        $this->assertArrayHasKey('M33', BusinessModules::offered($this->business));

        PlatformModule::query()->where('key', 'M33')->update(['pilot_districts' => json_encode([])]);
        DB::table('module_pilot_businesses')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'module_id' => $module->id, 'business_id' => $this->business->id, 'created_at' => now(), 'updated_at' => now()]);
        ModuleCatalog::flush();
        $this->press('M33', true)->assertSessionHas('success');
        $this->get(route('panel.assets.index'))->assertOk();
    }

    public function test_off_closes_page_link_notice_and_job_and_a_type_without_the_part_goes_on(): void
    {
        $this->press('M34', true)->assertSessionHas('success');
        $this->press('M33', true)->assertSessionHas('success');
        $this->get(route('panel.documents.index'))->assertOk()->assertSee(route('panel.assets.index'));
        $this->assertSame(1, Notify::send($this->business, null, 'asset.service_due', ['title' => 'x', 'body' => 'y']));

        $this->press('M34', false)->assertSessionHas('success');
        $this->press('M33', false)->assertSessionHas('success');
        ModuleSwitch::flush();
        foreach (['panel.documents.index', 'panel.documents.expiry', 'panel.documents.expiry_settings', 'panel.assets.index', 'panel.asset_services.index', 'panel.depreciation.index'] as $name) {
            $this->get(route($name))->assertRedirect(route('panel.home'))->assertSessionHas('error');
        }
        $this->getJson(route('panel.assets.index'))->assertForbidden()->assertJsonPath('error.code', 'MODULE_DISABLED');
        $this->get(route('panel.home'))->assertOk()->assertDontSee(route('panel.assets.index'))->assertDontSee(route('panel.documents.index'));
        $this->assertSame(0, Notify::send($this->business, null, 'asset.service_due', ['title' => 'x', 'body' => 'y']));
        $this->assertSame(0, ExpiryReminders::run()['papers']);

        // A type whose list never named papers keeps the pages it had.
        $laundry = $this->signInOwner('laundry')['business'];
        $this->assertFalse(BusinessModules::closed($laundry, 'M34'));
        $this->get(route('panel.documents.index'))->assertOk();
    }

    public function test_sales_and_stock_go_in_the_right_order(): void
    {
        $this->press('M09', false)->assertSessionHas('error');
        $this->press('M12', false)->assertSessionHas('error', __('business_modules.needed', ['name' => ModuleCatalog::name('M12'), 'modules' => ModuleCatalog::name('M14')]));

        foreach (['M14', 'M12', 'M11', 'M09'] as $code) {
            $this->press($code, false)->assertSessionHas('success');
        }
        foreach (['panel.sales.index', 'panel.sales.settings', 'panel.quotations.settings', 'panel.purchases.index', 'panel.items.index', 'panel.pos.index', 'panel.collections.index'] as $name) {
            $this->get(route($name))->assertRedirect(route('panel.home'));
        }
        $this->get(route('panel.parties.index'))->assertOk();
        $this->get(route('panel.cashbook.index'))->assertOk();

        // A rice mill takes money through sales: that part stays open though the switch was never on.
        $mill = $this->signInOwner('ricemill')['business'];
        $this->assertSame([false, ['M61']], [BusinessModules::closed($mill, 'M12'), BusinessModules::state($mill, 'M12')['part_open']]);
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('এর কিছু পাতা এখনই খোলা');
        $this->get(route('panel.collections.index'))->assertOk();
    }

    public function test_old_dues_are_paid_and_old_papers_open_while_sales_and_purchases_are_off(): void
    {
        // Batch 51: with M12 and M11 off nothing new is written, but what is owed is still collected and paid.
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class]);
        \App\Modules\Ledger\Support\BusinessBooks::setUp($this->business);
        $kg = \App\Models\Unit::where('key', 'kg')->value('id');
        $item = new \App\Modules\Items\Models\Item;
        $item->forceFill(['business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'ডাল', 'category_id' => \App\Models\ProductCategory::query()->value('id'), 'base_unit_id' => $kg, 'buy_price' => 80, 'sell_price' => 100, 'track_stock' => true, 'status' => 'active'])->save();
        $store = (string) \App\Modules\Stock\Support\Stores::ensureDefault($this->business)->id;
        $people = [];
        foreach (['customer', 'supplier'] as $role) {
            $people[$role] = new \App\Modules\Parties\Models\Party(['name' => $role]);
            $people[$role]->forceFill(['business_id' => $this->business->id, 'status' => 'active'])->save();
            $people[$role]->roles()->create(['role_key' => $role]);
        }
        $day = now('Asia/Dhaka')->toDateString();
        $this->post(route('panel.purchases.store'), ['party_id' => $people['supplier']->id, 'voucher_date' => $day, 'store_id' => $store, 'pay_mode' => 'none', 'lines' => [['item_id' => $item->id, 'unit_id' => $kg, 'qty' => '10', 'rate' => '80']]])->assertSessionHasNoErrors();
        $sale = fn () => $this->post(route('panel.sales.store'), ['voucher_date' => $day, 'party_id' => $people['customer']->id, 'items' => [['item_id' => $item->id, 'stock_location_id' => $store, 'qty' => '3', 'unit_id' => $kg, 'rate' => '100']]]);
        $sale()->assertSessionHasNoErrors();
        $papers = fn (string $type) => \App\Models\Voucher::query()->where('voucher_type', $type)->get();
        $this->assertSame([1, 1], [$papers('sale')->count(), $papers('purchase')->count()]);

        foreach (['M14', 'M12', 'M11'] as $code) {
            $this->press($code, false)->assertSessionHas('success');
        }

        // Nothing new.
        $this->get(route('panel.sales.create'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.purchases.create'))->assertRedirect(route('panel.home'));
        $sale()->assertRedirect(route('panel.home'));
        $this->get(route('panel.sales.settings'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.quotations.index'))->assertRedirect(route('panel.home'));
        $this->assertSame(1, $papers('sale')->count());

        // The old papers, their prints, the VAT book of both sides.
        foreach (['panel.sales.index', 'panel.collections.index', 'panel.sale_returns.index', 'panel.purchases.index', 'panel.supplier_payments.index', 'panel.vat.summary', 'panel.vat.sales_register', 'panel.vat.purchase_register'] as $name) {
            $this->get(route($name))->assertOk()->assertDontSee(route('panel.sales.create'))->assertDontSee(route('panel.sales.settings'))->assertDontSee(route('panel.purchases.create'));
        }
        $this->get(route('panel.vat.sales_register', ['export' => 'pdf']))->assertOk();
        $this->get(route('panel.sales.show', $papers('sale')->first()))->assertOk();
        $this->get(route('panel.sales.memo', $papers('sale')->first()))->assertOk();
        $this->get(route('panel.purchases.print', $papers('purchase')->first()))->assertOk();
        $menu = fn (string $name) => str_contains((string) $this->get(route('panel.notifications.preferences'))->assertOk()->getContent(), 'href="'.route($name).'"');
        $this->assertSame([true, true, true, true, false, false], array_map($menu, ['panel.sales.index', 'panel.collections.index', 'panel.purchases.index', 'panel.supplier_payments.index', 'panel.discounts.index', 'panel.sale_returns.index']));

        // Collect, pay, undo and do it again.
        $cash = (string) \App\Modules\Sales\Support\SalesBook::cashAccountId($this->business);
        $collect = fn () => $this->post(route('panel.collections.store'), ['party_id' => $people['customer']->id, 'voucher_date' => $day, 'payments' => [['account_id' => $cash, 'amount' => '৩০০']]])->assertSessionHasNoErrors();
        $this->get(route('panel.collections.create', ['party' => $people['customer']->id]))->assertOk();
        $collect();
        $this->post(route('panel.collections.reverse', $papers('collection')->first()), ['reason' => 'ভুল টাকা লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $collect();
        $this->assertSame(2, $papers('collection')->count());
        $this->get(route('panel.supplier_payments.create', ['party' => $people['supplier']->id]))->assertOk();
        $this->post(route('panel.supplier_payments.store'), ['party_id' => $people['supplier']->id, 'voucher_date' => $day, 'payments' => [['account_id' => $cash, 'amount' => '800']], 'confirm_negative' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, $papers('supplier_payment')->count());

        // Nothing is owed any more: the lines leave the menu, the pages stay.
        $this->assertSame([false, false], array_map($menu, ['panel.collections.index', 'panel.supplier_payments.index']));
        $this->get(route('panel.collections.index'))->assertOk();

        // Stopped for everybody by an admin is stopped.
        PlatformModule::query()->where('key', 'M12')->update(['rollout' => PlatformModule::ROLLOUT_OFF]);
        ModuleCatalog::flush();
        $this->get(route('panel.collections.index'))->assertRedirect(route('panel.home'));
    }

    public function test_a_farm_without_day_labour(): void
    {
        $farm = $this->signInOwner('farm')['business'];
        $this->get(route('panel.attendance.index'))->assertOk();
        $this->seed([EntityTypeSeeder::class, AssetTypeSeeder::class]);
        AssetTypes::flush();
        $pump = AssetRegister::create('machine', ['name' => 'সেচ পাম্প', 'ownership' => 'own'], ['machine_kind' => 'pump'], $farm);
        $this->put(route('panel.modules.update', 'M07'), ['on' => '0'])->assertSessionHas('success');
        // The pump is still the farm's: it stays in the register of assets with its services, but no new machine is added there.
        $this->get(route('panel.assets.index'))->assertOk()->assertSee('সেচ পাম্প');
        $this->get(route('panel.asset_services.create'))->assertOk()->assertSee('সেচ পাম্প');
        $this->get(route('panel.assets.show', $pump))->assertOk();
        $this->get(route('panel.assets.edit', $pump))->assertOk();
        $this->get(route('panel.assets.create', ['type' => 'machine']))->assertNotFound();
        $this->get(route('panel.attendance.index'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.home'))->assertOk()->assertDontSee(route('panel.attendance.index'));
        $this->get(route('panel.crop_cycles.index'))->assertOk();
        $this->put('/panel/modules/M06', ['on' => '0'])->assertNotFound();
        $this->assertSame('own', BusinessModules::fixed($farm->fresh())['M06'] ?? null);
    }

    public function test_the_settings_of_a_part_are_checked_kept_and_really_read(): void
    {
        $this->press('M33', true);
        $this->get(route('panel.modules.settings', 'M33'))->assertOk()->assertSee('সার্ভিসের কত দিন আগে')->assertSee('শুরুতে থাকে: ৩ দিন');
        $save = fn (string $code, array $settings) => $this->put(route('panel.modules.settings.update', $code), ['version' => (string) $this->business->fresh()->config_version, 'settings' => $settings]);

        $save('M33', ['remind_days' => '৬১'])->assertSessionHasErrors('settings.remind_days');
        $save('M33', ['remind_days' => 'দশ'])->assertSessionHasErrors('settings.remind_days');
        $save('M33', ['remind_days' => '10', 'other' => '1'])->assertSessionHasErrors('settings');
        $save('M33', ['remind_days' => '১০'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(10, ModuleSettings::get($this->business, 'M33', 'remind_days'));
        $version = (int) $this->business->fresh()->config_version;
        $this->assertSame(3, $version);
        $save('M33', ['remind_days' => '10'])->assertSessionHas('success');
        $this->assertSame($version, (int) $this->business->fresh()->config_version);

        // Read by the stock itself; the box without a tick means no.
        $save('M09', ['allow_negative_stock' => '1'])->assertSessionHas('success');
        ModuleSwitch::flush();
        $this->assertTrue(StockSettings::allowsNegative($this->business));
        $save('M09', [])->assertSessionHas('success');
        ModuleSwitch::flush();
        $this->assertFalse(StockSettings::allowsNegative($this->business));
        $save('M11', [])->assertSessionHas('success');
        ModuleSwitch::flush();
        $this->assertFalse(ModuleSettings::get($this->business, 'M11', 'charge_add_to_cost_default'));
        $this->assertSame(['remind_days' => [3, 10]], AuditLog::query()->withoutGlobalScopes()->where('event', 'core.registry.module.settings_updated')->orderBy('id')->first()->changes);

        // Off and on again: the choice is still there. Another business has its own.
        $this->press('M33', false);
        $this->get(route('panel.modules.settings', 'M33'))->assertNotFound();
        $this->press('M33', true);
        ModuleSwitch::flush();
        $this->assertSame(10, ModuleSettings::get($this->business, 'M33', 'remind_days'));
        $this->assertSame(3, ModuleSettings::get($this->signInOwner()['business'], 'M33', 'remind_days'));
        $this->get(route('panel.modules.settings', 'M12'))->assertNotFound();
    }

    public function test_the_roles_of_an_older_business_get_the_rights_only_with_the_tick(): void
    {
        $manager = Role::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'manager')->firstOrFail();
        $has = fn () => $manager->permissions()->where('permission', 'like', 'core.asset.%')->count();
        $all = $has();
        $manager->permissions()->where('permission', 'like', 'core.asset.%')->delete();

        $this->get(route('panel.modules.ask', 'M33'))->assertOk()->assertSee('কর্মীদেরও এই অংশের কাজ দিন')->assertSee('ম্যানেজার');
        $this->press('M33', true)->assertSessionHas('success');
        $this->assertSame(0, $has());
        $this->press('M33', false);
        $before = $manager->permissions()->count();
        $this->press('M33', true, ['rights' => '1'])->assertSessionHas('success');
        $this->assertSame([$all, $before + $all], [$has(), $manager->permissions()->count()]);
        $this->get(route('panel.modules.index'))->assertOk();
    }

    public function test_a_business_from_before_keeps_the_pages_it_had(): void
    {
        $migration = require app_path('Modules/ModuleRegistry/Database/Migrations/2027_01_23_101000_settings_and_version_of_business_modules.php');
        $viewers = fn () => DB::table('role_permissions')->where('permission', 'core.registry.module.view')->count();
        $before = $viewers();
        $this->assertFalse($this->isOn('M33'));
        $migration->down();
        $this->assertSame(0, $viewers());
        $migration->up();
        $this->assertSame([1, $before], [(int) $this->business->fresh()->config_version, $viewers()]);
        $this->assertSame([true, true, false], [$this->isOn('M33'), $this->isOn('M34'), $this->isOn('M36')]);
    }

    /** Land and stock had no menu line where they were off, but their pages opened: who has written something there keeps them. */
    public function test_land_and_stock_go_on_only_where_something_is_written_there(): void
    {
        $this->seed([EntityTypeSeeder::class, AssetTypeSeeder::class, UnitSeeder::class, ProductCategorySeeder::class]);
        $migration = require app_path('Modules/ModuleRegistry/Database/Migrations/2027_01_23_101000_settings_and_version_of_business_modules.php');
        [$used, $empty, $cars, $switched] = [$this->signInOwner('cattle')['business'], $this->signInOwner('cattle')['business'], $this->signInOwner('transport')['business'], $this->signInOwner('transport')['business']];
        AssetRegister::create('land', ['name' => 'গোয়ালের জমি', 'ownership' => 'own'], [], $used);

        foreach ([$cars, $switched] as $b) {
            (new Item)->forceFill(['business_id' => $b->id, 'item_type' => 'goods', 'name' => 'টায়ার', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'kg')->value('id'), 'track_stock' => true, 'status' => Item::ACTIVE])->save();
            BusinessModule::query()->updateOrCreate(['business_id' => $b->id, 'module' => 'M09'], ['enabled' => false]);
        }
        BusinessModule::query()->where('business_id', $switched->id)->where('module', 'M09')->update(['updated_at' => now()->addHour()]);
        $this->assertSame([false, false], [$this->isOn('M05', $used), $this->isOn('M09', $cars)]);

        $migration->down();
        $migration->up();
        $this->assertSame([true, false, true, false], [$this->isOn('M05', $used), $this->isOn('M05', $empty), $this->isOn('M09', $cars), $this->isOn('M09', $switched)]);
    }

    /** M32.11: a part with a price of its own never goes on without the owner having seen the price, also not by the upgrade. */
    public function test_a_part_with_a_price_says_so_before_it_goes_on(): void
    {
        BillingPriceRule::create(['kind' => 'module', 'module_key' => 'core.asset', 'price_paisa' => 5000, 'starts_on' => '2026-01-01', 'note' => 'সম্পদ আলাদা']);
        Prices::flush();
        $this->get(route('panel.modules.index'))->assertOk()->assertDontSee('৫০.০০');
        FeeSettings::fake(['enabled' => true]);
        Subscriptions::flush();

        try {
            $this->get(route('panel.modules.index'))->assertOk()->assertSee('৫০.০০');
            $this->put(route('panel.modules.update', 'M33'), ['on' => '1'])->assertRedirect(route('panel.modules.ask', 'M33'))->assertSessionHas('error');
            $this->assertFalse($this->isOn('M33'));
            $this->get(route('panel.modules.ask', 'M33'))->assertOk()->assertSee('৫০.০০')->assertSee('confirm_dependencies');
            $this->press('M33', true)->assertSessionHas('success');
            $this->assertTrue($this->isOn('M33'));
        } finally {
            FeeSettings::flush();
        }

        BusinessModule::query()->where('module', 'M33')->update(['enabled' => false]);
        $migration = require app_path('Modules/ModuleRegistry/Database/Migrations/2027_01_23_101000_settings_and_version_of_business_modules.php');
        $migration->down();
        $migration->up();
        $this->assertSame([false, true], [$this->isOn('M33'), $this->isOn('M34')]);
    }

    /** M31.02: the list of a type is for new businesses. What an older one has on keeps its switch, and the heart of its type stays. */
    public function test_a_part_that_left_the_list_of_the_type_can_still_be_switched_off(): void
    {
        $this->seed(BusinessTypeSeeder::class);
        $type = BusinessType::query()->where('key', 'retail')->sole();
        $type->forceFill(['preset' => ['own' => [], 'signup' => ['M09', 'M12'], 'optional' => []]])->save();
        BusinessType::query()->where('key', 'salon')->sole()->forceFill(['preset' => ['own' => [], 'signup' => ['M42'], 'optional' => []]])->save();
        BusinessTypeCatalog::flush();

        // The counter is on: without its switch the sales it needs could never go off either.
        $this->get(route('panel.modules.index'))->assertOk()->assertSee(route('panel.modules.ask', 'M14'))->assertDontSee(route('panel.modules.ask', 'M33'));
        $this->press('M14', false)->assertSessionHas('success');
        $this->press('M12', false)->assertSessionHas('success');

        $salon = $this->signInOwner('salon')['business'];
        $this->assertSame('own', BusinessModules::fixed($salon)['M42'] ?? null);
        BusinessTypeCatalog::flush();
    }

    /** M24.10: a salon made where the salon module was still in pilot finds its switch when the rollout reaches it. */
    public function test_the_heart_of_a_type_can_go_on_when_its_rollout_comes_later(): void
    {
        PlatformModule::query()->where('key', 'M42')->update(['rollout' => 'pilot', 'pilot_districts' => ['khulna']]);
        ModuleCatalog::flush();
        $salon = $this->signInOwner('salon')['business'];
        $this->assertFalse($this->isOn('M42', $salon));
        $this->get(route('panel.modules.index'))->assertOk()->assertDontSee(route('panel.modules.update', 'M42'));

        PlatformModule::query()->where('key', 'M42')->update(['rollout' => 'all', 'pilot_districts' => []]);
        ModuleCatalog::flush();
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('/panel/modules/M42');
        $this->put(route('panel.modules.update', 'M42'), ['on' => '1', 'confirm_dependencies' => '1'])->assertSessionHas('success');
        $this->assertTrue($this->isOn('M42', $salon));
        $this->put(route('panel.modules.update', 'M42'), ['on' => '0'])->assertNotFound();
    }
}
