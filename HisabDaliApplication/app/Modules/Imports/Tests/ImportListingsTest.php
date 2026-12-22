<?php

namespace App\Modules\Imports\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\Importer;
use App\Modules\Imports\Support\ImportException;
use App\Modules\Imports\Support\Kinds\ListingsKind;
use App\Modules\Imports\Support\Templates;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\Listings;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Tests\SellerTestSetup;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M15.10 online products from Excel or CSV (import kind listings). Added by hand (batch 12). */
class ImportListingsTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    private const HEAD = 'পণ্যের কোড বা নাম,অনলাইনের নাম,ইংরেজি নাম,বাজারের ক্যাটাগরি,বিস্তারিত বিবরণ,অনলাইনের দাম,কমপক্ষে কত নিতে হবে,অনলাইনের পরিমাণ,কোথায় বিক্রি করবেন,ফেরতের নিয়ম';

    private Business $business;

    private User $owner;

    private StockLocation $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ['user' => $this->owner, 'business' => $this->business] = $this->seller();
        BusinessBooks::setUp($this->business);
        $this->store = Stores::ensureDefault($this->business);
    }

    private function item(string $name, array $over = [], int $kg = 100): Item
    {
        $unit = (string) Unit::where('key', 'kg')->value('id');
        $item = new Item;
        $item->forceFill(array_replace([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'),
            'base_unit_id' => $unit, 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ], $over))->save();

        if ($kg > 0) {
            OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $this->store->id, 'qty' => (string) $kg, 'unit_id' => $unit, 'rate' => '80']],
                now('Asia/Dhaka')->toDateString(), userId: (string) $this->owner->id);
        }

        return $item;
    }

    private function previewed(string $lines, string $head = self::HEAD): Import
    {
        $path = tempnam(sys_get_temp_dir(), 'hdl');
        file_put_contents($path, "\xEF\xBB\xBF".$head."\n".$lines);

        try {
            $import = Importer::upload($this->business, 'listings', $path, 'অনলাইন.csv', ['store_id' => $this->store->getKey()], $this->owner->getKey());
        } finally {
            @unlink($path);
        }

        return Importer::match($import, (array) $import->column_map);
    }

    /** @return list<string> columns with an error in a row */
    private function wrong(Import $import, int $row): array
    {
        return array_column((array) ImportRow::withoutGlobalScope('business')->where('import_id', $import->getKey())->where('row_no', $row)->sole()->errors, 'field');
    }

    private function given(Item $item): int
    {
        return intdiv(OnlineStock::of($this->business, (string) $item->id, (string) $this->store->id)['given'], 1000);
    }

    public function test_rows_become_drafts_with_what_the_file_says_and_the_rest_from_the_product(): void
    {
        $lentil = $this->item('মসুর ডাল');
        $gram = $this->item('ছোলা বুট', ['code' => 'CH-1001']);

        $import = $this->previewed("মসুর ডাল,দেশি মসুর ডাল,Lentils,other,\"দেশি, পাথর বাছা।\",১২০.৫০,২,৫০,নিজ জেলা,৩ দিন\nch-১০০১,,,,,,,,,\n");
        $this->assertSame([2, 0], [$import->create_count, $import->error_count]);

        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());
        $this->assertCount(2, $done->createdIds('listings'));

        $a = OnlineListingVariant::query()->where('item_id', $lentil->id)->with('listing')->sole();
        $this->assertSame(['দেশি মসুর ডাল', 'Lentils', 'দেশি, পাথর বাছা।', 'district', 'days_3', OnlineListing::DRAFT],
            [$a->listing->name, $a->listing->name_en, $a->listing->description, $a->listing->sale_scope, $a->listing->return_rule, $a->listing->status]);
        $this->assertSame([12050, '2.000'], [$a->price_paisa, (string) $a->min_order]);
        $this->assertSame(50, $this->given($lentil));

        $b = OnlineListingVariant::query()->where('item_id', $gram->id)->with('listing')->sole();
        $this->assertSame(['ছোলা বুট', null, 'on_delivery'], [$b->listing->name, $b->price_paisa, $b->listing->return_rule]);
        $this->assertSame(0, $this->given($gram));
    }

    public function test_each_wrong_cell_is_named_at_its_row_and_nothing_goes_in(): void
    {
        $this->item('মসুর ডাল');
        $this->item('এক নাম');
        $this->item('এক নাম');
        $this->item('হালচাষ', ['item_type' => 'service', 'track_stock' => false], 0);
        $this->item('চাল');
        $this->item('আটা');

        $import = $this->previewed(implode("\n", [
            'নেই এমন,,,,,,,,,',
            'এক নাম,,,,,,,,,',
            'হালচাষ,,,,,,,,,',
            'মসুর ডাল,,,ভুল ক্যাটাগরি,,১২a,0,,চাঁদে,কখনো',
            'চাল,,,,,,,101,,',
            'আটা,,,,,,,,,',
            'আটা,,,,,,,,,',
        ])."\n");

        $this->assertSame(['product'], $this->wrong($import, 2));
        $this->assertSame(['product'], $this->wrong($import, 3));
        $this->assertSame(['product'], $this->wrong($import, 4));
        $this->assertEqualsCanonicalizing(['category', 'price', 'min_order', 'sale_scope', 'return_rule'], $this->wrong($import, 5));
        $this->assertSame(['online_qty'], $this->wrong($import, 6));
        $this->assertSame([['product'], ['product']], [$this->wrong($import, 7), $this->wrong($import, 8)]);

        $this->expectException(ImportException::class);
        Importer::confirm($import, $import->preview_token, $this->owner->getKey());
    }

    public function test_a_product_that_is_online_already_is_skipped_and_not_changed(): void
    {
        $lentil = $this->item('মসুর ডাল');
        [$listing] = Listings::draftFor($this->business, $lentil, (string) $this->owner->id);
        $this->item('ছোলা বুট');

        $import = $this->previewed("মসুর ডাল,নতুন নাম,,,,৯৯,,,,\nছোলা বুট,,,,,,,,,\n");
        $this->assertSame([1, 1, 0], [$import->ok_count, $import->create_count, $import->error_count]);

        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());
        $this->assertCount(1, $done->createdIds('listings'));
        $this->assertSame('মসুর ডাল', $listing->refresh()->name);
    }

    public function test_undo_deletes_the_drafts_and_leaves_what_went_further(): void
    {
        $lentil = $this->item('মসুর ডাল');
        $gram = $this->item('ছোলা বুট');
        $import = $this->previewed("মসুর ডাল,,,,,,,৫০,,\nছোলা বুট,,,,,,,30,,\n");
        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());

        // One was put live in the meantime.
        $live = OnlineListingVariant::query()->where('item_id', $gram->id)->sole()->listing;
        $live->forceFill(['status' => OnlineListing::LIVE, 'first_live_at' => now(), 'live_at' => now()])->save();

        $undone = Importer::undo($done, 'ভুল ফাইল আনা হয়েছিল', $this->owner->getKey());

        $this->assertSame(Import::UNDONE, $undone->status);
        $this->assertSame([(string) $live->id], OnlineListing::query()->pluck('id')->map(strval(...))->all());
        $this->assertSame([(string) $live->id], $undone->createdIds('kept_listings'));
        $this->assertSame([0, 30], [$this->given($lentil), $this->given($gram)]);
        $this->assertSame(OnlineMath::OFF, OnlineStock::of($this->business, (string) $lentil->id, (string) $this->store->id)['mode']);
        // The product itself stays.
        $this->assertSame(Item::ACTIVE, $lentil->refresh()->status);
        $this->get(route('panel.imports.show', $undone))->assertOk();
    }

    public function test_the_kind_has_a_smaller_row_limit_and_room_for_long_words(): void
    {
        config(['hisabdali.imports.kinds' => ['listings' => ['max_rows' => 1, 'max_cell_chars' => 5001]]]);
        $this->item('মসুর ডাল');
        $import = $this->previewed('মসুর ডাল,,,,'.str_repeat('ক', 900).",,,,,\n");
        $row = ImportRow::withoutGlobalScope('business')->where('import_id', $import->getKey())->sole();
        $this->assertSame(900, mb_strlen($row->values['description']));

        try {
            $this->previewed("মসুর ডাল,,,,,,,,,\nছোলা,,,,,,,,,\n");
            $this->fail('two rows went through a limit of one');
        } catch (ImportException $e) {
            $this->assertSame('too_many_rows', $e->codeKey);
        }
    }

    public function test_the_template_headers_match_by_themselves(): void
    {
        $kind = new ListingsKind;
        [$header] = Templates::rows($kind);
        $this->assertSame(range(0, 9), array_values(Importer::autoMatch($kind, $header)));
        $english = array_map(fn ($c) => $kind->label($c, 'en'), array_keys($kind->columns()));
        $this->assertSame(range(0, 9), array_values(Importer::autoMatch($kind, $english)));
        $this->assertCount(10, Templates::rows($kind)[1]);
    }

    public function test_the_pages_from_upload_to_undo_and_only_while_the_module_is_on(): void
    {
        $this->item('মসুর ডাল');
        $this->get(route('panel.imports.create', ['kind' => 'listings']))->assertOk()->assertSee('value="listings"', false);
        $this->get(route('panel.imports.template', ['kind' => 'listings', 'format' => 'xlsx']))->assertOk();

        // No opening date is asked for this kind.
        $this->post(route('panel.imports.store'), [
            'kind' => 'listings', 'file' => UploadedFile::fake()->createWithContent('l.csv', "\xEF\xBB\xBF".self::HEAD."\nমসুর ডাল,,,,,,,,,\n"), 'store_id' => $this->store->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $import = Import::query()->sole();
        $this->get(route('panel.imports.columns', $import))->assertOk();
        $this->post(route('panel.imports.match', $import), ['map' => $import->column_map])->assertRedirect(route('panel.imports.show', $import));
        $this->get(route('panel.imports.show', $import))->assertOk();
        $this->post(route('panel.imports.confirm', $import), ['preview_token' => $import->refresh()->preview_token])->assertSessionHas('success');
        $this->get(route('panel.imports.show', $import))->assertOk()->assertSee(__('imports.undo_title'));
        $this->post(route('panel.imports.undo', $import), ['reason' => 'ভুল ফাইল আনা হয়েছিল'])->assertSessionHas('success');
        $this->assertSame(0, OnlineListing::query()->count());

        BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M15'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->get(route('panel.imports.create'))->assertOk()->assertDontSee('value="listings"', false);
        $this->get(route('panel.imports.template', ['kind' => 'listings', 'format' => 'csv']))->assertNotFound();
        $this->post(route('panel.imports.store'), [
            'kind' => 'listings', 'file' => UploadedFile::fake()->createWithContent('l.csv', "\xEF\xBB\xBF".self::HEAD."\nমসুর ডাল,,,,,,,,,\n"),
        ])->assertSessionHasErrors('kind');
    }
}
