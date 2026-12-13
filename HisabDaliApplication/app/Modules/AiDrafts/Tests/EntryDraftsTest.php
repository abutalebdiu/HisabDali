<?php

namespace App\Modules\AiDrafts\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Support\EntryDrafts;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M36.02 entry draft from Bangla text, end to end on the web panel with the
 * offline FakeProvider (AiTestSetup of the Ai module): the draft is made and
 * matched to the business's own party and item, nothing is posted until the
 * user confirms, confirm posts through SalesService with origin "ai" and
 * records "confirmed" or "changed" with the edited fields, discard, replay,
 * other people's drafts, module off, no consent, unsupported kinds and a
 * provider failure. Written by hand; not run in the build box (no vendor/).
 *
 * Needs the SHARED CHANGES of the batch report: the keys
 * ai.assistant.entry.create / .view and core.sales.sale.confirm_ai etc. in
 * Permissions::rows() (the owner gets every key).
 */
class EntryDraftsTest extends TestCase
{
    use AiTestSetup;
    use RefreshDatabase;

    private const SENTENCE = 'আজ রহিমের কাছে ৫ মণ ধান বিক্রি করলাম ৬০০০ টাকায়, ২০০০ বাকি';

    private Business $business;

    private User $user;

    private Party $party;

    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiSetUp();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);

        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        BusinessBooks::setUp($this->business);
        Stores::ensureDefault($this->business);
        $this->enableAi($this->business);
        $this->consentAi($this->user);

        $this->party = new Party(['name' => 'রহিম']);
        $this->party->business_id = $this->business->id;
        $this->party->save();
        $this->party->roles()->create(['role_key' => 'customer']);

        $this->item = new Item;
        $this->item->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'ধান',
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'),
            'buy_price' => 25, 'sell_price' => 30, 'track_stock' => false, 'status' => Item::ACTIVE,
        ])->save();
    }

    protected function tearDown(): void
    {
        $this->aiTearDown();
        parent::tearDown();
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function draft(string $text = self::SENTENCE): AiDraft
    {
        $this->post(route('panel.ai_drafts.store'), ['text' => $text, 'client_request_id' => (string) Str::uuid()])->assertRedirect();

        return AiDraft::everywhere()->latest('created_at')->firstOrFail();
    }

    private function sales(): int
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('voucher_type', 'sale')->count();
    }

    public function test_the_page_shows_the_box_examples_and_the_privacy_note(): void
    {
        $this->get(route('panel.ai_drafts.create'))->assertOk()
            ->assertSee(__('ai_drafts.card.make_draft'))
            ->assertSee(__('ai_drafts.card.voice_note'))
            ->assertSee(__('ai_drafts.examples')[0]);
    }

    public function test_a_sentence_becomes_a_matched_draft_and_nothing_is_posted(): void
    {
        $draft = $this->draft();

        $this->assertSame(AiDraft::DRAFTED, $draft->status);
        $this->assertSame('sale', $draft->draft_kind);
        $this->assertNotNull($draft->ai_call_id);
        $this->assertStringNotContainsString('রহিম', (string) $draft->input_text_masked, 'only the masked text is stored');

        $values = $draft->draft['values'];
        $this->assertSame((string) $this->party->id, $values['party_id']);
        $this->assertSame((string) $this->item->id, $values['lines'][0]['item_id']);
        $this->assertSame($this->unit('maund'), $values['lines'][0]['unit_id']);
        $this->assertSame('partial', $values['payment_state'], '"২০০০ বাকি" → part paid');
        $this->assertSame(0, $this->sales(), 'never posted without the confirm');

        $this->get(route('panel.ai_drafts.show', $draft))->assertOk()
            ->assertSee(__('ai_drafts.card.confirm'))
            ->assertSee(self::SENTENCE, false);
    }

    public function test_confirming_as_drafted_posts_the_sale_with_origin_ai(): void
    {
        $draft = $this->draft();
        $values = $draft->draft['values'];

        // Amber fields (amount from text, paid from due) need the "I have checked" tick first.
        $this->post(route('panel.ai_drafts.confirm', $draft), $values)->assertRedirect(route('panel.ai_drafts.show', $draft))->assertSessionHas('error');
        $this->assertSame(0, $this->sales());

        $this->post(route('panel.ai_drafts.confirm', $draft), $values + ['checks_seen' => '1'])
            ->assertRedirect(route('panel.ai_drafts.show', $draft))->assertSessionHas('success');

        $draft->refresh();
        $this->assertSame(AiDraft::CONFIRMED, $draft->status);
        $this->assertSame([], $draft->edited_fields);
        $this->assertNotNull($draft->confirmed_at);

        $sale = Voucher::withoutGlobalScope('business')->findOrFail($draft->voucher_id);
        $this->assertSame('sale', $sale->voucher_type);
        $this->assertSame('ai', $sale->origin);
        $this->assertSame(600000, (int) $sale->total_paisa);
        $this->assertSame(400000, (int) $sale->paid_paisa);
        $this->assertSame((string) $this->party->id, (string) $sale->party_id);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.assistant.draft.confirmed')->exists());

        // Confirming again saves nothing more.
        $this->post(route('panel.ai_drafts.confirm', $draft), $values + ['checks_seen' => '1'])->assertSessionHas('error', __('ai_drafts.messages.already_saved'));
        $this->assertSame(1, $this->sales());
    }

    public function test_a_change_before_confirm_is_recorded_per_field(): void
    {
        $draft = $this->draft();
        $values = $draft->draft['values'];
        $values['lines'][0]['qty'] = '6';

        $this->post(route('panel.ai_drafts.confirm', $draft), $values + ['checks_seen' => '1'])->assertSessionHas('success');

        $draft->refresh();
        $this->assertSame(AiDraft::CHANGED, $draft->status);
        $this->assertContains('lines.qty', $draft->edited_fields);
        $this->assertNotEmpty($draft->diffs);
        $this->assertSame(1, $this->sales());
    }

    public function test_discard_keeps_the_reason_and_posts_nothing(): void
    {
        $draft = $this->draft();

        $this->post(route('panel.ai_drafts.discard', $draft), ['reason' => 'wrong_amount'])
            ->assertRedirect(route('panel.ai_drafts.create'));

        $draft->refresh();
        $this->assertSame(AiDraft::DISCARDED, $draft->status);
        $this->assertSame('wrong_amount', $draft->discard_reason);
        $this->assertSame(0, $this->sales());

        // A closed draft cannot be confirmed.
        $this->post(route('panel.ai_drafts.confirm', $draft), $draft->draft['values'] + ['checks_seen' => '1'])->assertSessionHas('error');
        $this->assertSame(0, $this->sales());
    }

    public function test_the_same_request_twice_gives_one_draft_and_one_call(): void
    {
        $crid = (string) Str::uuid();
        $this->post(route('panel.ai_drafts.store'), ['text' => self::SENTENCE, 'client_request_id' => $crid])->assertRedirect();
        $this->post(route('panel.ai_drafts.store'), ['text' => self::SENTENCE, 'client_request_id' => $crid])->assertRedirect();

        $this->assertSame(1, AiDraft::everywhere()->count());
        $this->assertCount(1, FakeProvider::$calls);
    }

    public function test_someone_elses_draft_is_not_found(): void
    {
        $draft = $this->draft();

        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.ai_drafts.show', $draft))->assertNotFound();
        $this->post(route('panel.ai_drafts.confirm', $draft), $draft->draft['values'] + ['checks_seen' => '1'])->assertNotFound();
        $this->assertSame(0, $this->sales());
    }

    public function test_module_off_or_no_consent_makes_no_draft_and_no_call(): void
    {
        $this->enableAi($this->business, false);
        $this->post(route('panel.ai_drafts.store'), ['text' => self::SENTENCE])->assertSessionHas('error', __('ai_drafts.messages.module_off'));

        $this->enableAi($this->business);
        \App\Modules\Privacy\Support\Consents::setOptional($this->user, 'ai_processing', false, 'web');
        $this->post(route('panel.ai_drafts.store'), ['text' => self::SENTENCE])->assertSessionHas('error', __('ai_drafts.messages.consent_required'));

        $this->assertSame(0, AiDraft::everywhere()->count());
        $this->assertCount(0, FakeProvider::$calls);
    }

    public function test_an_unsupported_kind_fails_with_the_manual_form_offered(): void
    {
        $draft = $this->draft('আজ ২০ মণ ধান তুললাম');

        $this->assertSame(AiDraft::FAILED, $draft->status);
        $this->assertSame('unsupported', $draft->error_code);
        $this->get(route('panel.ai_drafts.show', $draft))->assertOk()->assertSee(__('ai_drafts.failed.unsupported'));
    }

    public function test_a_provider_failure_is_a_failed_draft_and_posts_nothing(): void
    {
        FakeProvider::failNext();
        $draft = $this->draft();

        $this->assertSame(AiDraft::FAILED, $draft->status);
        $this->assertSame(0, $this->sales());
    }

    public function test_the_test_seam_builds_an_expense_from_a_given_answer(): void
    {
        $answer = FakeProvider::entryDraft('গতকাল সেচ খরচ দিলাম ১২০০ টাকা', ['expense']);
        $draft = EntryDrafts::fromAi($this->business, $this->user, 'গতকাল সেচ খরচ দিলাম ১২০০ টাকা', $answer, true, null, ['allowed_kinds' => ['expense']]);

        $this->assertSame('expense', $draft->draft_kind);
        $this->assertSame(EntryDrafts::today($this->business)->subDay()->toDateString(), $draft->draft['values']['voucher_date']);
        $this->assertSame('1200.00', $draft->draft['values']['lines'][0]['amount']);
        $this->assertSame('full', $draft->draft['values']['payment_state']);
    }
}
