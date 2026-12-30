<?php

namespace App\Modules\AiDrafts\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\Home\Support\HomeAi;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MyVoice\Support\Mic;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M36.02 speaking instead of typing on "বলে এন্ট্রি", and the way in from the forms (FR-M36.02-01). Only the made-up AI answers. Added by hand (batch 50). */
class SpokenDraftsTest extends TestCase
{
    use AiTestSetup, RefreshDatabase;

    private const FORMS = ['sale' => 'panel.sales.create', 'purchase' => 'panel.purchases.create', 'expense' => 'panel.expenses.create', 'income' => 'panel.incomes.create', 'collection' => 'panel.collections.create', 'supplier_payment' => 'panel.supplier_payments.create'];

    private Business $business;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiSetUp();
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        BusinessBooks::setUp($this->business);
        Stores::ensureDefault($this->business);
        $this->enableAi($this->business);
        $this->consentAi($this->user);
    }

    protected function tearDown(): void
    {
        $this->aiTearDown();
        parent::tearDown();
    }

    private function vouchers(): int
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $this->business->id)->count();
    }

    public function test_the_microphone_waits_for_the_persons_own_yes(): void
    {
        $this->get(route('panel.ai_drafts.create'))->assertOk()->assertDontSee('SpeechRecognition', false)->assertDontSee('id="voice_mic"', false)
            ->assertSee('আপনার ব্রাউজারের কোম্পানির')->assertSee('id="text"', false);
        $this->post(route('panel.ai_drafts.mic'), ['on' => 1])->assertRedirect(route('panel.ai_drafts.create'))->assertSessionHas('success', 'মাইক বোতাম চালু হলো।');
        $this->assertNotNull(Mic::since($this->business->fresh(), $this->user));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'ai.assistant.entry.mic')->count());
        // The button is hidden in the page itself: only a browser that can listen shows it.
        $html = (string) $this->get(route('panel.ai_drafts.create'))->assertOk()->assertSee('bn-BD', false)->getContent();
        $this->assertMatchesRegularExpression('/<button type="button" id="voice_mic"[^>]* hidden>/', $html);
        $this->assertStringContainsString('id="input_mode"', $html);
        $this->withSession(['locale' => 'en'])->get(route('panel.ai_drafts.create'))->assertOk()->assertSee('Press and speak')->assertDontSee('my_voice.')->assertDontSee('ai_drafts.card');
        $this->post(route('panel.ai_drafts.mic'), ['on' => 0]);
        $this->assertNull(Mic::since($this->business->fresh(), $this->user));
    }

    public function test_nothing_shows_while_ai_is_off(): void
    {
        $this->post(route('panel.ai_drafts.mic'), ['on' => 1]);
        $this->enableAi($this->business, false);
        $html = (string) $this->get(route('panel.ai_drafts.create'))->getContent();
        $this->assertStringNotContainsString('voice_mic', $html);
        $this->assertStringNotContainsString('ব্রাউজারের কোম্পানি', $html);

        foreach (self::FORMS as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('ai_drafts/create?kind', false);
        }
    }

    public function test_every_form_has_the_way_in_with_its_kind_chosen(): void
    {
        foreach (self::FORMS as $kind => $route) {
            $this->get(route($route))->assertOk()->assertSee(route('panel.ai_drafts.create', ['kind' => $kind]), false);
            $this->assertStringContainsString('<option value="'.$kind.'" selected', (string) $this->get(route('panel.ai_drafts.create', ['kind' => $kind]))->assertOk()->getContent());
        }

        $this->get(route('panel.ai_drafts.create', ['kind' => 'rubbish']))->assertOk();
        // Somebody who may only write costs sees it there and nowhere else.
        $this->signInStaff($this->business, 'viewer');
        Role::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'viewer')->firstOrFail()->syncPermissions(['core.business.profile.view', 'core.report.dashboard.view', 'core.ledger.expense.create', 'core.ledger.expense.view', 'core.ledger.expense.confirm_ai', 'core.ledger.income.create', 'core.ledger.income.view', 'ai.assistant.entry.create']);
        $this->freshAccess();
        $this->get(route('panel.expenses.create'))->assertOk()->assertSee('ai_drafts/create?kind=expense', false);
        $this->get(route('panel.incomes.create'))->assertOk()->assertDontSee('ai_drafts/create?kind', false);
    }

    /** @return array<string, array{string, string, int}> */
    public static function said(): array
    {
        return [
            'a cost' => ['expense', 'গতকাল সেচ খরচ দিলাম ১২০০ টাকা', 1200],
            'a sale' => ['sale', 'রহিমের কাছে ৫ মণ ধান বিক্রি করলাম ৬০০০ টাকায়, ২০০০ বাকি', 6000],
            'a purchase' => ['purchase', 'রহিমের কাছ থেকে ২ বস্তা সার কিনলাম 2800 টাকায়', 2800],
            'money received' => ['collection', 'রহিম ৫০০ টাকা জমা দিল', 500],
        ];
    }

    #[DataProvider('said')]
    public function test_the_four_kinds_of_the_plan_become_a_draft_and_nothing_is_written(string $kind, string $words, int $taka): void
    {
        $party = new Party(['name' => 'রহিম']);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);
        $before = $this->vouchers();
        $this->post(route('panel.ai_drafts.store'), ['text' => $words, 'input_mode' => 'voice', 'client_request_id' => (string) Str::uuid()])->assertRedirect()->assertSessionHasNoErrors();
        $draft = AiDraft::everywhere()->sole();
        $this->assertSame([AiDraft::DRAFTED, $kind, 'voice'], [$draft->status, $draft->draft_kind, $draft->input_mode]);
        $this->assertStringContainsString((string) $taka, json_encode($draft->draft['values']));
        $this->assertSame($before, $this->vouchers(), 'nothing before the press');
        $this->get(route('panel.ai_drafts.show', $draft))->assertOk()->assertSee('আপনি বলেছেন')->assertSee(__('ai_drafts.card.confirm'));
    }

    public function test_a_made_up_way_of_writing_is_refused_and_a_typed_one_stays_typed(): void
    {
        $send = fn (mixed $mode) => $this->from(route('panel.ai_drafts.create'))->post(route('panel.ai_drafts.store'), ['text' => 'চা নাস্তা খরচ ৫০ টাকা', 'input_mode' => $mode, 'client_request_id' => (string) Str::uuid()]);
        $send('photo')->assertSessionHasErrors('input_mode');
        $send(['voice'])->assertSessionHasErrors('input_mode');
        $this->assertCount(0, FakeProvider::$calls);
        $send('text')->assertSessionHasNoErrors();
        $this->assertSame('text', AiDraft::everywhere()->sole()->input_mode);
    }

    public function test_a_home_shows_the_way_in_only_after_its_owner_let_ai_read(): void
    {
        ['user' => $user, 'business' => $home] = $this->signInOwner('personal');
        BusinessBooks::setUp($home);
        $this->enableAi($home);
        $this->consentAi($user);
        $this->get(route('panel.expenses.create'))->assertOk()->assertDontSee('ai_drafts/create?kind', false);
        // Nor may anybody speak there: the voice would go to the maker of the browser for a sentence that is refused.
        Mic::set($home, $user, true);
        $this->get(route('panel.ai_drafts.create'))->assertOk()->assertDontSee('SpeechRecognition', false)->assertDontSee('id="text"', false)->assertSee(__('ai_drafts.messages.home_off'));
        HomeAi::set($home, true, $user);
        $this->get(route('panel.ai_drafts.create'))->assertOk()->assertSee('SpeechRecognition', false);
        $this->get(route('panel.expenses.create'))->assertOk()->assertSee('ai_drafts/create?kind=expense', false);
        $this->assertTrue(HomeAi::allowed($home->fresh()));
    }
}
