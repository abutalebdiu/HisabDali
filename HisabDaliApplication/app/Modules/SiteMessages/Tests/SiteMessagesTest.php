<?php

namespace App\Modules\SiteMessages\Tests;

use App\Http\Middleware\AdminAccess;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Modules\SiteMessages\Support\SiteMessages;
use App\Support\Display;
use App\Support\Site\SampleServices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The contact page and the service pages: what is sent is kept, an admin hears of it and works on it, and only the sender sees it again. Added by hand (batch 20). */
class SiteMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['hisabdali.storefront.sample_products' => false]);
    }

    private function contact(array $over = [])
    {
        return $this->post(route('site.contact.store'), $over + ['name' => 'করিম উদ্দিন', 'mobile' => '০১৭১২৩৪৫৬৭৮', 'subject' => 'প্ল্যান নিয়ে জানতে চাই', 'message' => 'দুইটা দোকান এক অ্যাকাউন্টে চালানো যাবে?']);
    }

    private function ask(array $over = [])
    {
        return $this->post(route('services.ask'), $over + ['kind' => 'ac', 'need' => 'দেড় টনের এসি ঠান্ডা হয় না', 'district' => 'dhaka', 'area' => 'সাভার', 'date' => '', 'slot' => '', 'name' => 'করিম উদ্দিন', 'mobile' => '01712345678']);
    }

    private function admin(string $role = 'super'): User
    {
        $user = User::factory()->create();
        PlatformAdmin::query()->forceCreate(['user_id' => $user->getKey(), 'name' => $user->name, 'mobile' => $user->mobile, 'roles' => [$role], 'reason' => 'পরীক্ষা', 'status' => PlatformAdmin::ACTIVE]);

        return $user;
    }

    private function asAdmin(User $user): void
    {
        $this->actingAs($user, 'admin')->withSession([AdminAccess::SIGNED_IN_AT => time(), AdminAccess::MFA_AT => time(), AdminAccess::LAST_SEEN => time()]);
        $this->freshAccess();
    }

    public function test_the_contact_page_reaches_the_admins(): void
    {
        $admin = $this->admin('support');
        $this->contact()->assertRedirect(route('site.contact'))->assertSessionHasNoErrors();
        $row = SiteMessage::query()->sole();
        $this->assertSame([SiteMessage::CONTACT, SiteMessage::NEW, '+8801712345678', 'করিম উদ্দিন', null], [$row->kind, $row->state, $row->mobile, $row->name, $row->user_id]);
        $this->assertMatchesRegularExpression('/^MS-\d\d-000001$/', $row->number);
        $this->get(route('site.contact'))->assertOk()->assertSee(Display::digits($row->number));
        $notice = DB::table('notifications')->where('user_id', $admin->getKey())->where('type', 'site_message.for_support')->where('channel', 'in_app')->sole();
        $this->assertStringContainsString($row->number, (string) $notice->body);
        // Nothing of the person stands in the notice.
        $this->assertStringNotContainsString('করিম', json_encode($notice, JSON_UNESCAPED_UNICODE));

        $this->asAdmin($admin);
        $this->get(route('admin.home'))->assertOk()->assertSee(route('admin.site_messages.index'), false)->assertViewHas('queues', fn (array $q) => collect($q)->firstWhere('key', 'messages')['count'] === 1);
        $this->get(route('admin.site_messages.index'))->assertOk()->assertSee($row->number)->assertSee('৫৬৭৮')->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('01712345678');
        $this->get(route('admin.site_messages.show', $row->number))->assertOk()->assertSee('দুইটা দোকান')->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('+8801712345678');
        $this->post(route('admin.site_messages.number', $row->number))->assertOk()->assertSee('০১৭১২৩৪৫৬৭৮');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'platform.site_message.number_shown')->count());
    }

    public function test_what_is_wrong_is_refused_and_a_double_press_is_one_message(): void
    {
        $this->contact(['mobile' => '12345', 'message' => ''])->assertSessionHasErrors(['mobile', 'message']);
        $this->contact();
        $this->contact();
        $this->assertSame(1, SiteMessage::query()->count());

        foreach (range(2, 5) as $n) {
            $this->contact(['subject' => 'আরেকটা কথা '.$n])->assertSessionHasNoErrors();
        }

        $this->contact(['subject' => 'আরেকটা কথা ৬'])->assertSessionHasErrors('message');
        $this->assertSame(5, SiteMessage::query()->count());
    }

    public function test_a_request_for_a_service_is_kept_and_only_the_sender_sees_it(): void
    {
        $this->get(route('services.index'))->assertOk()->assertSee(__('site_messages.ask.title'))->assertDontSee(__('market.services.popular'));
        $this->ask(['area' => 'মিরপুর নেই'])->assertSessionHasErrors('area');
        $day = now('Asia/Dhaka')->addDays(2)->toDateString();
        $this->ask(['date' => Display::digits($day), 'slot' => '14-16'])->assertSessionHasNoErrors();
        $row = SiteMessage::query()->sole();
        $this->assertSame([SiteMessage::SERVICE, $day, 'সাভার'], [$row->kind, $row->details['date'], $row->details['area']]);
        $this->assertMatchesRegularExpression('/^SB-\d{6}-0001$/', $row->number);
        $this->get(route('services.booking', $row->number))->assertOk()->assertSee('দেড় টনের এসি')->assertSee(__('site_messages.request.honest'))->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $this->withSession(['locale' => 'en'])->get(route('services.booking', $row->number))->assertOk()->assertSee('AC service and repair')->assertDontSee('site_messages.');

        session()->flush();
        $this->get(route('services.booking', $row->number))->assertNotFound();
        $this->get(route('services.booking', 'SB-261213-0472'))->assertNotFound();
    }

    public function test_a_sample_provider_is_never_shown_as_real_and_the_booking_form_still_arrives(): void
    {
        $this->get(route('services.show', 'ac-basic-service'))->assertNotFound();
        $this->get(route('services.provider', 'cool-care'))->assertNotFound();
        $this->get(route('services.category', 'ac'))->assertOk()->assertSee(__('site_messages.ask.title'));

        config(['hisabdali.storefront.sample_products' => true]);
        $slug = 'ac-basic-service';
        $provider = SampleServices::providersFor($slug, 'dhaka')[0];
        $this->get(route('services.book', $slug))->assertOk()->assertSee(__('site_messages.book_note'))->assertDontSee('value="০১৭১২৩৪৫৬৭৮"', false)->assertDontSee('আবু তালেব');
        $this->post(route('services.book.store', $slug), [
            'option' => SampleServices::find($slug)['options'][0]['key'], 'quantity' => '২', 'district' => 'dhaka', 'area' => 'সাভার', 'address' => 'বাড়ি ১২, কলেজ রোড, সাভার', 'date' => now('Asia/Dhaka')->addDay()->toDateString(),
            'slot' => '11-13', 'problem' => '', 'provider' => $provider['slug'], 'name' => 'করিম উদ্দিন', 'mobile' => '০১৭১২৩৪৫৬৭৮', 'payment' => 'cash',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $row = SiteMessage::query()->sole();
        $this->assertSame([2, 'cash'], [$row->details['quantity'], $row->details['payment']]);
        $this->get(route('services.booking', $row->number))->assertOk()->assertSee('('.__('site_messages.sample').')')->assertSee('কলেজ রোড');
    }

    public function test_an_admin_works_on_it_and_closes_it_with_a_word(): void
    {
        $this->contact();
        $row = SiteMessage::query()->sole();
        $this->travel(25)->hours();
        $this->assertSame(1, SiteMessages::late());
        $admin = $this->admin('support');
        $this->asAdmin($admin);
        $page = route('admin.site_messages.show', $row->number);
        $this->get(route('admin.site_messages.index', ['status' => 'late']))->assertOk()->assertSee($row->number);
        $this->post(route('admin.site_messages.work', $row->number), ['state' => 'done', 'note' => ''])->assertRedirect($page)->assertSessionHasErrors('note');
        $this->post(route('admin.site_messages.work', $row->number), ['state' => 'working'])->assertSessionHasNoErrors();
        $this->assertSame([SiteMessage::WORKING, (string) $admin->getKey()], [$row->refresh()->state, (string) $row->taken_by]);
        $this->post(route('admin.site_messages.work', $row->number), ['state' => 'done', 'note' => 'ফোনে কথা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([SiteMessage::DONE, 0], [$row->refresh()->state, SiteMessages::late()]);
        $this->post(route('admin.site_messages.work', $row->number), ['state' => 'spam', 'note' => 'ভুল'])->assertSessionHasErrors('note');
        $this->withSession(['locale' => 'en'])->get($page)->assertOk()->assertSee('ফোনে কথা হয়েছে')->assertDontSee('site_messages.');
        $this->withSession(['locale' => 'en'])->get(route('admin.site_messages.index', ['status' => 'done', 'q' => '০১৭১২৩৪৫৬৭৮']))->assertOk()->assertSee($row->number);

        SiteMessages::run();
        $this->assertSame(1, SiteMessage::query()->count());
        $this->travel(13)->months();
        SiteMessages::run();
        $this->assertSame([0, 0], [SiteMessage::query()->count(), DB::table('site_message_notes')->count()]);
    }

    public function test_only_the_right_admins_and_it_goes_with_the_account(): void
    {
        $person = User::factory()->create();
        $this->actingAs($person)->contact();
        $row = SiteMessage::query()->sole();
        $this->assertSame((string) $person->getKey(), (string) $row->user_id);
        $this->assertSame(1, collect(ExportSets::personal($person))->firstWhere('key', 'site_messages')['query']->count());
        $this->get(route('admin.site_messages.index'))->assertRedirect(route('admin.login'));
        $this->asAdmin($this->admin('content'));
        $this->get(route('admin.site_messages.index'))->assertForbidden();
        $this->post(route('admin.site_messages.number', $row->number))->assertForbidden();

        $request = AccountDeletion::request($person, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame(0, SiteMessage::query()->count());
    }
}
