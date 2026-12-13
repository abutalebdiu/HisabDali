<?php

namespace App\Modules\Help\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\FeedbackError;
use App\Modules\Help\Support\Feedbacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.07 "মতামত পাঠান" and "আমার মতামত" in the web panel: the SRS checks,
 * the daily limit (AC-03), no diagnostics when the box is unticked (AC-08),
 * only one's own messages (FR-16), a business the sender has left is
 * dropped, and only known diagnostics keys are kept (BR-05). Written by hand.
 */
class PanelFeedbackTest extends TestCase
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

    private function form(array $data = []): array
    {
        return $data + [
            'category' => 'bug',
            'message' => 'মেমো শেয়ার করতে গেলে পাতা আটকে যায়।',
            'screen_key' => 'PG-W13',
            'module_key' => 'core.sales',
            'include_diagnostics' => '1',
        ];
    }

    public function test_the_form_opens_with_the_page_filled(): void
    {
        $this->get(route('panel.feedback.create', ['screen' => 'pg-w13', 'module' => 'core.sales', 'category' => 'bug']))->assertOk()
            ->assertSee('name="screen_key" value="PG-W13"', false)
            ->assertSee('name="module_key" value="core.sales"', false)
            ->assertSee(__('feedback.show_what_goes'));
    }

    public function test_a_message_is_sent_with_the_business_and_only_the_page_language(): void
    {
        $this->post(route('panel.feedback.store'), $this->form(['rating' => '৪', 'callback_requested' => '1']))
            ->assertRedirect(route('panel.feedback.index'))
            ->assertSessionHas('success');

        $feedback = Feedback::query()->messages()->sole();
        $this->assertSame(Feedback::NEW, $feedback->status);
        $this->assertSame($this->user->getKey(), $feedback->user_id);
        $this->assertSame($this->business->getKey(), $feedback->business_id);
        $this->assertSame(4, $feedback->rating);
        $this->assertTrue($feedback->callback_requested);
        $this->assertNull($feedback->app_build);
        $this->assertSame(['locale'], array_keys((array) $feedback->diagnostics));
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.account.feedback.sent', 'subject_id' => $feedback->id]);
    }

    public function test_unticking_phone_details_sends_none(): void
    {
        $this->post(route('panel.feedback.store'), $this->form(['include_diagnostics' => null]))->assertSessionHasNoErrors();

        $this->assertSame([], (array) Feedback::query()->messages()->sole()->diagnostics);
    }

    public function test_the_srs_checks(): void
    {
        $this->post(route('panel.feedback.store'), $this->form(['category' => 'praise']))->assertSessionHasErrors('category');
        $this->post(route('panel.feedback.store'), $this->form(['message' => 'ছোট']))->assertSessionHasErrors('message');
        $this->post(route('panel.feedback.store'), $this->form(['message' => str_repeat('ক', 1001)]))->assertSessionHasErrors('message');
        $this->post(route('panel.feedback.store'), $this->form(['rating' => '6']))->assertSessionHasErrors('rating');
        $this->post(route('panel.feedback.store'), $this->form(['screen_key' => 'home']))->assertSessionHasErrors('screen_key');

        $this->assertSame(0, Feedback::query()->count());
    }

    public function test_the_daily_limit_stops_the_next_message(): void
    {
        config(['hisabdali.help.feedback.max_per_user_day' => 2]);

        $this->post(route('panel.feedback.store'), $this->form())->assertSessionHasNoErrors();
        $this->post(route('panel.feedback.store'), $this->form(['message' => 'দ্বিতীয় বার লিখছি, আবার আটকে গেছে।']))->assertSessionHasNoErrors();
        $this->post(route('panel.feedback.store'), $this->form(['message' => 'তৃতীয় বার লিখছি, এখনো আটকে আছে।']))
            ->assertSessionHas('error', __('feedback.daily_limit_web'));

        $this->assertSame(2, Feedback::query()->messages()->count());

        try {
            Feedbacks::send($this->user, ['category' => 'idea', 'message' => 'আরেকটা পরামর্শ দিতে চাই।']);
            $this->fail('The limit was not applied.');
        } catch (FeedbackError $e) {
            $this->assertSame('RATE_LIMITED', $e->errorCode);
            $this->assertSame(429, $e->status());
        }
    }

    public function test_my_feedback_lists_only_my_messages_with_the_reply(): void
    {
        [$mine] = Feedbacks::send($this->user, ['category' => 'question', 'message' => 'ভুল বিক্রি কীভাবে বাতিল করব?']);
        Feedbacks::reply($mine, User::factory()->create(), 'বিক্রি খুলে ⋮ থেকে বাতিল করুন।', 1);

        Feedbacks::send(User::factory()->create(), ['category' => 'bug', 'message' => 'অন্য একজনের পাঠানো সমস্যা।']);

        $this->get(route('panel.feedback.index'))->assertOk()
            ->assertSee('ভুল বিক্রি কীভাবে বাতিল করব?')
            ->assertSee('বিক্রি খুলে ⋮ থেকে বাতিল করুন।')
            ->assertDontSee('অন্য একজনের পাঠানো সমস্যা।');
    }

    public function test_a_business_the_sender_does_not_belong_to_is_dropped(): void
    {
        $other = $this->signInOwner()['business'];

        [$feedback] = Feedbacks::send($this->user, ['category' => 'bug', 'message' => 'অন্য ব্যবসা থেকে পাঠানো সমস্যা।', 'business_id' => $other->getKey()]);

        $this->assertNull($feedback->business_id);
    }

    public function test_only_known_diagnostics_keys_are_kept(): void
    {
        $clean = Feedbacks::cleanDiagnostics(['app_build' => 121, 'locale' => 'bn', 'party_name' => 'রহিম', 'cash_balance' => 5000]);

        $this->assertSame(['app_build', 'locale'], array_keys($clean));
        $this->assertSame(['party_name', 'cash_balance'], Feedbacks::unknownDiagnostics(['app_build' => 121, 'party_name' => 'রহিম', 'cash_balance' => 5000]));
    }
}
