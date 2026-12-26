<?php

namespace App\Modules\ClothGoods\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\ClothGoods\Support\ClothBook;
use App\Modules\ClothGoods\Support\ClothGrid;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** M62 A clothing shop with its modules, a store and books. The clock stands at 26 December 2026, noon in Dhaka. Added by hand (batch 37). */
trait ClothSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-26 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('clothing');
        $this->clothOn($this->business);
    }

    protected function clothOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M62', 'M09', 'M12', 'M14', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    protected function unit(string $key = 'piece'): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    /** A panjabi in red and blue, 40 and 42: four items. @param array<string, mixed> $form @param array<string, mixed> $extra */
    protected function good(array $form = [], array $extra = [], string $name = 'পাঞ্জাবি'): ClothGood
    {
        return ClothBook::create($this->business, ['name' => $name, 'unit_id' => $this->unit(), 'buy_price' => '600', 'sell_price' => '950'], ClothGrid::of($form + ['sizes' => ['40', '42'], 'colours' => 'লাল, নীল'])->cells(), $extra, (string) $this->user->id);
    }

    protected function cell(ClothGood $good, string $size, string $colour = '', string $design = ''): ClothVariant
    {
        return ClothVariant::query()->where('cloth_good_id', $good->id)->where('size', $size)->where('colour', $colour)->where('design', $design)->with('item')->firstOrFail();
    }

    /** Stock from before. */
    protected function here(ClothVariant $v, string $qty, string $day = '2026-12-01', string $rate = '600'): void
    {
        ClothBook::opening($this->business, $v->good, [(string) $v->id => $qty], $rate, $day, (string) Stores::ensureDefault($this->business)->id, (string) $this->user->id);
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(cloth_goods|reports|items|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names given in English in the test). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
