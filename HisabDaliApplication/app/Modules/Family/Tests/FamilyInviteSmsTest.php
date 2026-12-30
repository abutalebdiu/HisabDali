<?php

namespace App\Modules\Family\Tests;

use App\Models\Membership;
use App\Models\User;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Sms\Tests\FakeSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M02.02 in a family: no tick while the family has no SMS, and from its own balance when it has. Added by hand (batch 49). */
class FamilyInviteSmsTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    private FakeSmsGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->app->instance(SmsGateway::class, $this->gateway = new FakeSmsGateway);
        $this->setUpFamily();
        $this->as(null);
    }

    public function test_the_tick_shows_only_when_the_family_has_sms(): void
    {
        $child = route('panel.family_members.show', $this->child);
        $this->get($child)->assertOk()->assertDontSee('name="send_sms"', false);
        $this->get(route('panel.family_members.create'))->assertOk()->assertDontSee('name="send_sms"', false);

        SmsWallet::credit($this->home, 10, 'grant');
        $this->get($child)->assertOk()->assertSee('name="send_sms"', false);
        $this->get(route('panel.family_members.create'))->assertOk()->assertSee('name="send_sms"', false);
    }

    public function test_an_invited_member_is_told_by_sms_and_in_the_app(): void
    {
        SmsWallet::credit($this->home, 10, 'grant');
        $this->post(route('panel.family_members.login', $this->child), ['mobile' => '০১৮১১০০০০২২', 'level' => 'family_own', 'access' => 'invite', 'send_sms' => '1'])->assertSessionHasNoErrors();
        $login = $this->child->refresh()->membership;
        $this->assertSame([Membership::INVITED, 1], [$login?->status, count($this->gateway->sent)]);
        $body = $this->gateway->sent[0]['body'];
        $this->assertStringContainsString('পরিবারের হিসাবে যোগ দিতে বলেছে', $body);
        $this->assertStringNotContainsString('ঝুমঝুমি', $body);
        $this->get(route('panel.family_members.show', $this->child))->assertOk()->assertSee($body)->assertSee('শেষ SMS: পাঠানো হয়েছে');

        // Somebody with an account, without the tick: in the app alone.
        $aunt = User::factory()->create();
        $this->post(route('panel.family_members.store'), ['name' => 'খালা', 'relation' => 'sister', 'login' => '1', 'mobile' => $aunt->mobile, 'level' => 'family_own', 'access' => 'invite'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame(1, Notification::query()->where('user_id', $aunt->getKey())->where('type', 'staff.invite')->where('channel', 'in_app')->count());

        // Brought back with the tick.
        $member = FamilyMember::query()->withoutGlobalScope('business')->where('name', 'খালা')->sole();
        $member->membership->forceFill(['status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->post(route('panel.family_members.stop', $member))->assertSessionHasNoErrors();
        $this->get(route('panel.family_members.show', $member))->assertOk()->assertSee('name="send_sms"', false);
        $this->post(route('panel.family_members.back', $member), ['send_sms' => '1'])->assertSessionHas('success', fn ($m) => str_contains($m, 'SMS-ও পাঠানো হয়েছে'));
        $this->assertCount(2, $this->gateway->sent);
    }
}
