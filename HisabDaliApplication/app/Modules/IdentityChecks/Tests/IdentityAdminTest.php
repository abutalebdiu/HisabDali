<?php

namespace App\Modules\IdentityChecks\Tests;

use App\Models\AuditLog;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\IdentityChecks\Support\IdentitySettings;
use Tests\TestCase;

/** M80.13 The admin's side: who may look, every look written down, giving, refusing and ending the mark, never on oneself, changes of the account, settings. Added by hand (batch 22). */
class IdentityAdminTest extends TestCase
{
    use IdentityTestSetup;

    private function looks(string $event): int
    {
        return AuditLog::query()->withoutGlobalScopes()->where('event', $event)->count();
    }

    public function test_only_who_decides_sees_it_and_each_look_is_written_down(): void
    {
        $check = $this->waiting($this->somebody(['name' => 'সোহেল', 'mobile' => '+8801712345678']));
        $urls = [route('admin.identity_checks.index'), route('admin.identity_checks.show', $check), route('admin.identity_checks.paper', [$check, 'front']), route('admin.identity_checks.settings')];
        $this->signIn($this->somebody());
        foreach ($urls as $url) {
            $this->assertNotSame(200, $this->get($url)->getStatusCode());
        }
        foreach (['support', 'finance', 'content', 'operations'] as $role) {
            $this->signInAdmin([$role]);
            foreach ($urls as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->post(route('admin.identity_checks.verify', $check), ['nid_no' => '9987654321', 'same_person' => '1'])->assertForbidden();
        }
        $this->assertSame([0, 0], [$this->looks('admin.identity_check.viewed'), $this->looks('admin.identity_check.paper_viewed')]);

        $this->signInAdmin(['verification']);
        $this->get($urls[0])->assertOk()->assertSee('সোহেল')->assertSee('••••৪৩২১')->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $html = $this->get($urls[1])->assertOk()->assertHeader('Cache-Control')->assertSee('মোঃ সোহেল রানা')->assertSee('১০-০৪-১৯৯৫')->getContent();
        foreach (['9987654321', '৯৯৮৭৬৫৪৩২১', '01712345678', '০১৭১২৩৪৫৬৭৮'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        foreach (['front', 'back', 'selfie'] as $kind) {
            $picture = $this->get(route('admin.identity_checks.paper', [$check, $kind]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->assertStringContainsString('no-store', (string) $picture->headers->get('Cache-Control'));
            $this->assertNotFalse(getimagesizefromstring($picture->getContent()));
        }
        $this->assertSame([1, 3], [$this->looks('admin.identity_check.viewed'), $this->looks('admin.identity_check.paper_viewed')]);
        $this->get(route('admin.identity_checks.index', ['q' => '৫৬৭৮']))->assertOk()->assertSee('সোহেল');
        $this->get(route('admin.identity_checks.index', ['q' => 'ic-000001']))->assertOk()->assertSee('সোহেল');
        $this->get(route('admin.identity_checks.index', ['q' => 'কেউ না']))->assertOk()->assertDontSee('সোহেল');
        $this->get(str_replace('front', 'other', $urls[2]))->assertNotFound();
    }

    public function test_the_mark_needs_the_number_on_the_picture(): void
    {
        $user = $this->somebody();
        $check = $this->waiting($user);
        $this->signInAdmin(['verification']);
        $at = route('admin.identity_checks.verify', $check);
        $this->post($at, ['nid_no' => '9987654321'])->assertSessionHasErrors('same_person');
        $this->post($at, ['nid_no' => '99876', 'same_person' => '1'])->assertSessionHasErrors('nid_no');
        $this->post($at, ['nid_no' => '9987654322', 'same_person' => '1'])->assertSessionHasErrors('nid_no');
        $this->assertArrayNotHasKey('nid_no', (array) session('_old_input'));
        $this->assertSame(['waiting', false], [$check->refresh()->state, Identity::isVerified((string) $user->id)]);
        $this->post($at, ['nid_no' => '৯৯৮-৭৬৫-৪৩২১', 'same_person' => '1'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['verified', true, 1], [$check->refresh()->state, Identity::isVerified((string) $user->id), $this->heard($user, 'identity.for_person')]);
        $this->post($at, ['nid_no' => '9987654321', 'same_person' => '1'])->assertSessionHas('error');
        $this->assertStringNotContainsString('9987654321', $this->everythingWritten());
        $this->signIn($user);
        $this->get(route('account.home'))->assertOk()->assertSee('আছে');
    }

    public function test_refusing_and_ending_say_why(): void
    {
        $user = $this->somebody();
        $check = $this->waiting($user);
        $this->signInAdmin(['verification']);
        $refuse = route('admin.identity_checks.refuse', $check);
        $this->post($refuse, ['reason' => 'sold'])->assertSessionHasErrors('reason');
        $this->post($refuse, ['reason' => 'other', 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.identity_checks.end', $check), ['reason' => 'sold'])->assertSessionHas('error');
        $this->post($refuse, ['reason' => 'unreadable', 'note' => 'সামনের দিকটা ঝাপসা'])->assertSessionHas('success');
        $this->assertSame(['refused', 'unreadable'], [$check->refresh()->state, $check->reason]);
        $this->signIn($user);
        $this->get(route('account.verify'))->assertOk()->assertSee('ছবি পড়া যাচ্ছে না')->assertSee('সামনের দিকটা ঝাপসা')->assertSee('identity_form', false);

        $second = $this->verified($user);
        $this->signInAdmin(['verification']);
        $this->get(route('admin.identity_checks.show', $second))->assertOk()->assertSee('চিহ্ন তুলে নিন')->assertSee($check->number);
        $this->post(route('admin.identity_checks.end', $second), ['reason' => 'misused'])->assertSessionHas('success');
        $this->assertSame(['ended', false, 3], [$second->refresh()->state, Identity::isVerified((string) $user->id), $this->heard($user, 'identity.for_person')]);
        $this->assertSame(now('Asia/Dhaka')->addDays(7)->toDateString(), $second->purge_on->toDateString());
    }

    public function test_nobody_decides_on_themselves(): void
    {
        $admin = $this->signInAdmin();
        $check = $this->waiting($admin);
        $this->assertSame(0, $this->heard($admin, 'identity.for_support'));
        $this->get(route('admin.identity_checks.show', $check))->assertOk()->assertSee('এটা আপনার নিজের')->assertDontSee(route('admin.identity_checks.verify', $check));
        $this->post(route('admin.identity_checks.verify', $check), ['nid_no' => '9987654321', 'same_person' => '1'])->assertSessionHas('error');
        $this->post(route('admin.identity_checks.refuse', $check), ['reason' => 'unreadable'])->assertSessionHas('error');
        $this->assertSame('waiting', $check->refresh()->state);
        IdentityChecks::verify($check, '9987654321', (string) $this->somebody()->id);
        $this->post(route('admin.identity_checks.end', $check), ['reason' => 'sold'])->assertSessionHas('error');
        $this->assertSame('verified', $check->refresh()->state);
    }

    public function test_a_changed_account_keeps_the_mark_and_the_admin_sees_it(): void
    {
        $user = $this->somebody(['name' => 'আগের নাম', 'mobile' => '+8801712345678']);
        $check = $this->verified($user);
        $this->signInAdmin(['verification']);
        $this->get(route('admin.identity_checks.index', ['status' => 'changed']))->assertOk()->assertDontSee($check->number);
        $user->forceFill(['name' => 'নতুন নাম', 'mobile' => '+8801899990000'])->save();
        $this->assertTrue(Identity::isVerified((string) $user->id));
        $this->get(route('admin.identity_checks.index', ['status' => 'changed']))->assertOk()->assertSee($check->number)->assertSee('নতুন নাম');
        $this->get(route('admin.identity_checks.show', $check))->assertOk()->assertSee('তখন ছিল: আগের নাম')->assertSee('৫৬৭৮');
    }

    public function test_settings_are_for_the_super_admin(): void
    {
        IdentitySettings::fake(null);
        $form = ['open' => '1', 'tries' => '৫', 'answer_hours' => '24', 'keep_verified_days' => '১৫', 'keep_refused_days' => '3'];
        $this->signInAdmin(['verification']);
        $this->get(route('admin.identity_checks.settings'))->assertOk()->assertSee('শুধু সুপার অ্যাডমিন');
        $this->put(route('admin.identity_checks.settings.save'), $form)->assertForbidden();
        $this->signInAdmin();
        $this->put(route('admin.identity_checks.settings.save'), ['keep_verified_days' => '0'] + $form)->assertSessionHasErrors('keep_verified_days');
        $this->put(route('admin.identity_checks.settings.save'), $form)->assertSessionHasNoErrors()->assertSessionHas('success');
        IdentitySettings::fake(null);
        $this->assertSame([5, 15, 3], [IdentitySettings::get('tries'), IdentitySettings::get('keep_verified_days'), IdentitySettings::get('keep_refused_days')]);
        $this->assertSame(1, $this->looks('platform.identity_check.settings.updated'));
    }

    public function test_pages_in_english_have_every_word(): void
    {
        $done = $this->verified($this->somebody());
        $refused = IdentityChecks::refuse($this->waiting($this->somebody(), '1112223334'), 'other', 'Not the card', (string) $this->somebody()->id);
        $waits = $this->waiting($this->somebody(), '4443332221');
        $user = $this->signInAdmin();
        $user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        foreach ([...array_map(fn ($s) => route('admin.identity_checks.index', ['status' => $s]), [...IdentityCheck::STATES, 'changed', 'nid_used']), ...array_map(fn ($c) => route('admin.identity_checks.show', $c), [$done, $refused, $waits]), route('admin.identity_checks.settings')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(identity_checks|validation|ui)\.[a-z_]+/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $html)), $url);
            $this->assertStringContainsString('Identity checks', $html);
        }
    }
}
