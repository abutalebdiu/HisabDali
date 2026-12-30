<?php

namespace App\Modules\MessPeople\Tests;

use App\Models\Membership;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessPeople\Support\Members;
use App\Modules\MessPeople\Support\Stays;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M54.01 Members of a mess: coming, changing, leaving, coming back, logins. Added by hand (batch 33). */
class MembersTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function sent(array $more = []): array
    {
        return $more + ['name' => 'হাসান', 'mobile' => '০১৭১১-০০০৯২০', 'joined_on' => '2026-12-20', 'eats' => '1', 'usual' => ['breakfast' => '৫০', 'lunch' => '100', 'dinner' => '200'], 'form_key' => (string) Str::uuid()];
    }

    private function close(string $month): void
    {
        DB::table('mess_months')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->mess->getKey(), 'month' => $month, 'state' => 'closed', 'figures' => '{}', 'voucher_ids' => '[]', 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function newest(): MessMember
    {
        return MessMember::query()->with('party')->latest('created_at')->orderByDesc('id')->firstOrFail();
    }

    public function test_somebody_new_comes_once_with_a_seat(): void
    {
        $free = $this->seat['2b'];
        Stays::put($this->mess, $this->mate['tuhin'], null, '2026-12-10', $this->messUserId);
        $form = $this->sent(['seat_id' => $free->getKey(), 'sms_ok' => '1']);
        $this->get(route('panel.mess_members.create'))->assertOk()->assertSee('রুম 2, সিট খ')->assertDontSee('রুম 1, সিট ক');
        $this->post(route('panel.mess_members.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.mess_members.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(5, MessMember::query()->count());
        $new = $this->newest();
        $this->assertSame(['হাসান', '+8801711000920', '2026-12-20', true, true], [$new->name(), $new->party->mobile, $new->joined_on->toDateString(), $new->eats, $new->sms_ok]);
        $this->assertSame(['breakfast' => 50, 'lunch' => 100, 'dinner' => 200], [...['breakfast' => 0, 'lunch' => 0, 'dinner' => 0], ...$new->usual]);
        $this->assertSame(['member'], $new->party->roleKeys());
        $this->assertSame($free->getKey(), Stays::now($this->mess)->get($new->getKey())->seat_id);
        $this->get(route('panel.mess_members.show', $new))->assertOk()->assertSee('রুম 2, সিট খ')->assertSee('½');
        // The log knows that somebody came, not who.
        $this->assertDatabaseHas('audit_logs', ['event' => 'home.mess.member.joined']);
        $this->assertStringNotContainsString('হাসান', DB::table('audit_logs')->where('event', 'like', 'home.mess.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_one_person_is_one_party(): void
    {
        $supplier = new Party(['name' => 'হাসান আলী', 'mobile' => '+8801711000920']);
        $supplier->forceFill(['business_id' => $this->mess->getKey()])->save();
        $supplier->roles()->create(['role_key' => 'supplier']);
        $this->from(route('panel.mess_members.create'))->post(route('panel.mess_members.store'), $this->sent())->assertSessionHasErrors('mobile')->assertSessionHas('mess_ask', ['mobile' => 'same']);
        $this->followingRedirects()->from(route('panel.mess_members.create'))->post(route('panel.mess_members.store'), $this->sent())->assertSee('name="same"', false);
        $this->post(route('panel.mess_members.store'), $this->sent(['same' => '1']))->assertSessionHasNoErrors();
        $this->assertSame($supplier->getKey(), $this->newest()->party_id);
        $this->assertSame(['supplier', 'member'], $supplier->fresh()->roleKeys());
        // He is here: neither the number nor the name comes twice.
        $this->post(route('panel.mess_members.store'), $this->sent(['name' => 'হাসান আলী']))->assertSessionHasErrors('name');
        $this->post(route('panel.mess_members.store'), $this->sent(['name' => 'করিম', 'mobile' => null]))->assertSessionHasErrors('name')->assertSessionHas('mess_ask', ['name' => 'again']);
        $this->post(route('panel.mess_members.store'), $this->sent(['name' => 'করিম', 'mobile' => null, 'again' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(6, MessMember::query()->count());
    }

    public function test_what_the_form_refuses(): void
    {
        $post = fn (array $more) => $this->post(route('panel.mess_members.store'), $this->sent($more));
        $post(['name' => ''])->assertSessionHasErrors('name');
        $post(['mobile' => '12345'])->assertSessionHasErrors('mobile');
        $post(['joined_on' => '2026-12-25'])->assertSessionHasErrors('joined_on');
        $post(['usual' => ['lunch' => '70']])->assertSessionHasErrors('usual.lunch');
        $post(['seat_id' => $this->seat['1a']->getKey()])->assertSessionHasErrors('seat_id');
        $post(['seat_id' => (string) Str::uuid()])->assertSessionHasErrors('seat_id');
        $this->close('2026-11');
        $post(['joined_on' => '2026-11-30'])->assertSessionHasErrors('joined_on');
        $this->assertSame(4, MessMember::query()->count());
        $this->assertSame(0, Party::query()->where('name', 'হাসান')->count());
        $post(['joined_on' => '2026-12-01'])->assertSessionHasNoErrors();
    }

    public function test_what_stood_before_goes_into_the_books_once(): void
    {
        $this->post(route('panel.mess_members.store'), $this->sent(['opening' => '১,২০০', 'opening_side' => 'owes']))->assertSessionHasNoErrors();
        $new = $this->newest();
        $this->assertSame(1200_00, $this->messBooks('2230', $new));
        $this->get(route('panel.mess_members.index'))->assertSee('দেবেন ৳১,২০০');
        $this->get(route('panel.mess_members.edit', $new))->assertOk()->assertSee('১২০০');
        $put = fn (array $more) => $this->put(route('panel.mess_members.update', $new), $this->sent($more));
        $put(['opening' => '500', 'opening_side' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame(-500_00, $this->messBooks('2230', $new));
        // Money stands under the name: he was no slip.
        $this->delete(route('panel.mess_members.destroy', $new))->assertSessionHasErrors('form');
        $this->assertModelExists($new);
    }

    public function test_ten_rows_at_once_all_or_nobody(): void
    {
        $this->get(route('panel.mess_members.many'))->assertOk();
        Stays::put($this->mess, $this->mate['tuhin'], null, '2026-12-01', $this->messUserId);
        $row = fn (string $name, ?string $mobile = null, ?string $seat = null) => ['name' => $name, 'mobile' => $mobile, 'seat_id' => $seat];
        $key = (string) Str::uuid();
        $bad = ['joined_on' => '2026-12-01', 'form_key' => $key, 'rows' => [0 => $row('জামাল', '০১৭১১০০০৯৩০', $this->seat['2b']->getKey()), 1 => $row(''), 3 => $row('কামাল', null, $this->seat['1a']->getKey())]];
        $this->post(route('panel.mess_members.many.store'), $bad)->assertSessionHasErrors('rows.3.seat_id');
        $this->assertSame(4, MessMember::query()->count());
        $good = ['rows' => [0 => $bad['rows'][0], 3 => $row('কামাল')]] + $bad;
        $this->post(route('panel.mess_members.many.store'), $good)->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_members.index'));
        $this->post(route('panel.mess_members.many.store'), $good)->assertSessionHasNoErrors();
        $this->assertSame(6, MessMember::query()->count());
        $this->assertSame(['breakfast' => 0, 'lunch' => 100, 'dinner' => 100], $this->sorted($this->newest()->usual));
        $this->post(route('panel.mess_members.many.store'), ['joined_on' => '2026-12-01', 'form_key' => (string) Str::uuid(), 'rows' => [$row('')]])->assertSessionHasErrors('rows');
    }

    public function test_he_leaves_and_everything_that_hangs_on_it(): void
    {
        $rafiq = $this->mate['rafiq'];
        $this->get(route('panel.mess_members.leave', $rafiq))->assertOk()->assertSee('এখন পর্যন্ত হিসাব');
        $leave = fn (string $day) => $this->post(route('panel.mess_members.leave.store', $rafiq), ['day' => $day]);
        $leave('2026-12-25')->assertSessionHasErrors('day');
        $leave('2026-10-31')->assertSessionHasErrors('day');
        DB::table('mess_meals')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->mess->getKey(), 'member_id' => $rafiq->getKey(), 'day' => '2026-12-16', 'lunch' => 100, 'by_self' => true]);
        DB::table('mess_meals')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->mess->getKey(), 'member_id' => $rafiq->getKey(), 'day' => '2026-12-22']);
        $leave('2026-12-15')->assertSessionHasErrors('day');
        $leave('2026-12-20')->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20', $rafiq->refresh()->left_on->toDateString());
        $this->assertSame(1, DB::table('mess_meals')->count());
        $this->assertSame('2026-12-20', $rafiq->stays()->first()->until_on->toDateString());
        $this->assertArrayHasKey($this->seat['1a']->getKey(), Stays::freeSeats($this->mess));
        $this->assertSame(Membership::REMOVED, Membership::query()->where('user_id', $this->rafiqUser->getKey())->value('status'));
        $this->get(route('panel.mess_members.index'))->assertOk()->assertSee('চলে গেছেন');
        // Not again, and not twice.
        $leave('2026-12-20')->assertSessionHas('error');

        // It was a slip: he is still here, on his seat; the login is given again.
        $this->post(route('panel.mess_members.undo_leave', $rafiq))->assertSessionHas('success');
        $this->assertNull($rafiq->refresh()->left_on);
        $this->assertSame($this->seat['1a']->getKey(), Stays::now($this->mess)->get($rafiq->getKey())->seat_id);
        $this->post(route('panel.mess_members.login', $rafiq), ['access' => 'invite'])->assertSessionHasNoErrors();
        $this->assertSame(Membership::INVITED, $rafiq->refresh()->membership->status);
    }

    public function test_he_comes_back_as_a_new_row_of_the_same_person(): void
    {
        $karim = $this->mate['karim'];
        Members::leave($this->mess, $karim, '2026-12-10');
        $this->get(route('panel.mess_members.back', $karim))->assertOk()->assertSee('করিম আবার এসেছেন');
        $back = fn (string $day) => $this->post(route('panel.mess_members.back.store', $karim), ['joined_on' => $day, 'eats' => '1', 'seat_id' => $this->seat['1b']->getKey(), 'form_key' => (string) Str::uuid()]);
        $back('2026-12-10')->assertSessionHasErrors('joined_on');
        $back('2026-12-15')->assertSessionHasNoErrors();
        $rows = MessMember::query()->where('party_id', $karim->party_id)->orderBy('joined_on')->get();
        $this->assertCount(2, $rows);
        $this->assertNull($rows[1]->left_on);
        $back('2026-12-16')->assertSessionHasErrors('name');
        // The older time is not opened again under the new one.
        $this->post(route('panel.mess_members.undo_leave', $karim))->assertSessionHas('error');
        $this->get(route('panel.mess_members.show', $rows[1]))->assertOk()->assertSee('আগে যখন ছিলেন');
        // The page of the member lists him once.
        $this->assertSame([], Members::gone($this->mess)->all());
    }

    public function test_days_of_a_closed_month_stay(): void
    {
        $this->close('2026-11');
        $karim = $this->mate['karim'];
        $this->post(route('panel.mess_members.leave.store', $karim), ['day' => '2026-11-20'])->assertSessionHasErrors('day');
        $this->put(route('panel.mess_members.update', $karim), ['name' => 'করিম', 'mobile' => $karim->party->mobile, 'joined_on' => '2026-11-10', 'eats' => '1'])->assertSessionHasErrors('joined_on');
        // The last day of the closed month changes nothing in it.
        $this->post(route('panel.mess_members.leave.store', $karim), ['day' => '2026-11-30'])->assertSessionHasNoErrors();
    }

    public function test_the_day_of_coming_is_put_right_with_the_seat(): void
    {
        $karim = $this->mate['karim'];
        $put = fn (string $day, array $more = []) => $this->put(route('panel.mess_members.update', $karim), $more + ['name' => 'করিম মিয়া', 'mobile' => '০১৭১১০০০৯০২', 'joined_on' => $day, 'eats' => null, 'usual' => ['lunch' => '0', 'dinner' => '100']]);
        $put('2026-11-05')->assertSessionHasNoErrors();
        $karim->refresh();
        $this->assertSame(['2026-11-05', '2026-11-05', false], [$karim->joined_on->toDateString(), $karim->stays()->first()->from_on->toDateString(), $karim->eats]);
        $this->assertSame('করিম মিয়া', $karim->party->refresh()->name);
        $put('2026-11-05', ['mobile' => '01711000903'])->assertSessionHasErrors('mobile');
        DB::table('mess_meals')->updateOrInsert(['member_id' => $karim->getKey(), 'day' => '2026-11-06'], ['id' => (string) Str::uuid(), 'business_id' => $this->mess->getKey(), 'lunch' => 100, 'by_self' => true]);
        $put('2026-11-10')->assertSessionHasErrors('joined_on');
    }

    public function test_a_slip_goes_and_nobody_else(): void
    {
        $this->post(route('panel.mess_members.store'), $this->sent(['mobile' => null]))->assertSessionHasNoErrors();
        $slip = $this->newest();
        $this->get(route('panel.mess_members.show', $slip))->assertSee('ভুলে লেখা হয়েছে');
        $this->delete(route('panel.mess_members.destroy', $slip))->assertRedirect(route('panel.mess_members.index'));
        $this->assertModelMissing($slip);
        // রফিক has a login, তুহিন a bazar turn.
        DB::table('mess_turns')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->mess->getKey(), 'member_id' => $this->mate['tuhin']->getKey(), 'from_on' => '2026-12-26', 'until_on' => '2026-12-27']);
        foreach (['rafiq', 'tuhin'] as $key) {
            $this->delete(route('panel.mess_members.destroy', $this->mate[$key]))->assertSessionHasErrors('form');
        }
    }

    public function test_a_login_gives_the_own_pages_and_nothing_else(): void
    {
        $karim = $this->mate['karim'];
        $login = fn (array $more) => $this->post(route('panel.mess_members.login', $karim), $more);
        $login(['access' => 'password', 'temp_password' => 'short'])->assertSessionHasErrors('temp_password');
        $login(['access' => 'password', 'temp_password' => 'Pass-1234', 'temp_password_confirmation' => 'Pass-1234'])->assertSessionHasNoErrors();
        $membership = $karim->refresh()->membership;
        $this->assertSame([MessRoles::MEMBER, Membership::ACTIVE, '+8801711000902'], [$membership->role->key, $membership->status, $membership->mobile]);
        $login(['access' => 'invite'])->assertSessionHasErrors('mobile');

        // The own password and the question about the age (batch 49) are behind him.
        $this->messAs(User::query()->findOrFail($membership->user_id)->forceFill(['must_change_password' => false, 'age_asked_at' => now()]));
        foreach ([route('panel.mess_members.index'), route('panel.mess_members.show', $this->mate['tuhin']), route('panel.mess_members.create'), route('panel.mess_rooms.index'), route('panel.mess_manager.index'), route('panel.mess_manager.hand', ['to' => $karim->getKey()]), route('panel.parties.index')] as $address) {
            $this->get($address)->assertForbidden();
        }
        $this->post(route('panel.mess_members.store'), $this->sent())->assertForbidden();
        $this->post(route('panel.mess_manager.store'), ['to' => $karim->getKey()])->assertForbidden();

        $this->messAs($this->messOwner);
        $this->post(route('panel.mess_members.stop_login', $karim))->assertSessionHas('success');
        $this->assertSame(Membership::REMOVED, $membership->refresh()->status);
    }

    /** A login that was there before keeps its own role; a number of another member is refused. */
    public function test_logins_that_were_there_before(): void
    {
        $viewer = \App\Models\Role::query()->withoutGlobalScope('business')->where('business_id', $this->mess->getKey())->where('key', 'viewer')->firstOrFail();
        $staff = new Membership(['name' => 'তুহিন', 'mobile' => '+8801711000904']);
        $staff->forceFill(['business_id' => $this->mess->getKey(), 'user_id' => User::factory()->create(['mobile' => '+8801711000904'])->getKey(), 'role_id' => $viewer->getKey(), 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->post(route('panel.mess_members.login', $this->mate['tuhin']), [])->assertSessionHasNoErrors();
        $this->assertSame([$staff->getKey(), 'viewer'], [$this->mate['tuhin']->refresh()->membership_id, $staff->refresh()->role->key]);
        $this->post(route('panel.mess_members.stop_login', $this->mate['tuhin']))->assertSessionHas('error');
        Members::leave($this->mess, $this->mate['tuhin'], '2026-12-24');
        $this->assertSame(Membership::ACTIVE, $staff->refresh()->status);

        $new = $this->messMember('হাসান');
        $this->post(route('panel.mess_members.login', $new), ['access' => 'invite'])->assertSessionHasErrors('mobile');
        $this->post(route('panel.mess_members.login', $new), ['mobile' => '01711000901', 'access' => 'invite'])->assertSessionHasErrors('mobile');
        $this->post(route('panel.mess_members.login', $new), ['mobile' => '০১৭১১০০০৯৪০', 'access' => 'invite'])->assertSessionHasNoErrors();
        $this->assertSame('+8801711000940', $new->party->refresh()->mobile);
    }

    public function test_the_owner_lives_here_too_and_stays_owner(): void
    {
        $this->get(route('panel.mess_members.owner'))->assertOk()->assertSee('আমিও মেসে থাকি');
        $this->post(route('panel.mess_members.owner.store'), ['joined_on' => '2026-12-01', 'eats' => '1', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $me = Members::ownerMember($this->mess);
        $this->assertTrue($me->membership->isOwner());
        $this->post(route('panel.mess_members.owner.store'), ['joined_on' => '2026-12-02', 'form_key' => (string) Str::uuid()]);
        $this->assertSame(5, MessMember::query()->count());
        $this->get(route('panel.mess_members.owner'))->assertRedirect(route('panel.mess_members.show', $me));
        $this->get(route('panel.mess_members.index'))->assertDontSee(route('panel.mess_members.owner'));
        Members::leave($this->mess, $me, '2026-12-24');
        $this->assertTrue($me->membership->refresh()->isOwner());
        $this->assertSame(Membership::ACTIVE, $me->membership->status);
        $this->get(route('panel.mess_members.index'))->assertOk();
        $this->messClock('2026-12-28 10:00');
        $this->post(route('panel.mess_members.back.store', $me), ['joined_on' => '2026-12-27', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertNotNull(Members::ownerMember($this->mess));
    }

    public function test_a_member_of_now_is_not_closed_in_the_list_of_people(): void
    {
        $party = $this->mate['karim']->party;
        $party->roles()->create(['role_key' => 'supplier']);
        $this->assertNotNull(PartyRoles::closeRefusal($party->fresh(), 'member'));
        $this->post(route('panel.parties.archive', $party))->assertSessionHas('error');
        $this->from(route('panel.parties.index'))->delete(route('panel.parties.destroy', $party))->assertRedirect();
        $this->assertModelExists($party);
        Members::leave($this->mess, $this->mate['karim'], '2026-12-24');
        $this->assertNull(PartyRoles::closeRefusal($party->fresh(), 'member'));
    }

    public function test_the_member_of_another_mess_is_not_there(): void
    {
        $mine = $this->mate['karim'];
        ['business' => $other] = $this->signInOwner('mess');
        $this->freshAccess();
        $this->get(route('panel.mess_members.show', $mine))->assertNotFound();
        $this->post(route('panel.mess_members.leave.store', $mine), ['day' => '2026-12-24'])->assertNotFound();
        $this->post(route('panel.mess_rooms.away', $this->seat['1a']->room_id))->assertNotFound();
        $this->get(route('panel.mess_manager.hand', ['to' => $mine->getKey()]))->assertRedirect(route('panel.mess_manager.index'));
        $this->post(route('panel.mess_manager.store'), ['to' => $mine->getKey(), 'form_key' => (string) Str::uuid()])->assertNotFound();
        $this->assertNull($mine->refresh()->left_on);
        $this->assertSame(0, Members::query($other)->count());
    }

    /** @param array<string, int> $meals @return array<string, int> */
    private function sorted(array $meals): array
    {
        return array_merge(['breakfast' => -1, 'lunch' => -1, 'dinner' => -1], $meals);
    }
}
