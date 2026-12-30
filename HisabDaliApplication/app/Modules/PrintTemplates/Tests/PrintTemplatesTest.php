<?php

namespace App\Modules\PrintTemplates\Tests;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Models\PrintTemplate;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M12.08 Print templates and letterhead: one default per document, the
 * PrintLayout contract (template, fallback, paper, digits), logo upload
 * and its limits, signature lines, preview, and the sales memo printed
 * with the business's memo template. Hand-written (batch 9); not run in
 * the build sandbox (no vendor/).
 */
class PrintTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        $this->business->forceFill(['address' => 'স্টেশন রোড, সাভার'])->save();
    }

    private function form(array $over = []): array
    {
        return array_replace([
            'name' => 'দোকানের প্যাড',
            'doc_type' => 'memo',
            'paper' => 'a5',
            'language' => 'bn',
            'phone' => '০১৭১১০০০০০০',
            'tin' => '১২৩৪৫৬৭৮৯০১২',
            'bin' => '000123456-0101',
            'header_text' => 'পাইকারি ও খুচরা',
            'footer_text' => 'আবার আসবেন',
            'signature_labels' => "গ্রহীতার সই\nবিক্রেতার সই",
            'show_logo' => '1',
            'show_signature' => '1',
            'is_default' => '1',
            'active' => '1',
        ], $over);
    }

    public function test_bangla_digits_in_phone_tin_and_bin_are_kept_as_english(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form())->assertSessionHasNoErrors();

        $this->assertDatabaseHas('print_templates', ['phone' => '01711000000', 'tin' => '123456789012', 'bin' => '000123456-0101']);
    }

    public function test_only_one_default_per_document_type(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form(['name' => 'প্রথম']))->assertSessionHasNoErrors();
        $this->post(route('panel.print_templates.store'), $this->form(['name' => 'দ্বিতীয়']))->assertSessionHasNoErrors();
        $this->post(route('panel.print_templates.store'), $this->form(['name' => 'কোটেশনের', 'doc_type' => 'quotation']))->assertSessionHasNoErrors();

        $this->assertFalse((bool) PrintTemplate::where('name', 'প্রথম')->value('is_default'));
        $this->assertTrue((bool) PrintTemplate::where('name', 'দ্বিতীয়')->value('is_default'));
        $this->assertTrue((bool) PrintTemplate::where('name', 'কোটেশনের')->value('is_default'));
    }

    public function test_a_default_template_cannot_be_switched_off(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form(['active' => '0']))->assertSessionHasErrors('active');
    }

    public function test_signature_lines_are_limited(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form(['signature_labels' => "এক\nদুই\nতিন\nচার\nপাঁচ"]))
            ->assertSessionHasErrors('signature_labels');
    }

    public function test_layout_falls_back_to_the_business_profile_without_a_template(): void
    {
        $memo = PrintLayout::for($this->business, 'memo');
        $this->assertNull($memo['template_id']);
        $this->assertSame('thermal80', $memo['paper']);
        $this->assertSame('bn', $memo['language']);
        $this->assertSame($this->business->name, $memo['business_name']);
        $this->assertSame('স্টেশন রোড, সাভার', $memo['address']);
        $this->assertFalse($memo['show_signature']);

        $invoice = PrintLayout::for($this->business, 'invoice');
        $this->assertSame('a4', $invoice['paper']);
        $this->assertTrue($invoice['show_signature']);
        $this->assertSame(['গ্রহীতার সই', 'বিক্রেতার সই'], $invoice['signatures']);

        $this->assertSame('১২৩.৫০', PrintLayout::num($invoice, '123.50'));
        $this->assertSame('123.50', PrintLayout::num(['language' => 'en'] + $invoice, '123.50'));
    }

    public function test_layout_picks_the_default_then_all_then_the_one_asked_for(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form(['name' => 'সব কাগজ', 'doc_type' => 'all', 'paper' => 'a4', 'language' => 'en']))->assertSessionHasNoErrors();
        $this->assertSame('a4', PrintLayout::for($this->business, 'quotation')['paper']);
        $this->assertSame('en', PrintLayout::for($this->business, 'quotation')['language']);

        $this->post(route('panel.print_templates.store'), $this->form(['name' => 'মেমোর']))->assertSessionHasNoErrors();
        $memo = PrintLayout::for($this->business, 'memo');
        $this->assertSame('a5', $memo['paper']);
        $this->assertSame('01711000000', $memo['phone']);
        $this->assertSame('123456789012', $memo['tin']);
        $this->assertSame('আবার আসবেন', $memo['footer_text']);

        $this->assertSame('thermal80', PrintLayout::for($this->business, 'memo', null, 'thermal80')['paper']);

        $allId = (string) PrintTemplate::where('name', 'সব কাগজ')->value('id');
        $this->assertSame($allId, PrintLayout::for($this->business, 'memo', $allId)['template_id']);
    }

    public function test_another_business_template_is_never_used(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form())->assertSessionHasNoErrors();
        $id = (string) PrintTemplate::query()->value('id');

        $other = $this->signInOwner('retail')['business'];
        $layout = PrintLayout::for($other, 'memo', $id);

        $this->assertNull($layout['template_id']);
        $this->assertSame($other->name, $layout['business_name']);
    }

    public function test_a_logo_is_kept_privately_and_drawn_inline(): void
    {
        Storage::fake('local');

        $this->post(route('panel.print_templates.store'), $this->form() + ['logo' => UploadedFile::fake()->image('logo.png', 120, 60)])
            ->assertSessionHasNoErrors();

        $template = PrintTemplate::query()->firstOrFail();
        $this->assertNotNull($template->logo_path);
        Storage::disk('local')->assertExists($template->logo_path);

        $layout = PrintLayout::for($this->business, 'memo');
        $this->assertStringStartsWith('data:image/', (string) $layout['logo_url']);
        $this->assertTrue($layout['show_logo']);

        $this->put(route('panel.print_templates.update', $template), $this->form(['remove_logo' => '1']))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($template->logo_path);
        $this->assertNull(PrintLayout::for($this->business, 'memo')['logo_url']);
    }

    public function test_a_logo_too_big_or_not_an_image_is_refused(): void
    {
        Storage::fake('local');

        $this->post(route('panel.print_templates.store'), $this->form() + ['logo' => UploadedFile::fake()->create('big.png', 2000, 'image/png')])
            ->assertSessionHasErrors('logo');
        $this->post(route('panel.print_templates.store'), $this->form() + ['logo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('logo');
    }

    public function test_the_preview_prints_the_letterhead_and_signatures(): void
    {
        $this->post(route('panel.print_templates.store'), $this->form())->assertSessionHasNoErrors();
        $template = PrintTemplate::query()->firstOrFail();

        $this->get(route('panel.print_templates.preview', $template))->assertOk()
            ->assertSee($this->business->name)->assertSee('পাইকারি ও খুচরা')->assertSee('বিক্রেতার সই')
            ->assertSee('১২৩৪৫৬৭৮৯০১২')->assertSee('paper-a5', false);
    }

    public function test_the_sales_memo_uses_the_memo_template(): void
    {
        BusinessBooks::setUp($this->business);
        $party = new Party(['name' => 'নাসির পাইকার']);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        $collection = SalesService::createCollection($this->business, [
            'party_id' => $party->id,
            'voucher_date' => now('Asia/Dhaka')->toDateString(),
            'payments' => [['account_id' => SalesBook::cashAccountId($this->business), 'amount' => '500']],
        ], $this->owner['user']->id);

        // No template: as before (80 mm receipt, Bangla, no signatures, the memo footer setting).
        $this->get(route('panel.sales.memo', ['voucher' => $collection]))->assertOk()
            ->assertSee('paper-thermal80', false)->assertSee('কেনার জন্য ধন্যবাদ')->assertDontSee('বিক্রেতার সই');

        $this->post(route('panel.print_templates.store'), $this->form())->assertSessionHasNoErrors();

        $this->get(route('panel.sales.memo', ['voucher' => $collection]))->assertOk()
            ->assertSee('paper-a5', false)->assertSee('আবার আসবেন')->assertSee('বিক্রেতার সই')->assertSee('পাইকারি ও খুচরা');

        // A size asked for still wins on the panel page.
        $this->get(route('panel.sales.memo', ['voucher' => $collection, 'size' => 'a4']))->assertOk()->assertSee('paper-a4', false);

        // The shared link uses the template too.
        $this->post(route('panel.sales.memo_link', $collection))->assertSessionHas('memo_link');
        $this->get(session('memo_link'))->assertOk()->assertSee('paper-a5', false)->assertSee('আবার আসবেন');
    }

    /** Batch 46: the 58 mm roll is a paper of the counter's receipt; a template cannot be kept with it, so no form offers it. */
    public function test_the_form_of_a_template_offers_only_papers_that_can_be_saved(): void
    {
        $html = (string) $this->get(route('panel.print_templates.create'))->assertOk()->getContent();
        $this->assertStringContainsString('value="thermal80"', $html);
        $this->assertStringNotContainsString('value="thermal58"', $html);
    }
}
