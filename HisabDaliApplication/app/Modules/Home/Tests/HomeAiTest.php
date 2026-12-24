<?php

namespace App\Modules\Home\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\AiDrafts\Support\DraftException;
use App\Modules\AiDrafts\Support\EntryDrafts;
use App\Modules\AiDrafts\Support\Reviews;
use App\Modules\AiDrafts\Support\ReviewSampler;
use App\Modules\Home\Support\HomeAi;
use App\Modules\Privacy\Support\Consents;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M52 Nothing of a personal or family book goes to AI until its owner says so. Added by hand (batch 32). */
class HomeAiTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    private function ready(string $type): void
    {
        $this->setUpHome($type);
        FakeProvider::$calls = [];
        BusinessModule::query()->withoutGlobalScope('business')->updateOrCreate(['business_id' => $this->home->getKey(), 'module' => 'M36'], ['enabled' => true]);
        Consents::setOptional($this->homeOwner, 'ai_processing', true, 'web');
        $this->home->refresh();
        Access::flush();
    }

    private function ask(): ?string
    {
        return AiGateway::complete($this->home->fresh(), $this->homeOwner, 'entry_draft', 'entry_draft', ['text' => 'বাজার করলাম ৫০০ টাকার'], ['json' => true])->error;
    }

    public function test_ai_gets_nothing_while_the_switch_is_off(): void
    {
        foreach (['personal', 'family'] as $type) {
            $this->ready($type);
            $this->assertFalse(HomeAi::allowed($this->home));
            $this->assertSame('home_off', $this->ask());
            $this->assertSame('home_off', EntryDrafts::start($this->home, $this->homeOwner, 'বাজার করলাম ৫০০ টাকার')['error']);
            $this->assertSame([], FakeProvider::$calls);
            $this->assertSame(0, AiCall::query()->withoutGlobalScopes()->count());
        }
    }

    public function test_the_owner_turns_it_on_and_off(): void
    {
        $this->ready('personal');
        $this->get(route('panel.home_privacy.edit'))->assertOk()->assertSee(__('home.privacy.is_off'))->assertDontSee(route('panel.ai_questions.index'));
        $this->put(route('panel.home_privacy.update'), ['on' => '1'])->assertRedirect()->assertSessionHas('success');
        $this->assertTrue(HomeAi::allowed($this->home->refresh()));
        $this->assertNotSame('home_off', $this->ask());
        $this->get(route('panel.home_privacy.edit'))->assertOk()->assertSee(__('home.privacy.is_on'));
        $this->assertSame('home.personal.privacy.ai', AuditLog::query()->where('event', 'home.personal.privacy.ai')->sole()->event);

        $this->put(route('panel.home_privacy.update'), ['on' => '0'])->assertRedirect();
        $this->assertSame('home_off', $this->ask());
    }

    public function test_the_switch_is_the_owners_and_only_a_home_has_it(): void
    {
        $this->ready('family');
        $this->signInStaff($this->home, 'manager');
        $this->put(route('panel.home_privacy.update'), ['on' => '1'])->assertForbidden();
        $this->assertFalse(HomeAi::allowed($this->home->refresh()));

        ['business' => $shop] = $this->signInOwner('retail');
        $this->assertTrue(HomeAi::allowed($shop));
        $this->get(route('panel.home_privacy.edit'))->assertRedirect();
    }

    public function test_what_ai_read_before_is_shut_too_when_the_switch_goes_off(): void
    {
        $this->ready('personal');
        HomeAi::set($this->home, true, $this->homeOwner);
        $made = fn (string $status) => tap(new AiDraft)->forceFill(['business_id' => $this->home->id, 'user_id' => $this->homeOwner->id, 'input_mode' => 'text', 'input_text_masked' => 'কিডনির ওষুধ কিনলাম ৫০০ টাকার',
            'draft_kind' => 'expense', 'status' => $status, 'prompt_version' => 'entry_draft@1', 'draft' => [], 'draft_fields' => [], 'edited_fields' => [], 'resolved_fields' => [], 'diffs' => []])->save();
        $made(AiDraft::DRAFTED);
        $made(AiDraft::CONFIRMED);
        AiDraft::everywhere()->update(['created_at' => '2026-12-16 05:00:00']);
        $week = CarbonImmutable::parse('2026-12-14', 'Asia/Dhaka');
        $this->assertSame(1, ReviewSampler::sample($week, 'a')['taken']['unchanged']);
        $item = AiReviewItem::query()->sole();
        $this->assertStringContainsString('ওষুধ', (string) Reviews::view($item)['text']);

        HomeAi::set($this->home, false, $this->homeOwner);
        $this->assertStringNotContainsString('ওষুধ', json_encode(Reviews::view($item->fresh()), JSON_UNESCAPED_UNICODE));
        $item->delete();
        AiDraft::everywhere()->where('status', AiDraft::DRAFTED)->update(['created_at' => now()]);
        $this->assertSame(0, array_sum(ReviewSampler::sample($week, 'b')['taken']));

        try {
            EntryDrafts::confirm(AiDraft::everywhere()->where('status', AiDraft::DRAFTED)->sole(), [], $this->homeOwner, true);
            $this->fail('A draft was saved while AI is off.');
        } catch (DraftException $e) {
            $this->assertSame('home_off', $e->key);
        }
        $this->assertSame([], FakeProvider::$calls);
    }

    public function test_the_page_has_all_words_in_english(): void
    {
        $this->ready('family');
        $this->app->setLocale('en');
        $html = $this->withSession(['locale' => 'en'])->get(route('panel.home_privacy.edit'))->assertOk()->getContent();
        $this->assertStringNotContainsString('home.privacy.', $html);
    }
}
