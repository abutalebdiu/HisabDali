<?php

namespace App\Modules\Imports\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\ImportException;
use App\Modules\Imports\Support\Importer;
use App\Modules\Imports\Support\Kinds\ItemsKind;
use App\Modules\Imports\Support\SheetReader;
use App\Modules\Imports\Support\Templates;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M26.10 import from Excel or CSV (SRS R1 Part 7 §7.10): upload, column
 * matching, preview, all-or-nothing confirm and undo, for the three kinds.
 * Fixtures are small UTF-8 CSV files in ./fixtures. Hand-written; not run
 * in the build sandbox. The page tests need the permission rows of the
 * batch report (core.security.import.create / .reverse) merged.
 */
class ImportTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private \App\Models\User $owner;

    private StockLocation $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner('retail');
        BusinessBooks::setUp($this->business);
        $this->store = Stores::ensureDefault($this->business);
    }

    private function fixture(string $name): string
    {
        return __DIR__.'/fixtures/'.$name;
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    /** Upload a fixture and check its rows with the columns matched by name. */
    private function previewed(string $kind, string $file): Import
    {
        $import = Importer::upload($this->business, $kind, $this->fixture($file), $file,
            ['opening_date' => $this->today(), 'store_id' => $this->store->getKey()], $this->owner->getKey());

        return Importer::match($import, (array) $import->column_map);
    }

    private function balance(string $code): int
    {
        return Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())
            ->where('code', $code)->firstOrFail()->balance();
    }

    private function rows(Import $import): \Illuminate\Support\Collection
    {
        return ImportRow::withoutGlobalScope('business')->where('import_id', $import->getKey())->orderBy('row_no')->get()->keyBy('row_no');
    }

    private function writeCsv(string $text): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hdt');
        file_put_contents($path, "\xEF\xBB\xBF".$text);

        return $path;
    }

    public function test_items_with_bangla_digits_and_bom_make_items_and_one_opening_paper(): void
    {
        $import = $this->previewed('items_opening_stock', 'items.csv');

        $this->assertSame(Import::PREVIEWED, $import->status);
        $this->assertSame(2, $import->row_count);
        $this->assertSame(2, $import->create_count);
        $this->assertSame(0, $import->error_count);
        // Row numbers are the file's own: the blank line 3 is skipped.
        $this->assertSame([2, 4], $this->rows($import)->keys()->all());

        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());

        $this->assertSame(Import::DONE, $done->status);
        $this->assertCount(2, $done->createdIds('items'));
        $this->assertNotEmpty($done->createdIds('stock_entries'));

        $lentil = Item::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name', 'মসুর ডাল')->firstOrFail();
        $this->assertSame(Unit::where('key', 'kg')->value('id'), $lentil->base_unit_id);
        $this->assertTrue((bool) $lentil->track_stock);
        $this->assertSame(125500, StockService::onHand($lentil->getKey(), $this->store->getKey()));

        $oil = Item::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name', 'সয়াবিন তেল, খোলা')->firstOrFail();
        $this->assertSame(40000, StockService::onHand($oil->getKey(), $this->store->getKey()));

        // Stock value 125.5 × 95 + 40 × 165.50 = ৳18,542.50 against opening equity.
        $this->assertSame(1854250, $this->balance('1200'));
        $this->assertSame(Item::ACTIVE, $lentil->status);
    }

    public function test_an_existing_item_gets_stock_and_no_new_item(): void
    {
        $first = $this->previewed('items_opening_stock', 'items.csv');
        Importer::confirm($first, $first->preview_token, $this->owner->getKey());

        $second = $this->previewed('items_opening_stock', 'items.csv');

        $this->assertSame(0, $second->create_count);
        $this->assertSame(2, $second->ok_count);
    }

    public function test_parties_get_one_opening_voucher_on_the_receivable_and_payable_accounts(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');
        $this->assertSame(0, $import->error_count);

        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());

        $this->assertCount(2, $done->createdIds('parties'));
        $this->assertCount(1, $done->createdIds('vouchers'));
        $voucher = Voucher::withoutGlobalScope('business')->findOrFail($done->createdIds('vouchers')[0]);
        $this->assertSame('opening_balance', $voucher->voucher_type);
        $this->assertStringStartsWith('OB-', $voucher->number);

        $this->assertSame(250000, $this->balance('1100'));
        $this->assertSame(1250000, $this->balance('2010'));

        $rahim = Party::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name', 'রহিম মিয়া')->firstOrFail();
        $this->assertSame('+8801712345678', $rahim->mobile);
        $this->assertTrue($rahim->roles()->where('role_key', 'customer')->exists());

        // A ten-digit mobile gets its leading 0; a leading "=" is stripped (BR-M26.10-03).
        $karim = Party::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name', 'করিম এন্টারপ্রাইজ')->firstOrFail();
        $this->assertSame('+8801811000705', $karim->mobile);
        $this->assertSame('cmd', $karim->village);
        $this->assertTrue($karim->roles()->where('role_key', 'supplier')->exists());
    }

    public function test_the_same_mobile_twice_marks_both_rows_and_nothing_goes_in(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties_duplicate.csv');
        $rows = $this->rows($import);

        $this->assertSame(2, $import->error_count);
        $this->assertSame(ImportRow::ERROR, $rows[2]->result);
        $this->assertSame(ImportRow::ERROR, $rows[3]->result);
        $this->assertNotSame(ImportRow::ERROR, $rows[4]->result);

        try {
            Importer::confirm($import, $import->preview_token, $this->owner->getKey());
            $this->fail('a file with error rows went in');
        } catch (ImportException $e) {
            $this->assertSame('has_errors', $e->codeKey);
            // MSG-M26.10-02
            $this->assertStringContainsString('২', $e->getMessage());
        }

        $this->assertSame(0, Party::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name', 'মজিবর রহমান')->count());
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('voucher_type', 'opening_balance')->count());
    }

    public function test_a_row_that_breaks_at_confirm_rolls_the_whole_file_back(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');

        // After the preview someone else takes Rahim's mobile: the second check finds it.
        $other = new Party;
        $other->forceFill(['business_id' => $this->business->getKey(), 'name' => 'অন্য রহিম', 'mobile' => '+8801712345678', 'status' => Party::ACTIVE])->save();

        try {
            Importer::confirm($import, $import->preview_token, $this->owner->getKey());
            $this->fail('the second check let a taken mobile in');
        } catch (ImportException $e) {
            $this->assertTrue($e->context['recheck'] ?? false);
        }

        $this->assertSame(Import::PREVIEWED, $import->refresh()->status);
        $this->assertSame(0, Party::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name', 'করিম এন্টারপ্রাইজ')->count());
        $this->assertSame(0, $this->balance('2010'));
    }

    public function test_an_old_or_wrong_preview_token_is_refused(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');

        try {
            Importer::confirm($import, 'not-the-token', $this->owner->getKey());
            $this->fail('wrong token accepted');
        } catch (ImportException $e) {
            $this->assertSame('stale_preview', $e->codeKey);
        }

        $import->forceFill(['previewed_at' => now()->subHours(2)])->save();

        try {
            Importer::confirm($import, $import->preview_token, $this->owner->getKey());
            $this->fail('old preview accepted');
        } catch (ImportException $e) {
            $this->assertSame('stale_preview', $e->codeKey);
        }
    }

    public function test_account_opening_posts_only_the_difference_from_the_books(): void
    {
        Posting::post($this->business, $this->today(), ['1010' => ['debit' => 300000], '4010' => ['credit' => 300000]], ['type' => 'test', 'id' => 's'], memo: 'বিক্রি');

        $import = $this->previewed('account_opening_balances', 'accounts.csv');
        $this->assertSame(0, $import->error_count);

        Importer::confirm($import, $import->preview_token, $this->owner->getKey());

        $this->assertSame(1000000, $this->balance('1010'));
        $this->assertSame(700000, $this->balance('3030'));

        // The same file again: the books already match, nothing to post.
        $again = $this->previewed('account_opening_balances', 'accounts.csv');

        try {
            Importer::confirm($again, $again->preview_token, $this->owner->getKey());
            $this->fail('an empty opening voucher was made');
        } catch (\Throwable $e) {
            $this->assertNotNull(Importer::message($e));
        }

        $this->assertSame(1000000, $this->balance('1010'));
    }

    public function test_undo_reverses_the_voucher_and_archives_the_new_parties(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');
        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());

        $undone = Importer::undo($done, 'ভুল ফাইল আনা হয়েছিল', $this->owner->getKey());

        $this->assertSame(Import::UNDONE, $undone->status);
        $this->assertSame(0, $this->balance('1100'));
        $this->assertSame(0, $this->balance('2010'));
        $this->assertSame(0, Party::withoutGlobalScope('business')->whereIn('id', $done->createdIds('parties'))->where('status', Party::ACTIVE)->count());
    }

    public function test_undo_reverses_opening_stock_and_archives_the_new_items(): void
    {
        $import = $this->previewed('items_opening_stock', 'items.csv');
        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());

        Importer::undo($done, 'একক ভুল দেওয়া হয়েছিল', $this->owner->getKey());

        foreach ($done->createdIds('items') as $id) {
            $this->assertSame(0, StockService::onHand($id, $this->store->getKey()));
            $this->assertSame(Item::ARCHIVED, Item::withoutGlobalScope('business')->findOrFail($id)->status);
        }

        foreach ($done->createdIds('stock_entries') as $id) {
            $this->assertTrue(StockEntry::withoutGlobalScope('business')->findOrFail($id)->isReversed());
        }

        $this->assertSame(0, $this->balance('1200'));
    }

    public function test_undo_is_refused_when_a_new_party_was_used_later(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');
        $done = Importer::confirm($import, $import->preview_token, $this->owner->getKey());
        $party = Party::withoutGlobalScope('business')->whereIn('id', $done->createdIds('parties'))->where('name', 'রহিম মিয়া')->firstOrFail();

        Posting::post($this->business, $this->today(), ['1100' => ['debit' => 50000, 'party_id' => $party->getKey()], '4010' => ['credit' => 50000]], ['type' => 'test', 'id' => 'sale'], memo: 'বাকিতে বিক্রি');

        try {
            Importer::undo($done, 'ভুল ফাইল আনা হয়েছিল', $this->owner->getKey());
            $this->fail('undo went through though the party was used');
        } catch (ImportException $e) {
            $this->assertSame('cannot_undo', $e->codeKey);
            $this->assertStringContainsString('রহিম মিয়া', $e->getMessage());
        }

        $this->assertSame(Import::DONE, $done->refresh()->status);
        $this->assertSame(300000, $this->balance('1100'));
    }

    public function test_undo_needs_a_reason_and_a_done_import(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');

        $this->expectException(ImportException::class);
        Importer::undo($import, 'ছোট', $this->owner->getKey());
    }

    public function test_a_file_not_in_utf8_is_refused_with_a_clear_message(): void
    {
        try {
            Importer::upload($this->business, 'parties_opening_dues', $this->fixture('ansi.csv'), 'ansi.csv', ['opening_date' => $this->today()], $this->owner->getKey());
            $this->fail('ANSI file accepted');
        } catch (ImportException $e) {
            $this->assertSame('wrong_encoding', $e->codeKey);
        }

        $this->assertSame(0, Import::withoutGlobalScope('business')->count());
    }

    public function test_too_many_rows_are_refused(): void
    {
        config(['hisabdali.imports.max_rows' => 2]);
        $path = $this->writeCsv("নাম,মোবাইল,কী হিসেবে,বাকি টাকা\nক,,ক্রেতা,0\nখ,,ক্রেতা,0\nগ,,ক্রেতা,0\n");

        try {
            Importer::upload($this->business, 'parties_opening_dues', $path, 'big.csv', ['opening_date' => $this->today()], $this->owner->getKey());
            $this->fail('too many rows accepted');
        } catch (ImportException $e) {
            $this->assertSame('too_many_rows', $e->codeKey);
        } finally {
            @unlink($path);
        }
    }

    public function test_a_missing_required_column_is_named_at_matching(): void
    {
        $path = $this->writeCsv("নাম,মোবাইল\nক,01715500301\n");

        try {
            $import = Importer::upload($this->business, 'parties_opening_dues', $path, 'short.csv', ['opening_date' => $this->today()], $this->owner->getKey());
        } finally {
            @unlink($path);
        }

        $errors = Importer::mapErrors($import, (array) $import->column_map);
        $this->assertSame(['role', 'due'], array_keys($errors));
        $this->assertStringContainsString(__('imports.columns.parties_opening_dues.role'), $errors['role']);
    }

    public function test_the_xlsx_template_reads_back_as_written(): void
    {
        $handler = new ItemsKind;
        $path = Templates::xlsx($handler);

        try {
            $sheet = SheetReader::read($path, 'xlsx');
        } finally {
            @unlink($path);
        }

        $this->assertSame(Templates::rows($handler)[0], $sheet['headers']);
        $this->assertSame('মসুর ডাল', $sheet['rows'][0]['cells'][0]);
        $this->assertSame('১২৫.৫', $sheet['rows'][0]['cells'][2]);
    }

    public function test_pages_upload_match_preview_confirm_and_undo(): void
    {
        $this->get(route('panel.imports.index'))->assertOk()->assertSee(__('imports.title'));
        $this->get(route('panel.imports.create'))->assertOk();
        $this->get(route('panel.imports.template', ['kind' => 'parties_opening_dues', 'format' => 'csv']))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get(route('panel.imports.template', ['kind' => 'items_opening_stock', 'format' => 'xlsx']))->assertOk();

        $file = new UploadedFile($this->fixture('parties.csv'), 'parties.csv', 'text/csv', null, true);
        $this->post(route('panel.imports.store'), [
            'kind' => 'parties_opening_dues', 'file' => $file, 'opening_date' => $this->today(),
        ])->assertRedirect();

        $import = Import::withoutGlobalScope('business')->latest('created_at')->firstOrFail();
        Storage::disk('local')->assertExists($import->file_path);

        $this->get(route('panel.imports.columns', $import))->assertOk();
        $this->post(route('panel.imports.match', $import), ['map' => $import->column_map])
            ->assertRedirect(route('panel.imports.show', $import));
        $this->get(route('panel.imports.show', $import))->assertOk()->assertSee('রহিম মিয়া');

        $import->refresh();
        $this->post(route('panel.imports.confirm', $import), ['preview_token' => $import->preview_token])
            ->assertRedirect(route('panel.imports.show', $import));
        $this->assertSame(Import::DONE, $import->refresh()->status);
        $this->assertSame(250000, $this->balance('1100'));

        $this->post(route('panel.imports.undo', $import), ['reason' => 'ভুল ফাইল আনা হয়েছিল'])
            ->assertRedirect(route('panel.imports.show', $import));
        $this->assertSame(Import::UNDONE, $import->refresh()->status);
    }

    public function test_staff_without_the_owner_key_cannot_open_imports(): void
    {
        $this->signInStaff($this->business, 'manager');

        $this->get(route('panel.imports.index'))->assertForbidden();
    }

    public function test_the_purge_removes_old_files_but_keeps_the_record(): void
    {
        $import = $this->previewed('parties_opening_dues', 'parties.csv');
        Storage::disk('local')->assertExists($import->file_path);
        $path = $import->file_path;

        $import->forceFill(['created_at' => now()->subDays(40)])->save();
        Importer::purgeFiles();

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($import->refresh()->file_path);
        $this->assertNotNull($import->file_deleted_at);
    }
}
