<?php

namespace App\Modules\Policies\Tests;

use App\Models\User;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Tests\PolicyVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M24.04 The public pages of the policies, the lawyer's name and day, and who has to agree anew. Added by hand (batch 49). */
class PolicyPagesTest extends TestCase
{
    use PolicyVersions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_without_anything_published_the_old_text_stands_and_the_rest_is_not_there(): void
    {
        $this->get(route('site.terms'))->assertOk()->assertSee(__('site.terms.sections')[0]['text'])->assertSee(__('policies.draft_line'));
        $this->get(route('site.policy', 'refund'))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee('/policies/', false);
        $this->get('/policies/cookies')->assertNotFound();
    }

    public function test_the_live_version_shows_with_its_day_and_the_older_ones(): void
    {
        $this->travelTo('2027-01-15 04:00:00');
        $this->publish('terms', '1.0', ['body_bn' => "## ১. শুরু\n\nপুরনো কথা"]);
        $this->travelTo('2027-01-31 18:30:00');
        $this->publish('terms', '1.1', ['body_bn' => "## ১. শুরু\n\nনতুন **মোটা** কথা\n\n- এক\n- দুই\n\n## ২. শেষ\n\n<script>alert(1)</script>"]);
        (new PolicyDocument)->forceFill(['doc_type' => 'terms', 'version' => '1.2', 'title_bn' => 'খসড়া', 'title_en' => 'Draft', 'body_bn' => 'গোপন খসড়া', 'body_en' => 'x'])->save();

        $this->get(route('site.terms'))->assertOk()->assertSee('নতুন <strong>মোটা</strong> কথা', false)->assertSee('<li>দুই</li>', false)->assertSee('<h2 id="part-2">২. শেষ</h2>', false)->assertSee('href="#part-2"', false)
            ->assertSee('সংস্করণ ১.১')->assertSee('কার্যকর: ০১-০২-২০২৭')->assertSee('SMS সেবার নাম যোগ হলো')->assertDontSee('<script>alert(1)', false)->assertDontSee('পুরনো কথা')->assertDontSee('গোপন খসড়া')
            ->assertSee(route('site.policy.version', ['terms', '1.0']), false)->assertDontSee(route('site.policy.version', ['terms', '1.2']), false);
        $this->get(route('site.policy.version', ['terms', '1.0']))->assertOk()->assertSee('পুরনো কথা')->assertSee(__('policies.old_version'))->assertSee('কার্যকর: ১৫-০১-২০২৭')->assertSee('href="'.route('site.terms').'"', false);
        $this->get(route('site.policy.version', ['terms', '1.2']))->assertNotFound();
        $this->get(route('site.policy.version', ['privacy', '1.0']))->assertNotFound();
        $this->get(route('site.policy', 'terms'))->assertRedirect(route('site.terms'));

        $page = (string) $this->withSession(['locale' => 'en'])->get(route('site.terms'))->assertOk()->assertSee('Text <strong>bold</strong> 1.1', false)->assertSee('In effect from: 01-02-2027')->assertSee('This text is still a draft')->getContent();
        $this->assertStringNotContainsString('policies.', strip_tags($page));
    }

