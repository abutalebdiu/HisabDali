<?php

namespace App\Modules\Help\Tests;

use App\Models\User;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\HelpVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M01.07 The phone endpoints of SRS §10, wired for now in the panel group:
 * GET help/bundle (since_version, taken-down ids), GET feedback (own rows
 * only) and POST feedback (201 new, 200 replay, ID_CONFLICT, unknown
 * diagnostics keys, strict booleans, article votes). Written by hand.
 */
class HelpApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->signInOwner()['user'];
    }

    private function article(array $data = []): AppHelpArticle
    {
        $article = new AppHelpArticle($data + [
            'key' => 'sale.credit_or_part', 'screen_key' => 'PG-A39', 'module_key' => 'core.sales',
            'title_bn' => 'বাকিতে বিক্রি', 'title_en' => 'Credit sale',
            'body_bn' => 'যত টাকা পেলেন শুধু ততটুকু লিখুন।', 'body_en' => 'Enter only what you received.',
        ]);
        $article->forceFill(['status' => AppHelpArticle::PUBLISHED, 'first_published_at' => now()])->save();
        HelpVersion::bump();

        return $article;
    }

    private function payload(array $data = []): array
    {
        return $data + [
            'id' => (string) Str::uuid7(),
            'category' => 'bug',
            'message' => 'মেমো শেয়ার করতে গেলে অ্যাপ আটকে যায়।',
            'rating' => 3,
            'include_diagnostics' => true,
            'diagnostics' => ['app_build' => 121, 'device_model' => 'Symphony Z60', 'unsent_count' => 2],
            'screen_key' => 'PG-A42',
            'device_time' => '2026-12-16T21:00:00+06:00',
        ];
    }

    public function test_the_bundle_gives_published_rows_and_nothing_when_up_to_date(): void
    {
        $article = $this->article();
        $taken = $this->article(['key' => 'sale.old']);
        $taken->forceFill(['status' => AppHelpArticle::DRAFT])->save();
        $version = HelpVersion::bump();

        $this->getJson(route('panel.api_help.bundle'))->assertOk()
            ->assertJsonPath('help_version', $version)
            ->assertJsonCount(1, 'articles')
            ->assertJsonPath('articles.0.id', $article->id)
            ->assertJsonPath('removed_ids', [$taken->id]);

        $this->getJson(route('panel.api_help.bundle', ['since_version' => $version]))->assertOk()
            ->assertJsonPath('articles', [])
            ->assertJsonPath('removed_ids', []);

        $this->getJson(route('panel.api_help.bundle', ['since_version' => 'abc']))->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_a_new_message_is_201_and_a_repeat_is_replayed(): void
    {
        $payload = $this->payload();

        $this->postJson(route('panel.api_help.feedback_store'), $payload, ['X-App-Build' => '121'])->assertCreated()
            ->assertJsonPath('id', $payload['id'])
            ->assertJsonPath('status', 'new');

        $this->postJson(route('panel.api_help.feedback_store'), $payload, ['X-App-Build' => '121'])->assertOk()
            ->assertJsonPath('meta.replayed', true);

        $this->assertSame(1, Feedback::query()->count());
        $this->assertSame(121, Feedback::query()->sole()->app_build);

        $this->postJson(route('panel.api_help.feedback_store'), ['message' => 'একই id দিয়ে অন্য কথা লিখলাম।'] + $payload, ['X-App-Build' => '121'])
            ->assertStatus(409)->assertJsonPath('error.code', 'ID_CONFLICT');
    }

    public function test_bad_fields_are_refused_with_their_names(): void
    {
        $this->postJson(route('panel.api_help.feedback_store'), $this->payload([
            'id' => 'not-a-uuid',
            'rating' => '3',
            'callback_requested' => 'yes',
            'diagnostics' => ['app_build' => 121, 'party_name' => 'রহিম'],
            'device_time' => '16/12/2026',
        ]), ['X-App-Build' => '121'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['id', 'rating', 'callback_requested', 'diagnostics', 'device_time']]]);

        $this->assertSame(0, Feedback::query()->count());
    }

    public function test_diagnostics_off_stores_an_empty_object(): void
    {
        $this->postJson(route('panel.api_help.feedback_store'), $this->payload(['include_diagnostics' => false]), ['X-App-Build' => '121'])->assertCreated();

        $this->assertSame([], (array) Feedback::query()->sole()->diagnostics);
    }

    public function test_the_daily_limit_is_429(): void
    {
        config(['hisabdali.help.feedback.max_per_user_day' => 1]);

        $this->postJson(route('panel.api_help.feedback_store'), $this->payload(), ['X-App-Build' => '121'])->assertCreated();
        $this->postJson(route('panel.api_help.feedback_store'), $this->payload(), ['X-App-Build' => '121'])
            ->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_an_article_vote_is_made_then_replaced_and_not_counted_as_a_message(): void
    {
        config(['hisabdali.help.feedback.max_per_user_day' => 1]);
        $article = $this->article();
        $vote = ['id' => (string) Str::uuid7(), 'category' => 'article_vote', 'help_article_id' => $article->id, 'helpful' => true, 'device_time' => '2026-12-16T10:00:00+06:00'];

        $this->postJson(route('panel.api_help.feedback_store'), $vote)->assertCreated()->assertJsonPath('helpful', true);
        $this->postJson(route('panel.api_help.feedback_store'), ['helpful' => false] + $vote)->assertOk()->assertJsonPath('helpful', false);
        $this->postJson(route('panel.api_help.feedback_store'), ['helpful' => 'yes'] + $vote)->assertStatus(422);

        $this->assertSame(1, Feedback::query()->votes()->count());
        $this->postJson(route('panel.api_help.feedback_store'), $this->payload(), ['X-App-Build' => '121'])->assertCreated();
    }

    public function test_the_feedback_list_has_only_my_messages(): void
    {
        $this->postJson(route('panel.api_help.feedback_store'), $this->payload(), ['X-App-Build' => '121'])->assertCreated();

        $other = new Feedback(['category' => 'idea', 'message' => 'অন্য একজনের পরামর্শ এখানে।']);
        $other->forceFill(['user_id' => User::factory()->create()->getKey(), 'status' => Feedback::NEW])->save();

        $this->getJson(route('panel.api_help.feedback'))->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.category', 'bug')
            ->assertJsonPath('next_cursor', null);
    }
}
