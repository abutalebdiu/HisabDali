<?php

namespace App\Modules\Help\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\HelpCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.07 Help in the web panel: the help page with search and "এই পাতার
 * সাহায্য", the article page, the "?" link, hidden drafts and switched-off
 * modules (AC-07), and one vote per person that a later one replaces
 * (FR-12). Written by hand.
 */
class PanelHelpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner();
    }

    private function article(array $data = [], string $status = AppHelpArticle::PUBLISHED): AppHelpArticle
    {
        $article = new AppHelpArticle($data + [
            'key' => 'sale.credit_or_part',
            'screen_key' => 'PG-A39',
            'module_key' => 'core.sales',
            'title_bn' => 'বাকিতে বা আংশিক টাকায় বিক্রি',
            'title_en' => 'Selling on credit or part payment',
            'body_bn' => "যত টাকা পেলেন শুধু ততটুকু **টাকা পেলাম** ঘরে লিখুন।",
            'body_en' => 'Enter only what you received under **Amount received**.',
        ]);
        $article->forceFill(['status' => $status, 'first_published_at' => $status === AppHelpArticle::PUBLISHED ? now() : null])->save();

        return $article;
    }

    public function test_the_help_page_lists_published_articles_and_searches(): void
    {
        $this->article();
        $this->article(['key' => 'ledger.expense', 'screen_key' => 'PG-A46', 'module_key' => 'core.ledger', 'title_bn' => 'খরচ লিখবেন কীভাবে', 'title_en' => 'Adding an expense']);
        $this->article(['key' => 'draft.one', 'title_bn' => 'খসড়া লেখা এখনো তৈরি হচ্ছে', 'title_en' => 'Draft'], AppHelpArticle::DRAFT);

        $this->get(route('panel.help.index'))->assertOk()
            ->assertSee('বাকিতে বা আংশিক টাকায় বিক্রি')
            ->assertSee('খরচ লিখবেন কীভাবে')
            ->assertDontSee('খসড়া লেখা এখনো তৈরি হচ্ছে');

        $this->get(route('panel.help.index', ['q' => 'খরচ']))->assertOk()
            ->assertSee('খরচ লিখবেন কীভাবে')
            ->assertDontSee('বাকিতে বা আংশিক টাকায় বিক্রি');
    }

    public function test_help_for_a_web_page_shows_the_articles_of_the_app_pages_it_stands_for(): void
    {
        $this->article();

        $this->get(route('panel.help.index', ['screen' => 'PG-W13']))->assertOk()
            ->assertSee(__('help.for_this_page'))
            ->assertSee('বাকিতে বা আংশিক টাকায় বিক্রি');

        $this->get(route('panel.help.index', ['screen' => 'PG-W15']))->assertOk()
            ->assertSee(__('help.none_for_page'));

        $this->assertTrue(HelpCatalog::hasHelp($this->business, 'PG-W13'));
        $this->assertFalse(HelpCatalog::hasHelp($this->business, 'PG-W15'));
    }

    public function test_the_question_mark_link_shows_only_where_there_is_help(): void
    {
        $this->article();

        $html = view('help::partials.link', ['screen' => 'PG-W13'])->render();
        $this->assertStringContainsString(route('panel.help.index', ['screen' => 'PG-W13']), $html);

        HelpCatalog::flush();
        $this->assertSame('', trim(view('help::partials.link', ['screen' => 'PG-W15'])->render()));
    }

    public function test_an_article_opens_and_a_draft_does_not(): void
    {
        $article = $this->article();
        $draft = $this->article(['key' => 'draft.one'], AppHelpArticle::DRAFT);

        $this->get(route('panel.help.show', $article))->assertOk()
            ->assertSee('<strong>টাকা পেলাম</strong>', false)
            ->assertSee(__('help.helpful_question'));

        $this->get(route('panel.help.show', $draft))->assertNotFound();
    }

    public function test_articles_of_a_switched_off_module_are_hidden(): void
    {
        $article = $this->article();
        $code = ModuleSwitch::code('core.sales');
        $this->assertNotNull($code);

        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => $code], ['enabled' => false]);
        ModuleSwitch::flush();

        $this->get(route('panel.help.index'))->assertOk()->assertDontSee('বাকিতে বা আংশিক টাকায় বিক্রি');
        $this->get(route('panel.help.show', $article))->assertNotFound();
    }

    public function test_one_vote_per_person_and_a_later_one_replaces_it(): void
    {
        $article = $this->article();

        $this->post(route('panel.help.vote', $article), ['helpful' => '1'])->assertSessionHas('success');
        $this->post(route('panel.help.vote', $article), ['helpful' => '0'])->assertSessionHas('success');

        $votes = Feedback::query()->votes()->where('user_id', $this->user->getKey())->get();
        $this->assertCount(1, $votes);
        $this->assertFalse($votes->first()->helpful);
        $this->assertNull($votes->first()->status);
        $this->assertSame([$article->id => ['yes' => 0, 'no' => 1, 'share' => null]], HelpCatalog::votes([$article->id]));
    }
}
