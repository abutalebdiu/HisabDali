<?php

namespace App\Modules\Help\Tests;

use App\Models\User;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\Feedbacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.07 The feedback inbox at /admin/feedback (PG-D16): filters, opening a
 * new message marks it seen (FR-13), a reply answers it (AC-05), a stale
 * version is refused (AC-06), no full mobile number in a reply, closing and
 * reopening (with a note), votes never listed, masked mobile. Written by hand.
 */
class FeedbackAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->sender = User::factory()->create(['mobile' => '+8801712345678']);
        $this->signInFor('admin');
    }

    private function message(array $data = []): Feedback
    {
        [$feedback] = Feedbacks::send($this->sender, $data + [
            'category' => Feedback::BUG,
            'message' => 'মেমো শেয়ার করতে গেলে অ্যাপ আটকে যায়।',
            'screen_key' => 'PG-A42',
            'app_build' => 121,
            'diagnostics' => ['app_build' => 121, 'device_model' => 'Symphony Z60'],
        ]);

        return $feedback;
    }

    public function test_the_inbox_lists_and_filters_messages(): void
    {
        $this->message();
        $this->message(['category' => Feedback::IDEA, 'message' => 'বাকির তালিকায় দিনের হিসাব চাই।', 'screen_key' => 'PG-A38', 'app_build' => 118]);

        $this->get(route('admin.feedback.index'))->assertOk()
            ->assertSee('মেমো শেয়ার করতে')
            ->assertSee('বাকির তালিকায়');

        $this->get(route('admin.feedback.index', ['category' => 'idea']))->assertOk()
            ->assertSee('বাকির তালিকায়')->assertDontSee('মেমো শেয়ার করতে');

        $this->get(route('admin.feedback.index', ['screen' => 'PG-A42', 'build' => 121]))->assertOk()
            ->assertSee('মেমো শেয়ার করতে')->assertDontSee('বাকির তালিকায়');
    }

    public function test_votes_are_not_in_the_inbox(): void
    {
        $article = new AppHelpArticle([
            'key' => 'sale.credit', 'screen_key' => 'PG-A39', 'title_bn' => 'বাকিতে বিক্রি', 'title_en' => 'Credit sale',
            'body_bn' => 'বাকিতে বিক্রি লেখার নিয়ম এখানে আছে।', 'body_en' => 'How to record a sale on credit is here.',
        ]);
        $article->forceFill(['status' => AppHelpArticle::PUBLISHED, 'first_published_at' => now()])->save();
        [$vote] = Feedbacks::vote($this->sender, ['help_article_id' => $article->id, 'helpful' => true]);

        $this->get(route('admin.feedback.index'))->assertOk()->assertDontSee($vote->id);
        $this->get(route('admin.feedback.show', $vote))->assertNotFound();
    }

    public function test_opening_a_new_message_marks_it_seen_and_masks_the_mobile(): void
    {
        $feedback = $this->message();

        $this->get(route('admin.feedback.show', $feedback))->assertOk()
            ->assertSee('Symphony Z60')
            ->assertDontSee('01712345678');

        $feedback->refresh();
        $this->assertSame(Feedback::SEEN, $feedback->status);
        $this->assertSame(2, $feedback->version);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.feedback.seen', 'subject_id' => $feedback->id]);
    }

    public function test_a_reply_answers_the_message_and_the_user_sees_it(): void
    {
        $feedback = $this->message();

        $this->post(route('admin.feedback.reply', $feedback), ['reply_text' => 'নতুন সংস্করণে ঠিক করা হয়েছে, অ্যাপটা আপডেট করে নিন।', 'version' => $feedback->version])
            ->assertRedirect(route('admin.feedback.show', $feedback));

        $feedback->refresh();
        $this->assertSame(Feedback::ANSWERED, $feedback->status);
        $this->assertNotNull($feedback->replied_at);
        $this->assertSame('নতুন সংস্করণে ঠিক করা হয়েছে, অ্যাপটা আপডেট করে নিন।', $feedback->reply_text);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.feedback.replied']);
    }

    public function test_reply_and_close_closes_it(): void
    {
        $feedback = $this->message();

        $this->post(route('admin.feedback.reply', $feedback), ['reply_text' => 'ধন্যবাদ, জানানোর জন্য।', 'version' => 1, 'close' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(Feedback::CLOSED, $feedback->fresh()->status);
    }

    public function test_a_stale_version_is_refused(): void
    {
        $feedback = $this->message();
        $admin = User::factory()->create();
        Feedbacks::reply($feedback, $admin, 'প্রথম উত্তর দেওয়া হলো', 1);

        $this->post(route('admin.feedback.reply', $feedback), ['reply_text' => 'দ্বিতীয় উত্তর', 'version' => 1])->assertSessionHas('error');
        $this->assertSame('প্রথম উত্তর দেওয়া হলো', $feedback->fresh()->reply_text);
    }

    public function test_a_full_mobile_number_cannot_be_written_in_a_reply(): void
    {
        $feedback = $this->message();

        $this->post(route('admin.feedback.reply', $feedback), ['reply_text' => 'এই নম্বরে ফোন দিন ০১৭১১-২২২৩৩৩', 'version' => 1])
            ->assertSessionHasErrors('reply_text');
        $this->assertSame(Feedback::NEW, $feedback->fresh()->status);
    }

    public function test_closing_and_reopening_needs_a_note(): void
    {
        $feedback = $this->message();

        $this->patch(route('admin.feedback.update', $feedback), ['status' => 'closed', 'version' => 1])->assertSessionHasNoErrors();
        $feedback->refresh();
        $this->assertSame(Feedback::CLOSED, $feedback->status);

        $this->patch(route('admin.feedback.update', $feedback), ['status' => 'seen', 'version' => $feedback->version])->assertSessionHasErrors('internal_note');
        $this->assertSame(Feedback::CLOSED, $feedback->fresh()->status);

        $this->patch(route('admin.feedback.update', $feedback), ['status' => 'seen', 'internal_note' => 'আবার একই সমস্যা জানিয়েছেন', 'version' => $feedback->version])
            ->assertSessionHasNoErrors();
        $this->assertSame(Feedback::SEEN, $feedback->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.feedback.status_changed']);
    }

    public function test_an_answered_message_cannot_go_back_to_new(): void
    {
        $feedback = $this->message();
        Feedbacks::reply($feedback, User::factory()->create(), 'উত্তর দেওয়া হলো', 1);
        $feedback->refresh();

        $this->patch(route('admin.feedback.update', $feedback), ['status' => 'new', 'version' => $feedback->version])->assertSessionHas('error');
        $this->assertSame(Feedback::ANSWERED, $feedback->fresh()->status);
    }

    public function test_an_admin_without_the_user_key_is_turned_away(): void
    {
        $feedback = $this->message();
        $this->signInAdmin(['finance']);

        $this->get(route('admin.feedback.index'))->assertForbidden();
        $this->post(route('admin.feedback.reply', $feedback), ['reply_text' => 'উত্তর', 'version' => 1])->assertForbidden();
    }
}
