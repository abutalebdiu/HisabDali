<?php

namespace App\Modules\Help\Tests;

use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Support\HelpVersion;
use App\Modules\Policies\Models\HelpArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.07 In-app help articles at /admin/app_help (PG-D16): write, check,
 * publish without an app release (help.version + 1), key locked once
 * published, allowed markup only (AC-04), video hosts, tour steps, the
 * version check (FR-ID-05) and that only never-published drafts can be
 * deleted. Written by hand.
 */
class AppHelpArticleCrudTest extends TestCase
{
    use RefreshDatabase;

    private const ARTICLE = [
        'key' => 'sale.credit_or_part',
        'kind' => 'article',
        'screen_key' => 'pg-a39',
        'module_key' => 'core.sales',
        'title_bn' => 'বাকিতে বা আংশিক টাকায় বিক্রি',
        'title_en' => 'Selling on credit or part payment',
        'body_bn' => "## ধাপ\n\n1. **+** চেপে বিক্রি বাছুন।\n2. যত টাকা পেলেন শুধু ততটুকু লিখুন।",
        'body_en' => "## Steps\n\n1. Tap **+** and choose Sale.\n2. Enter only what you received.",
        'sort' => '১০',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->signInFor('admin');
    }

    private function make(array $data = []): AppHelpArticle
    {
        $this->post(route('admin.app_help.store'), $data + self::ARTICLE)->assertSessionHasNoErrors();

        return AppHelpArticle::query()->where('key', $data['key'] ?? self::ARTICLE['key'])->firstOrFail();
    }

    public function test_an_article_is_saved_as_a_draft_with_the_page_upper_cased_and_bangla_digits_read(): void
    {
        $article = $this->make();

        $this->assertSame('PG-A39', $article->screen_key);
        $this->assertSame(10, $article->sort);
        $this->assertSame(AppHelpArticle::DRAFT, $article->status);
        $this->assertSame('draft', $article->state());
        $this->assertSame(AppHelpArticle::DEFAULT_CATEGORY, $article->category);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.help_article.created']);

        $this->get(route('admin.app_help.index'))->assertOk()->assertSee('sale.credit_or_part');
        $this->get(route('admin.app_help.show', $article))->assertOk()->assertSee('বাকিতে বা আংশিক টাকায় বিক্রি');
        $this->get(route('admin.app_help.edit', $article))->assertOk();
    }

    public function test_publishing_needs_no_release_and_moves_help_version_on(): void
    {
        $article = $this->make();
        $before = HelpVersion::current();

        $this->post(route('admin.app_help.publish', $article), ['version' => $article->version])->assertSessionHas('success');

        $article->refresh();
        $this->assertTrue($article->isPublished());
        $this->assertNotNull($article->first_published_at);
        $this->assertSame($before + 1, HelpVersion::current());

        $this->post(route('admin.app_help.unpublish', $article), ['version' => $article->version])->assertSessionHas('success');
        $article->refresh();
        $this->assertSame('unpublished', $article->state());
        $this->assertSame($before + 2, HelpVersion::current());
    }

    public function test_a_stale_version_is_refused(): void
    {
        $article = $this->make();

        $this->post(route('admin.app_help.publish', $article), ['version' => $article->version + 5])->assertSessionHas('error');
        $this->assertFalse($article->fresh()->isPublished());

        $this->put(route('admin.app_help.update', $article), ['version' => $article->version + 5] + self::ARTICLE)
            ->assertSessionHasErrors('version');
    }

    public function test_the_key_is_locked_once_published(): void
    {
        $article = $this->make();
        $this->post(route('admin.app_help.publish', $article), ['version' => 1]);
        $article->refresh();

        $this->put(route('admin.app_help.update', $article), ['key' => 'sale.other', 'version' => $article->version] + self::ARTICLE)
            ->assertSessionHasErrors('key');

        $this->put(route('admin.app_help.update', $article), ['title_en' => 'Credit sales', 'version' => $article->version] + self::ARTICLE)
            ->assertSessionHasNoErrors();
        $this->assertSame('Credit sales', $article->fresh()->title_en);
    }