    public function test_refund_and_sms_rules_are_linked_only_when_they_are_published(): void
    {
        $link = route('site.policy', 'refund');
        $this->get(route('home'))->assertOk()->assertDontSee($link, false);
        $this->publish('refund', '1.0');

        foreach (['home', 'shop.index', 'ads.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee($link, false)->assertDontSee(route('site.policy', 'sms_policy'), false)->assertSee(route('site.terms'), false)->assertSee(route('site.privacy'), false);
        }

        $this->get($link)->assertOk()->assertSee('নীতি refund');
    }

    public function test_an_admin_writes_down_which_lawyer_looked_at_it(): void
    {
        $doc = $this->publish('privacy', '1.0');
        $line = __('policies.draft_line');
        $this->get(route('site.privacy'))->assertSee($line);
        $this->signInFor('admin');
        $this->get(route('admin.policies.index'))->assertOk()->assertSee(__('policies.lawyer.none'));
        $this->get(route('admin.policies.show', $doc))->assertOk()->assertSee(__('policies.lawyer.none'))->assertSee(__('policies.lawyer.help'));
        $check = fn () => collect(LaunchChecks::all())->firstWhere('key', 'policy_lawyer');
        $this->assertFalse($check()['ok']);
        $this->assertStringContainsString('১.০', LaunchChecks::words($check(), 'bad'));

        $this->patch(route('admin.policies.lawyer', $doc), [])->assertSessionHasErrors(['lawyer_name', 'lawyer_on']);
        $this->patch(route('admin.policies.lawyer', $doc), ['lawyer_name' => 'অ্যাডভোকেট সালমা খাতুন', 'lawyer_on' => now('Asia/Dhaka')->addDay()->toDateString()])->assertSessionHasErrors('lawyer_on');
        $this->patch(route('admin.policies.lawyer', $doc), ['lawyer_name' => 'অ্যাডভোকেট সালমা খাতুন', 'lawyer_on' => now('Asia/Dhaka')->subDays(2)->toDateString()])->assertSessionHasNoErrors();
        $this->assertTrue($doc->refresh()->lawyerSaw());
        $this->assertSame('1.0', $doc->version);
        $this->get(route('admin.policies.show', $doc))->assertOk()->assertSee('অ্যাডভোকেট সালমা খাতুন')->assertDontSee(__('policies.lawyer.none'));
        $this->withSession(['locale' => 'en'])->get(route('admin.policies.show', $doc))->assertOk()->assertDontSee('policies.lawyer.');
        $this->withSession(['locale' => 'bn']);
        $this->assertTrue($check()['ok']);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'core.admin.policy.lawyer_noted')->count());
        // The name of the lawyer is the admins', not the public's.
        $this->get(route('site.privacy'))->assertOk()->assertDontSee($line)->assertDontSee('সালমা খাতুন');
    }

    public function test_only_who_publishes_may_write_the_lawyer(): void
    {
        $doc = $this->publish('privacy', '1.0');
        $this->patch(route('admin.policies.lawyer', $doc), ['lawyer_name' => 'কেউ একজন', 'lawyer_on' => '2026-12-01'])->assertRedirect(route('admin.login'));
        $this->signInAdmin(['support']);
        $this->patch(route('admin.policies.lawyer', $doc), ['lawyer_name' => 'কেউ একজন', 'lawyer_on' => '2026-12-01'])->assertForbidden();
        $this->assertFalse($doc->refresh()->lawyerSaw());
    }

    public function test_a_draft_that_changes_has_to_be_looked_at_again(): void
    {
        $this->signInFor('admin');
        $long = '## ১. শুরু'."\n\n".str_repeat('লেখা আছে এখানে। ', 12);
        $form = ['doc_type' => 'terms', 'version' => '1.0', 'title_bn' => 'শর্ত', 'title_en' => 'Terms', 'body_bn' => $long, 'body_en' => str_repeat('Some text here. ', 12), 'requires_reconsent' => '1'];
        $this->post(route('admin.policies.store'), $form)->assertSessionHasNoErrors();
        $doc = PolicyDocument::query()->sole();
        $this->patch(route('admin.policies.lawyer', $doc), ['lawyer_name' => 'সালমা খাতুন', 'lawyer_on' => '2026-12-01']);
        $this->put(route('admin.policies.update', $doc), $form)->assertSessionHasNoErrors();
        $this->assertTrue($doc->refresh()->lawyerSaw());
        $this->put(route('admin.policies.update', $doc), ['body_bn' => $long.' বদল।'] + $form)->assertSessionHasNoErrors();
        $this->assertFalse($doc->refresh()->lawyerSaw());
    }

    public function test_the_first_and_a_main_version_always_ask_everybody(): void
    {
        $this->signInFor('admin');
        $long = str_repeat('লেখা আছে এখানে। ', 12);
        $form = ['doc_type' => 'terms', 'title_bn' => 'শর্ত', 'title_en' => 'Terms', 'body_bn' => $long, 'body_en' => str_repeat('Some text here. ', 12), 'change_summary_bn' => 'বানান ঠিক করা হলো', 'change_summary_en' => 'Corrected spelling', 'requires_reconsent' => '0'];
        $this->get(route('admin.policies.create', ['type' => 'terms']))->assertOk()->assertSee(__('policies.fields.requires_reconsent'));
        $this->post(route('admin.policies.store'), ['version' => '1.0'] + $form)->assertSessionHasErrors('requires_reconsent');
        $this->publish('terms', '1.0');
        $this->post(route('admin.policies.store'), ['version' => '২.০'] + $form)->assertSessionHasErrors('requires_reconsent');
        $this->post(route('admin.policies.store'), ['version' => '১.১'] + $form)->assertSessionHasNoErrors();
        $draft = PolicyDocument::draftOf('terms');
        $this->assertFalse($draft->requires_reconsent);
        $this->get(route('admin.policies.show', $draft))->assertOk()->assertSee(__('policies.asks_not'));
        $this->patch(route('admin.policies.publish', $draft))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'core.admin.policy.published')->count());
        $this->assertInstanceOf(User::class, $draft->refresh()->publisher);
    }
}
