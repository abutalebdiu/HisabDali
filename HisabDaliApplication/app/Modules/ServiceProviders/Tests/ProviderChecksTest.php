<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Models\AuditLog;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Models\ProviderSkill;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Modules\ServiceProviders\Support\Providers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.10 What a provider brings and what an admin decides: photo, police clearance, licence, skill, terms, and who may see any of it. Added by hand (batch 23). */
class ProviderChecksTest extends TestCase
{
    use ProviderCheckTestSetup, RefreshDatabase;

    public function test_the_whole_way_until_an_admin_lets_somebody_in(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]], ['state' => 'draft', 'checked' => false]);
        $admin = $this->checker();
        $this->asOwner($p);
        $url = route('panel.service_checks.index');

        $this->assertSame(['identity', 'photo', 'skill', 'terms'], ProviderChecks::missing($p));
        $this->assertSame(['identity', 'photo'], ProviderChecks::toSend($p));
        $this->get($url)->assertOk()->assertSee(route('account.verify'))->assertSee('মুখের ছবি')->assertDontSee('দোকানের সামনের ছবি')->assertDontSee('name="nid', false);
        $this->post(route('panel.service_provider.send'), ['terms' => '1'])->assertSessionHas('error');

        $this->verifyOwner($p);
        $this->post(route('panel.service_checks.send', 'face'), ['picture' => $this->drawn()])->assertSessionHas('success');
        $this->assertSame(['waiting', null, 1], [$this->paper($p, 'face')->state, $this->paper($p, 'face')->issued_on, $this->files()]);
        // Nobody has to look while the page is still being written.
        $this->assertSame(0, $this->heard($admin, 'service.for_support'));
        $this->get(route('panel.service_checks.photo', 'waiting'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->post(route('panel.service_provider.send'), ['terms' => '1'])->assertSessionHas('success');
        $p->refresh();
        $this->assertSame(['waiting', ProviderRules::get('terms_version'), (string) $p->business->owner_id], [$p->state, $p->terms_version, (string) $p->terms_by]);

        // The admin: not before photo and skill were looked at.
        $this->signInAdmin(['verification']);
        $page = route('admin.service_providers.show', $p);
        $this->get($page)->assertOk()->assertSee('চালু করার আগে বাকি')->assertSee(route('admin.service_providers.paper', [$p, $this->paper($p, 'face')->id]));
        $this->post(route('admin.service_providers.decide', $p), ['decision' => 'let_in'])->assertSessionHas('error');
        $this->get(route('admin.service_providers.paper', [$p, $this->paper($p, 'face')->id]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, AuditLog::query()->where('event', 'admin.service_provider.paper_viewed')->where('subject_id', (string) $p->id)->count());
        $this->post(route('admin.service_providers.paper_pass', [$p, $this->paper($p, 'face')->id]))->assertSessionHas('success');
        $this->post(route('admin.service_providers.skill', $p), ['kind' => (string) $item->service_category_id, 'how' => 'phone', 'result' => '1'])->assertSessionHas('success');
        $this->assertSame([], ProviderChecks::missing($p));
        $this->assertNull($this->paper($p, 'face')->purge_on);
        $this->post(route('admin.service_providers.decide', $p), ['decision' => 'let_in'])->assertSessionHas('success');

        $this->assertSame('active', $p->refresh()->state);
        $this->assertTrue($p->isBookable());
        $this->assertTrue(Offers::cards($item, 'dhaka', 'সাভার')->first()->verified);
        $this->assertSame(['identity' => true, 'skill' => true, 'police' => false, 'police_on' => null], ProviderChecks::marks($p));

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale])->get($page)->assertOk()->assertDontSee('service_provider_checks.')->assertDontSee('service_providers.missing');
            $this->asOwner($p);
            $this->withSession(['locale' => $locale])->get($url)->assertOk()->assertDontSee('service_provider_checks.')->assertDontSee('service_providers.');
            $this->signInAdmin(['verification']);
        }
    }

    public function test_the_page_opens_without_anything_and_in_every_state(): void
    {
        $this->signInOwner('repair');
        $this->get(route('panel.service_checks.index'))->assertOk()->assertSee(route('panel.service_provider.show'));
        $this->post(route('panel.service_checks.send', 'face'), ['picture' => $this->drawn()])->assertNotFound();

        $p = $this->provider([], ['checked' => false, 'state' => 'draft', 'kind' => 'shop']);
        $this->asOwner($p);
        foreach (Provider::STATES as $state) {
            $p->forceFill(['state' => $state])->save();
            $this->withSession(['locale' => 'en'])->get(route('panel.service_checks.index'))->assertOk()->assertSee('Photo of the shop front')->assertDontSee('service_provider_checks.');
        }
    }

    public function test_what_a_paper_refuses(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]]);
        $this->asOwner($p);
        $to = fn (string $kind) => route('panel.service_checks.send', $kind);
        $before = ProviderPaper::query()->count();

        $this->post($to('police'), [])->assertSessionHasErrors(['picture', 'number', 'issued_on'], null, 'police');
        $this->post($to('police'), ['picture' => $this->drawn(), 'number' => 'ABC-১২৩৪', 'issued_on' => '2026-12-28'])->assertSessionHasErrors(['issued_on'], null, 'police');
        $this->post($to('police'), ['picture' => $this->drawn(), 'number' => 'ABC-১২৩৪', 'issued_on' => '2025-12-26'])->assertSessionHasErrors(['issued_on'], null, 'police');
        $this->post($to('face'), ['picture' => $this->drawn(200)])->assertSessionHasErrors(['picture'], null, 'face');
        $this->post($to('front'), ['picture' => $this->drawn()])->assertSessionHasErrors(['picture'], null, 'front');
        $this->post($to('face'), ['picture' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors(['picture'], null, 'face');
        $this->post(url('/panel/service_checks/papers/nid'), [])->assertNotFound();
        $this->assertSame([$before, 0], [ProviderPaper::query()->count(), $this->files()]);
        $this->get(route('panel.service_checks.index'))->assertOk();
    }

    public function test_a_police_clearance_is_sent_refused_sent_again_and_cleaned(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]]);
        $admin = $this->checker();
        $this->asOwner($p);
        $send = fn (string $day = '2026-11-03') => $this->post(route('panel.service_checks.send', 'police'), ['picture' => $this->drawn(), 'number' => 'KLM ৯৮৭৬৫', 'issued_on' => $day])->assertSessionHasNoErrors()->assertSessionHas('success');

        $send();
        $first = $this->paper($p, 'police');
        $this->assertSame(['KLM 98765', '2026-11-03'], [$first->number, $first->issued_on->toDateString()]);
        $this->assertStringNotContainsString('98765', json_encode([DB::table('service_provider_papers')->get(), DB::table('audit_logs')->get(), DB::table('notifications')->get()]));
        $this->assertSame(1, $this->heard($admin, 'service.for_support'));
        // The picture on the disk is no picture to whoever finds it.
        $this->assertFalse(@getimagesizefromstring((string) ProviderPictures::disk()->get($first->file_path)));
        // Sent again before anybody looked: the first one goes with its picture, and the admins hear once a day.
        $send();
        $this->assertSame(['replaced', null, null], [$first->refresh()->state, $first->file_path, $first->number]);
        $this->assertSame([1, 1], [$this->files(), $this->heard($admin, 'service.for_support')]);

        $second = $this->paper($p, 'police');
        ProviderChecks::refuse($second, 'other', 'নামটা মিলছে না', $admin);
        $this->assertSame('refused', $second->refresh()->state);
        $this->assertSame('2027-01-03', $second->purge_on->toDateString());
        $this->assertSame(1, $this->heard((string) $p->business->owner_id));
        $this->get(route('panel.service_checks.index'))->assertSee('নামটা মিলছে না');
        $this->assertFalse(ProviderChecks::marks($p)['police']);

        $send();
        $third = $this->paper($p, 'police');
        ProviderChecks::pass($third, $admin);
        $this->assertSame(['passed', '2027-01-26'], [$third->refresh()->state, $third->purge_on->toDateString()]);
        $this->assertSame('2026-11-03', ProviderChecks::marks($p)['police_on']->toDateString());
        $this->assertSame(2, $this->files());

        // The month of the paper stands on the page, never the paper.
        $this->get(route('services.provider', $p->slug))->assertSee('পুলিশ ক্লিয়ারেন্স দেখা হয়েছে, নভেম্বর ২০২৬')->assertDontSee('98765')->assertDontSee('৯৮৭৬৫');

        $this->travel(8)->days();
        $this->assertSame(1, ProviderChecks::run()['cleaned']);
        $this->travel(23)->days();
        $this->assertSame(1, ProviderChecks::run()['cleaned']);
        $this->assertSame(['passed', null, null, '2026-11-03', 0], [$third->refresh()->state, $third->file_path, $third->number, $third->issued_on->toDateString(), $this->files()]);
        $this->assertTrue(ProviderChecks::marks($p)['police']);
        $this->assertSame(['cleaned' => 0, 'asked' => 0, 'told' => 0], ProviderChecks::run());
        $this->asOwner($p);
        $this->get(route('panel.service_checks.index'))->assertOk()->assertSee('ছবি ও নম্বর মুছে ফেলা হয়েছে');
    }

    public function test_a_paper_that_waits_can_be_taken_back(): void
    {
        $p = $this->provider([], ['checked' => false]);
        $this->asOwner($p);
        $this->post(route('panel.service_checks.send', 'trade'), ['picture' => $this->drawn(), 'number' => 'TRAD/১২']);
        $this->delete(route('panel.service_checks.take_back', 'trade'))->assertSessionHas('success');
        $this->assertSame(['replaced', 0], [$this->paper($p, 'trade')->state, $this->files()]);
        $this->delete(route('panel.service_checks.take_back', 'trade'))->assertSessionHas('success');
        $this->assertSame(1, AuditLog::query()->where('event', 'commerce.service_provider.paper_back')->count());
    }

    public function test_an_admin_decides_once_never_on_their_own_and_only_with_the_right(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]], ['checked' => false, 'state' => 'waiting']);
        $face = ProviderChecks::send($p, 'face', $this->drawn(), null, null, (string) $p->business->owner_id);
        $skill = ['kind' => (string) $item->service_category_id, 'how' => 'met', 'result' => '1'];
        $look = route('admin.service_providers.paper', [$p, $face->id]);

        foreach ([['support'], ['operations']] as $roles) {
            $this->signInAdmin($roles);
            $this->get(route('admin.service_providers.show', $p))->assertOk()->assertDontSee($look);
            $this->get($look)->assertForbidden();
            $this->post(route('admin.service_providers.paper_pass', [$p, $face->id]))->assertForbidden();
            $this->post(route('admin.service_providers.skill', $p), $skill)->assertForbidden();
            $this->post(route('admin.service_providers.grace', $p), ['grace_until' => '2027-01-05'])->assertForbidden();
        }

        $admin = $this->signInAdmin(['verification']);
        $own = $this->provider([[$item, [800, 900]]], ['checked' => false, 'state' => 'waiting', 'owner' => $admin]);
        $mine = ProviderChecks::send($own, 'face', $this->drawn(), null, null, (string) $admin->id);
        $this->post(route('admin.service_providers.paper_pass', [$own, $mine->id]))->assertSessionHas('error');
        $this->post(route('admin.service_providers.skill', $own), $skill)->assertSessionHas('error');
        $this->assertSame(['waiting', 0], [$mine->refresh()->state, ProviderSkill::query()->count()]);
        // A paper of somebody else under this address.
        $this->get(route('admin.service_providers.paper', [$own, $face->id]))->assertNotFound();

        $this->post(route('admin.service_providers.paper_refuse', [$p, $face->id]), ['reason' => 'other'])->assertSessionHasErrors('note');
        $this->post(route('admin.service_providers.paper_refuse', [$p, $face->id]), ['reason' => 'unreadable'])->assertSessionHas('success');
        $this->post(route('admin.service_providers.paper_pass', [$p, $face->id]))->assertSessionHas('error');
        $this->assertSame('refused', $face->refresh()->state);

        // Not passed needs words; a kind the provider does not do has no check.
        $this->post(route('admin.service_providers.skill', $p), ['result' => '0'] + $skill)->assertSessionHasErrors('note');
        $this->post(route('admin.service_providers.skill', $p), ['how' => 'letter'] + $skill)->assertSessionHasErrors('how');
        $this->post(route('admin.service_providers.skill', $p), ['kind' => (string) $this->serviceItem('test-x', kind: 'test-other')->service_category_id] + $skill)->assertSessionHas('error');
        $this->post(route('admin.service_providers.skill', $p), ['result' => '0', 'note' => 'গ্যাসের কাজ জানেন না'] + $skill)->assertSessionHas('success');
        $this->assertSame(['failed', 'met', (string) $admin->id], [($s = ProviderSkill::query()->first())->state, $s->how, (string) $s->checked_by]);
        $this->post(route('admin.service_providers.skill', $p), $skill)->assertSessionHas('success');
        $this->assertSame(['passed', null, 1], [$s->refresh()->state, $s->note, ProviderSkill::query()->count()]);
    }

    public function test_only_people_of_the_business_and_only_the_owner_agrees(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]], ['state' => 'draft']);
        $p->forceFill(['terms_version' => null, 'terms_at' => null])->save();
        $manager = $this->signInStaff($p->business, 'manager');
        $this->get(route('panel.service_checks.index'))->assertOk()->assertDontSee(route('panel.service_checks.terms'));
        $this->get(route('panel.service_provider.show'))->assertSee('শুধু ব্যবসার মালিক রাজি হতে পারেন');
        $this->post(route('panel.service_checks.terms'), ['terms' => '1'])->assertSessionHas('error');
        $this->post(route('panel.service_provider.send'), ['terms' => '1'])->assertSessionHas('error');
        $this->assertSame(['draft', null], [$p->refresh()->state, $p->terms_at]);
        $this->assertNotSame((string) $manager->id, (string) $p->business->owner_id);

        $this->signInStaff($p->business, 'viewer');
        $this->post(route('panel.service_checks.send', 'face'), ['picture' => $this->drawn()])->assertForbidden();
        $this->get(route('panel.service_checks.photo', 'passed'))->assertForbidden();

        $this->asOwner($p);
        $this->post(route('panel.service_checks.terms'))->assertSessionHas('error');
        $this->post(route('panel.service_checks.terms'), ['terms' => '1'])->assertSessionHas('success');
        $this->assertTrue(ProviderChecks::agreed($p->refresh()));
        // Another business sees its own page only.
        $this->signInOwner('repair');
        $this->get(route('panel.service_checks.photo', 'passed'))->assertNotFound();
        $this->post(route('panel.service_provider.send'))->assertNotFound();
    }

    public function test_the_terms_and_how_to_join_say_what_is_true_now(): void
    {
        $url = route('services.provider_terms');
        $this->assertSame('/services/provider-terms', parse_url($url, PHP_URL_PATH));
        $this->get($url)->assertOk()->assertSee('এটা খসড়া')->assertSee('২৮-১২-২০২৬');
        $this->withSession(['locale' => 'en'])->get($url)->assertSee('This is a draft')->assertDontSee('service_provider_checks.');
        $this->withSession(['locale' => 'bn']);
        $partner = route('services.partner');
        $this->get($partner)->assertSee('NID দিয়ে পরিচয় যাচাই')->assertSee('পুলিশ ক্লিয়ারেন্স না দিলেও চলে')->assertSee('কোনো টাকা লাগে না')->assertSee($url)->assertDontSee(':checks')->assertDontSee(':skill');
        ServiceSettings::fake(['nid_needed' => 0, 'skill_needed' => 0, 'police_rule' => 'required', 'monthly_fee_on' => 1, 'monthly_fee_paisa' => 20000]);
        $this->get($partner)->assertDontSee('NID দিয়ে পরিচয় যাচাই')->assertSee('পুলিশ ক্লিয়ারেন্স লাগবে')->assertDontSee('সামনাসামনি কথা বলে')->assertDontSee('কোনো টাকা লাগে না')->assertSee('৳২০০.০০');
    }

    public function test_who_sees_the_photo(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]]);
        ProviderChecks::pass(ProviderChecks::send($p, 'face', $this->drawn(), null, null, (string) $p->business->owner_id), $this->checker());
        $url = route('services.provider.photo', $p->slug);
        $this->get(route('services.provider', $p->slug))->assertDontSee($url);
        $this->get($url)->assertNotFound();

        $this->asOwner($p);
        $this->post(route('panel.service_checks.photo_public'), ['public' => '1'])->assertSessionHas('success');
        auth('web')->logout();
        $this->get(route('services.provider', $p->slug))->assertSee($url);
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $p->refresh()->forceFill(['state' => 'paused'])->save();
        $this->get($url)->assertNotFound();
        $p->forceFill(['state' => 'active', 'photo_public' => false])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_from_one_person_to_a_shop_and_back(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]]);
        ProviderChecks::pass(ProviderChecks::send($p, 'face', $this->drawn(), null, null, (string) $p->business->owner_id), $this->checker());
        Providers::save($p->business, ['kind' => 'shop']);
        $this->assertSame('2027-01-03', $this->paper($p, 'face')->purge_on->toDateString());
        $this->assertNull(ProviderChecks::photo($p->refresh()));
        Providers::save($p->business, ['kind' => 'solo']);
        $this->assertNull($this->paper($p, 'face')->purge_on);
        Providers::save($p->business, ['kind' => 'shop']);
        $this->travel(8)->days();
        ProviderChecks::run();
        $this->assertSame(['replaced', 0], [$this->paper($p, 'face')->state, $this->files()]);
    }

    public function test_the_copy_of_the_data_and_the_end_of_the_account(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]]);
        $other = $this->provider([[$item, [700, 900]]], ['name' => 'অন্যজন']);
        $admin = $this->checker();

        foreach ([$p, $other] as $one) {
            ProviderChecks::pass(ProviderChecks::send($one, 'police', $this->drawn(), 'PQR 55555', '2026-10-01', (string) $one->business->owner_id), $admin);
            ProviderChecks::send($one, 'face', $this->drawn(), null, null, (string) $one->business->owner_id);
        }

        $sets = collect(ExportSets::business($p->business)['sets'])->keyBy('key');
        $rows = $sets['service_provider_papers']['query']->get();
        $this->assertSame(3, $rows->count());
        $this->assertSame([], array_intersect(['file_path', 'number', 'number_enc'], $sets['service_provider_papers']['columns']));
        $this->assertSame(['পরীক্ষার এসি'], $sets['service_provider_skills']['query']->get()->pluck('service')->all());

        $request = AccountDeletion::request($p->business->owner, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([0, 0, 3, 1, 2], [
            ProviderPaper::query()->where('service_provider_id', $p->id)->count(), ProviderSkill::query()->where('service_provider_id', $p->id)->count(),
            ProviderPaper::query()->where('service_provider_id', $other->id)->count(), ProviderSkill::query()->where('service_provider_id', $other->id)->count(), $this->files(),
        ]);
        $this->assertSame([false, null], [$p->refresh()->photo_public, $p->terms_by]);
    }
}