    public function test_pictures_html_and_outside_links_are_refused(): void
    {
        $this->post(route('admin.app_help.store'), ['body_bn' => "দেখুন:\n\n![ছবি](https://example.com/a.png)"] + self::ARTICLE)
            ->assertSessionHasErrors('body_bn');
        $this->post(route('admin.app_help.store'), ['body_en' => 'Click <b>here</b> to go on and finish it.'] + self::ARTICLE)
            ->assertSessionHasErrors('body_en');
        $this->post(route('admin.app_help.store'), ['body_en' => 'Read more at [this page](https://evil.example.com/page) please.'] + self::ARTICLE)
            ->assertSessionHasErrors('body_en');

        $this->assertSame(0, AppHelpArticle::query()->count());
    }

    public function test_a_video_needs_an_allowed_host_and_its_length(): void
    {
        config(['hisabdali.help.help.video_hosts' => ['youtube.com', 'www.youtube.com']]);

        $this->post(route('admin.app_help.store'), ['video_url' => 'https://vimeo.com/1'] + self::ARTICLE + ['video_seconds' => 90])
            ->assertSessionHasErrors('video_url');
        $this->post(route('admin.app_help.store'), ['video_url' => 'https://www.youtube.com/watch?v=abc'] + self::ARTICLE)
            ->assertSessionHasErrors('video_seconds');

        $article = $this->make(['video_url' => 'https://www.youtube.com/watch?v=abc', 'video_seconds' => '৯০']);
        $this->assertSame(90, $article->video_seconds);
    }

    public function test_a_tour_step_needs_its_tour_and_a_free_anchor(): void
    {
        $step = [
            'key' => 'tour.first_run.fab', 'kind' => 'tour_step', 'screen_key' => 'PG-A13', 'module_key' => '',
            'title_bn' => 'নতুন এন্ট্রি', 'title_en' => 'New entry',
            'body_bn' => 'বিক্রি বা খরচ লিখতে এই বোতাম চাপুন', 'body_en' => 'Tap this to record a sale or cost',
            'sort' => 10,
        ];

        $this->post(route('admin.app_help.store'), $step)->assertSessionHasErrors(['tour_key', 'anchor_key']);

        $this->post(route('admin.app_help.store'), $step + ['tour_key' => 'first_run', 'anchor_key' => 'home.quick_entry_fab'])->assertSessionHasNoErrors();
        $this->post(route('admin.app_help.store'), ['key' => 'tour.first_run.fab2'] + $step + ['tour_key' => 'first_run', 'anchor_key' => 'home.quick_entry_fab'])
            ->assertSessionHasErrors('anchor_key');

        $this->post(route('admin.app_help.store'), ['key' => 'tour.first_run.bold', 'body_en' => 'Tap **this** button now'] + $step + ['tour_key' => 'first_run', 'anchor_key' => 'nav.farm'])
            ->assertSessionHasErrors('body_en');
    }

    public function test_only_a_never_published_draft_can_be_deleted(): void
    {
        $draft = $this->make();
        $this->delete(route('admin.app_help.destroy', $draft))->assertRedirect(route('admin.app_help.index'));
        $this->assertDatabaseMissing('help_articles', ['id' => $draft->id]);

        $article = $this->make(['key' => 'sale.collection']);
        $this->post(route('admin.app_help.publish', $article), ['version' => 1]);
        $article->refresh();
        $this->post(route('admin.app_help.unpublish', $article), ['version' => $article->version]);

        $this->delete(route('admin.app_help.destroy', $article))->assertSessionHas('error');
        $this->assertDatabaseHas('help_articles', ['id' => $article->id]);
    }

    public function test_website_help_rows_are_not_in_app_help(): void
    {
        HelpArticle::create([
            'category' => 'sales', 'title_bn' => 'ওয়েবসাইটের লেখা', 'title_en' => 'Website text',
            'body_bn' => 'ওয়েবসাইটের সাহায্য কেন্দ্রের লেখা।', 'body_en' => 'Text of the website help centre.',
            'sort' => 1, 'status' => 'published',
        ]);

        $this->assertSame(0, AppHelpArticle::query()->count());
        $this->get(route('admin.app_help.index'))->assertOk()->assertDontSee('ওয়েবসাইটের লেখা');
    }

    public function test_an_admin_without_the_content_key_is_turned_away(): void
    {
        $this->signInAdmin(['finance']);

        $this->get(route('admin.app_help.index'))->assertForbidden();
        $this->post(route('admin.app_help.store'), self::ARTICLE)->assertForbidden();
    }
}
