<?php

namespace App\Modules\MessPeople\Tests;

use App\Models\Membership;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessPeople\Models\MessManager;
use App\Modules\MessPeople\Support\Managers;
use App\Modules\MessPeople\Support\Members;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M54.06 The manager changes and the accounts go over. Added by hand (batch 33). */
class ManagersTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function sent(string $to, array $more = []): array
    {
        return $more + ['to' => $to, 'seen' => [$this->messAccount('1010') => 10000_00, $this->messAccount('1030') => 5000_00], 'form_key' => (string) Str::uuid()];
    }

    private function roleOf(string $userId): string
    {
        return (string) Membership::query()->withoutGlobalScope('business')->where('user_id', $userId)->with('role')->sole()->role->key;
    }

    public function test_the_owner_hands_over_and_both_see_one_paper(): void
    {
        $rafiq = $this->mate['rafiq'];
        $this->assertNull(Managers::now($this->mess));
        $this->get(route('panel.mess_manager.index'))->assertOk()->assertSee('মেসের মালিক নিজেই চালাচ্ছেন')->assertSee('রফিক');
        $this->get(route('panel.mess_manager.hand', ['to' => $rafiq->getKey()]))->assertOk()->assertSee('৳১০,০০০.০০')->assertSee('৳৫,০০০.০০')->assertSee('নভেম্বর ২০২৬');
        $form = $this->sent($rafiq->getKey(), ['counted' => [$this->messAccount('1010') => '৯,৯৫০'], 'words' => 'আলমারির চাবি দিলাম']);
        $this->post(route('panel.mess_manager.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.mess_manager.store'), $form)->assertSessionHasNoErrors();
        $row = MessManager::query()->sole();
        $this->assertSame([$rafiq->getKey(), null, '2026-12-24'], [$row->member_id, $row->from_member_id, $row->from_on->toDateString()]);
        $this->assertSame(MessRoles::MANAGER, $this->roleOf($this->rafiqUser->getKey()));
        $this->assertSame('owner', $this->roleOf($this->messUserId));

        // Not wished, so nothing moved in the books; the paper keeps the difference.
        $this->assertSame(10000_00, $this->messBooks('1010'));
        $cash = collect($row->sheet()['money'])->firstWhere('kind', 'cash');
        $this->assertSame([10000_00, 9950_00, false], [$cash['book'], $cash['counted'], $cash['posted']]);
        $raw = (string) DB::table('mess_managers')->value('data_enc');
        foreach (['আলমারির', 'রফিক', '995000'] as $private) {
            $this->assertStringNotContainsString($private, $raw);
            $this->assertStringNotContainsString($private, DB::table('audit_logs')->where('event', 'like', 'home.mess.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
        }

        // The new one is told, without a sum, and says that he took it over.
        $news = Notification::query()->where('type', 'mess.manager')->where('channel', Notification::IN_APP)->sole();
        $this->assertSame($this->rafiqUser->getKey(), $news->user_id);
        $this->assertDoesNotMatchRegularExpression('/[0-9০-৯]/u', $news->body);
        $this->post(route('panel.mess_manager.accept', $row))->assertSessionHasErrors('form');
        $this->asRafiq();
        $paper = $this->get(route('panel.mess_manager.paper', $row))->assertOk()->assertSee('৳৯,৯৫০.০০')->assertSee('৳৫০.০০ কম')->assertSee('আলমারির চাবি দিলাম')->assertSee('বুঝে নিলাম');
        $this->post(route('panel.mess_manager.accept', $row))->assertSessionHas('success');
        $this->assertNotNull($row->refresh()->accepted_at);
        $this->get(route('panel.mess_manager.paper', $row))->assertOk()->assertDontSee('মিলিয়ে দেখে চাপ দিন');
        $this->get(route('panel.mess_manager.paper', [$row, 'as' => 'print']))->assertOk()->assertSee('বুঝিয়ে দিলেন')->assertSee('বুঝে নিলেন');

        // He runs the mess now, and nothing of the business beside it.
        $this->get(route('panel.mess_members.index'))->assertOk();
        $this->get(route('panel.mess_manager.index'))->assertOk();
        foreach (['panel.members.index', 'panel.roles.index', 'panel.home_privacy.edit'] as $name) {
            \Illuminate\Support\Facades\Route::has($name) && $this->get(route($name))->assertForbidden();
        }
    }

    public function test_the_manager_hands_over_to_the_next(): void
    {
        Managers::handOver($this->mess, $this->messOwner, $this->mate['rafiq'], [], false, null, (string) Str::uuid());
        $this->messClock('2026-12-28 10:00');
        $this->asRafiq();
        $this->get(route('panel.mess_manager.hand', ['to' => $this->mate['karim']->getKey()]))->assertOk()->assertSee('লগইন নেই');
        $this->post(route('panel.mess_manager.store'), $this->sent($this->mate['rafiq']->getKey()))->assertSessionHasErrors('to');
        $response = $this->post(route('panel.mess_manager.store'), $this->sent($this->mate['karim']->getKey()))->assertSessionHasNoErrors();
        $now = Managers::now($this->mess);
        $this->assertSame([$this->mate['karim']->getKey(), $this->mate['rafiq']->getKey()], [$now->member_id, $now->from_member_id]);
        $this->assertSame('2026-12-28', MessManager::query()->whereNotNull('until_on')->sole()->until_on->toDateString());
        $this->assertSame(MessRoles::MEMBER, $this->roleOf($this->rafiqUser->getKey()));

        // He is a member again, and still sees the paper he handed over with.
        $this->asRafiq();
        $this->followRedirects($response)->assertOk()->assertSee('হিসাব বুঝিয়ে দেওয়ার কাগজ');
        $this->get(route('panel.mess_manager.index'))->assertForbidden();
        $this->get(route('panel.mess_manager.hand', ['to' => 'owner']))->assertForbidden();
        $this->post(route('panel.mess_manager.store'), $this->sent('owner'))->assertForbidden();

        // A later paper, between two others, is not his.
        $this->messAs($this->messOwner);
        $this->post(route('panel.mess_manager.store'), $this->sent('owner'))->assertSessionHasNoErrors();
        $owner = Managers::now($this->mess);
        $this->assertNull($owner->member_id);
        $this->post(route('panel.mess_manager.accept', $owner))->assertSessionHasNoErrors();
        $this->asRafiq();
        $this->get(route('panel.mess_manager.paper', $owner))->assertNotFound();
        $this->post(route('panel.mess_manager.accept', $owner))->assertSessionHasErrors('form');
    }

    public function test_cash_goes_right_in_the_books_on_wish_and_never_when_they_moved(): void
    {
        $cash = $this->messAccount('1010');
        $wallet = $this->messAccount('1030');
        $to = $this->mate['karim']->getKey();
        $this->post(route('panel.mess_manager.store'), $this->sent($to, ['seen' => [$cash => 9000_00], 'counted' => [$cash => '9000'], 'post' => '1']))->assertSessionHasErrors('count');
        $this->assertSame(0, MessManager::query()->count());
        $this->post(route('panel.mess_manager.store'), $this->sent($to, ['counted' => [$cash => '9900', $wallet => '4000'], 'post' => '1']))->assertSessionHasNoErrors();
        // Only the cash; a wallet is looked at, not put right.
        $this->assertSame([9900_00, 5000_00], [$this->messBooks('1010'), $this->messBooks('1030')]);
        $money = collect(MessManager::query()->sole()->sheet()['money']);
        $this->assertTrue($money->firstWhere('kind', 'cash')['posted']);
        $this->assertSame([5000_00, 4000_00, false], [$money->firstWhere('counted', 4000_00)['book'], 4000_00, $money->firstWhere('counted', 4000_00)['posted']]);
    }

    public function test_a_manager_gives_no_other_role_and_makes_nobody_owner(): void
    {
        Managers::handOver($this->mess, $this->messOwner, $this->mate['rafiq'], [], false, null, (string) Str::uuid());
        $this->asRafiq();
        $karim = $this->mate['karim'];
        $owner = \App\Models\Role::query()->withoutGlobalScope('business')->where('business_id', $this->mess->getKey())->where('key', 'owner')->value('id');
        $this->post(route('panel.mess_members.login', $karim), ['access' => 'invite', 'role_id' => $owner, 'role' => 'owner', 'level' => 'mess_manager'])->assertSessionHasNoErrors();
        $this->assertSame(MessRoles::MEMBER, $karim->refresh()->membership->role->key);
        $this->assertSame((string) $this->messUserId, (string) $this->mess->refresh()->owner_id);
        // He does not leave or lose the login while he runs the mess.
        $this->post(route('panel.mess_members.leave.store', $this->mate['rafiq']), ['day' => '2026-12-24'])->assertSessionHasErrors('day');
        $this->post(route('panel.mess_members.stop_login', $this->mate['rafiq']))->assertSessionHas('error');
        $this->get(route('panel.mess_members.leave', $this->mate['rafiq']))->assertOk()->assertSee('আগে অন্য কাউকে');
        // Somebody who left cannot take over.
        Members::leave($this->mess, $this->mate['tuhin'], '2026-12-24');
        $this->post(route('panel.mess_manager.store'), $this->sent($this->mate['tuhin']->getKey()))->assertNotFound();
    }

    public function test_the_owner_who_lives_here_is_handed_to_as_a_member(): void
    {
        $me = Members::ownerIn($this->mess, $this->messOwner, ['joined_on' => '2026-12-01']);
        // He runs it already, written or not.
        $this->post(route('panel.mess_manager.store'), $this->sent('owner'))->assertSessionHasErrors('to');
        $this->get(route('panel.mess_manager.index'))->assertDontSee($me->getKey());
        Managers::handOver($this->mess, $this->messOwner, $this->mate['karim'], [], false, null, (string) Str::uuid());
        $this->post(route('panel.mess_manager.store'), $this->sent('owner'))->assertSessionHasNoErrors();
        $this->assertSame($me->getKey(), Managers::now($this->mess)->member_id);
        $this->assertSame('owner', $this->roleOf($this->messUserId));
    }

    /** Without a login the owner writes for him; with the login he gets the role, when the owner gives it. */
    public function test_a_manager_who_gets_his_login_later(): void
    {
        Managers::handOver($this->mess, $this->messOwner, $this->mate['karim'], [], false, null, (string) Str::uuid());
        $this->get(route('panel.mess_manager.index'))->assertSee('লগইন নেই')->assertSeeInOrder(['থেকে</p>', 'লগইন নেই'], false);
        $this->post(route('panel.mess_members.login', $this->mate['karim']), ['access' => 'invite'])->assertSessionHasNoErrors();
        $this->assertSame(MessRoles::MANAGER, $this->mate['karim']->refresh()->membership->role->key);
    }
}
