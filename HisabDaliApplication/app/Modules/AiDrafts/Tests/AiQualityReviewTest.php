<?php

namespace App\Modules\AiDrafts\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\AiDrafts\Support\DraftJobs;
use App\Modules\AiDrafts\Support\EntryDrafts;
use App\Modules\AiDrafts\Support\QualityMeasures;
use App\Modules\AiDrafts\Support\ReviewSampler;
use App\Modules\Operations\Models\JobRun;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M36.08 quality: the admin page with the BR-M36.08-01 measures and no text
 * or names, the CSV, the weekly sampler (strata, never twice), the review
 * form (fields needed for model/number/name errors, version check, masking
 * gap clears the text), skip, and the hourly close of stale drafts. Written
 * by hand; not run in the build box (no vendor/).
 */
class AiQualityReviewTest extends TestCase
{
    use AiTestSetup;
    use RefreshDatabase;

    private Business $business;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiSetUp();
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        $this->enableAi($this->business);
        $this->consentAi($this->user);
    }

    protected function tearDown(): void
    {
        $this->aiTearDown();
        parent::tearDown();
    }

    /** A draft row as the M36.02 flow leaves it, dated $at. */
    private function row(string $status, CarbonImmutable $at, array $more = []): AiDraft
    {
        $d = new AiDraft;
        $d->forceFill($more + [
            'business_id' => $this->business->id, 'user_id' => $this->user->id, 'input_mode' => 'text',
            'input_text_masked' => '[PERSON_1] কাছে ৫ মণ ধান বিক্রি করলাম', 'draft_kind' => 'sale', 'status' => $status,
            'prompt_version' => 'entry_draft@1', 'latency_ms' => 1500, 'cost_paisa' => 20,
            'draft_fields' => ['party', 'lines.qty'], 'edited_fields' => $status === AiDraft::CHANGED ? ['lines.qty'] : [],
            'resolved_fields' => [], 'diffs' => [],
            'discard_reason' => $status === AiDraft::DISCARDED ? 'wrong_amount' : null,
            'error_code' => $status === AiDraft::FAILED ? 'not_understood' : null,
        ]);
        $d->save();
        $d->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $d;
    }

    private function lastWeek(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfWeek(CarbonImmutable::MONDAY)->subWeek()->addDays(2)->setTime(10, 0);
    }

    public function test_the_quality_page_shows_rates_and_no_text(): void
    {
        $at = CarbonImmutable::now()->subDay();
        $this->row(AiDraft::CONFIRMED, $at);
        $this->row(AiDraft::CHANGED, $at);
        $this->row(AiDraft::DISCARDED, $at);
        $this->row(AiDraft::FAILED, $at);

        $this->signInAdmin(['super']);
        $this->get(route('admin.ai_quality.index'))->assertOk()
            ->assertSee(__('ai_quality.title'))
            ->assertSee(__('ai_quality.measures.unchanged_rate'))
            ->assertDontSee('ধান বিক্রি করলাম')
            ->assertDontSee($this->business->name);

        $this->get(route('admin.ai_quality.index', ['from' => '2026-01-01', 'to' => '2026-12-31']))->assertSessionHasErrors('from');

        $csv = $this->get(route('admin.ai_quality.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString(__('ai_quality.csv.prompt_version'), $csv);
        $this->assertStringNotContainsString('ধান বিক্রি', $csv);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.assistant.quality.exported')->exists());
    }

    /** Batch 51: a day is Dhaka's. What was said at 2 at night belongs to that day and not to the one before. */
    public function test_the_hours_after_midnight_belong_to_the_new_day(): void
    {
        $day = CarbonImmutable::parse('2026-12-21', 'Asia/Dhaka'); // a Monday
        $this->row(AiDraft::CONFIRMED, $day->setTime(2, 0)->utc());
        $this->row(AiDraft::CONFIRMED, $day->subDay()->setTime(23, 0)->utc());
        $this->row(AiDraft::CONFIRMED, $day->addDay()->setTime(2, 0)->utc());

        $this->assertCount(1, QualityMeasures::rows($day, $day));
        $weeks = QualityMeasures::weekly(2, [], $day->addDays(3)->setTime(3, 0));
        $this->assertSame([['2026-12-21', 2], ['2026-12-14', 1]], array_map(fn (array $w) => [$w['from'], $w['U']], $weeks));
    }

    public function test_a_panel_user_cannot_open_the_admin_pages(): void
    {
        $this->get(route('admin.ai_quality.index'))->assertRedirect();
        $this->get(route('admin.ai_review.index'))->assertRedirect();
    }

    public function test_the_sampler_takes_last_weeks_drafts_by_stratum_once(): void
    {
        $at = $this->lastWeek();
        $this->row(AiDraft::DISCARDED, $at);
        $this->row(AiDraft::CHANGED, $at);
        $this->row(AiDraft::CONFIRMED, $at);
        $this->row(AiDraft::FAILED, $at);
        $this->row(AiDraft::DISCARDED, $at, ['discard_reason' => 'changed_mind']);
        $this->row(AiDraft::CONFIRMED, CarbonImmutable::now(), []);

        $result = ReviewSampler::run(null, 'seed-1');
        $this->assertSame(['discarded' => 1, 'edited' => 1, 'unchanged' => 1, 'failed' => 1], $result['taken']);
        $this->assertSame(4, AiReviewItem::query()->count());
        $this->assertTrue(JobRun::query()->where('job', 'ai.review_sample')->where('status', JobRun::DONE)->exists());

        ReviewSampler::run(null, 'seed-2');
        $this->assertSame(4, AiReviewItem::query()->count(), 'a draft is never sampled twice');
    }

    public function test_a_review_needs_the_wrong_fields_and_the_current_version(): void
    {
        $draft = $this->row(AiDraft::CHANGED, $this->lastWeek());
        ReviewSampler::run(null, 'seed');
        $item = AiReviewItem::query()->where('ai_draft_id', $draft->id)->sole();

        $this->signInAdmin(['super']);
        $this->get(route('admin.ai_review.index'))->assertOk()->assertSee($item->businessTag());
        $this->get(route('admin.ai_review.show', $item))->assertOk()
            ->assertSee('[PERSON_1]')->assertDontSee($this->business->name)->assertDontSee($this->user->name);

        $this->put(route('admin.ai_review.update', $item), ['verdict' => 'model_error', 'version' => 1])->assertSessionHasErrors('error_fields');

        $this->put(route('admin.ai_review.update', $item), ['verdict' => 'model_error', 'error_fields' => ['lines.qty'], 'note' => 'পরিমাণ ভুল পড়েছে', 'version' => 1])
            ->assertRedirect(route('admin.ai_review.index'))->assertSessionHas('success');
        $item->refresh();
        $this->assertSame(AiReviewItem::REVIEWED, $item->status);
        $this->assertSame(['lines.qty'], $item->error_fields);
        $this->assertSame(2, $item->version);

        // A second reviewer with the old page.
        $this->put(route('admin.ai_review.update', $item), ['verdict' => 'correct', 'version' => 1])
            ->assertSessionHas('error', __('ai_review.messages.review_changed'));
        $this->assertSame('model_error', $item->fresh()->verdict);
    }

    public function test_a_masking_gap_clears_the_text_at_once(): void
    {
        $draft = $this->row(AiDraft::DISCARDED, $this->lastWeek());
        ReviewSampler::run(null, 'seed');
        $item = AiReviewItem::query()->where('ai_draft_id', $draft->id)->sole();

        $this->signInAdmin(['super']);
        $this->put(route('admin.ai_review.update', $item), ['verdict' => 'masking_gap', 'version' => 1])->assertSessionHas('success');

        $draft->refresh();
        $this->assertNull($draft->input_text_masked);
        $this->assertNotNull($draft->text_cleared_at);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.assistant.review.masking_gap')->exists());
    }

    public function test_an_item_can_be_skipped_with_a_reason(): void
    {
        $draft = $this->row(AiDraft::FAILED, $this->lastWeek());
        ReviewSampler::run(null, 'seed');
        $item = AiReviewItem::query()->where('ai_draft_id', $draft->id)->sole();

        $this->signInAdmin(['super']);
        $this->post(route('admin.ai_review.skip', $item), ['reason' => 'ছোট', 'version' => 1])->assertSessionHasErrors('reason');
        $this->post(route('admin.ai_review.skip', $item), ['reason' => 'লেখাটি পরীক্ষার জন্য দেওয়া হয়েছিল', 'version' => 1])->assertSessionHas('success');
        $this->assertSame(AiReviewItem::SKIPPED, $item->fresh()->status);
    }

    public function test_stale_and_module_off_drafts_are_closed_by_the_hourly_job(): void
    {
        $old = $this->row(AiDraft::DRAFTED, CarbonImmutable::now()->subDays(2));
        $fresh = $this->row(AiDraft::DRAFTED, CarbonImmutable::now()->subMinutes(5));

        EntryDrafts::closeStale();
        $this->assertSame('timeout', $old->fresh()->discard_reason);
        $this->assertSame(AiDraft::DRAFTED, $fresh->fresh()->status);

        $this->enableAi($this->business, false);
        DraftJobs::closeStale();
        $this->assertSame('module_off', $fresh->fresh()->discard_reason);
    }
}
