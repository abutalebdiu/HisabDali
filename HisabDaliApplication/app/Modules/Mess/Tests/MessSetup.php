<?php

namespace App\Modules\Mess\Tests;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Models\MessRoom;
use App\Modules\Mess\Models\MessSeat;
use App\Modules\Mess\Models\MessStay;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * M54 A mess for the tests of its parts: call $this->setUpMess() in setUp().
 * It is Thursday 24 December 2026, 11:00 in Dhaka. The owner (who runs it) is
 * signed in; ৳10,000 cash and ৳5,000 bKash since 1 November 2026. Four members since
 * 1 November: রফিক and করিম in room 1 (seats ক, খ: rent ৳3,000 and ৳2,000), সোহেল and তুহিন in room 2 (no rent set);
 * রফিক has a login as a member. Rows are written straight into the tables. Names are invented. Added by hand (batch 33).
 */
trait MessSetup
{
    protected Business $mess;

    protected User $messOwner;

    protected string $messUserId;

    /** @var array<string, MessMember> rafiq, karim, sohel, tuhin */
    protected array $mate = [];

    /** @var array<string, MessSeat> 1a, 1b, 2a, 2b */
    protected array $seat = [];

    protected User $rafiqUser;

    protected function setUpMess(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->messClock('2026-12-24 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->messOwner, 'business' => $this->mess] = $this->signInOwner('mess');
        $this->mess->forceFill(['name' => 'নমুনা মেস'])->save();
        BusinessBooks::setUp($this->mess);
        $this->messUserId = (string) $this->messOwner->getKey();
        Posting::post($this->mess, '2026-11-01', ['1010' => ['debit' => 10000_00], '1030' => ['debit' => 5000_00], '3010' => ['credit' => 15000_00]], $this->mess);

        foreach (['1' => ['ক' => 3000_00, 'খ' => 2000_00], '2' => ['ক' => null, 'খ' => null]] as $room => $seats) {
            $r = tap(new MessRoom, fn (MessRoom $m) => $m->forceFill(['business_id' => $this->mess->getKey(), 'name' => 'রুম '.$room])->save());

            foreach ($seats as $label => $rent) {
                $this->seat[$room.($label === 'ক' ? 'a' : 'b')] = tap(new MessSeat, fn (MessSeat $s) => $s->forceFill(['business_id' => $this->mess->getKey(), 'room_id' => $r->getKey(), 'label' => 'সিট '.$label, 'rent_paisa' => $rent])->save());
            }
        }

        foreach (['rafiq' => ['রফিক', '1a'], 'karim' => ['করিম', '1b'], 'sohel' => ['সোহেল', '2a'], 'tuhin' => ['তুহিন', '2b']] as $key => [$name, $seat]) {
            $this->mate[$key] = $this->messMember($name, '2026-11-01', $seat, '+88017110009'.sprintf('%02d', count($this->mate) + 1));
        }

        $this->rafiqUser = User::factory()->create(['name' => 'রফিক', 'mobile' => '+8801711000901', 'mobile_verified_at' => now()]);
        $login = new Membership(['name' => 'রফিক', 'mobile' => '+8801711000901']);
        $login->forceFill(['business_id' => $this->mess->getKey(), 'user_id' => $this->rafiqUser->getKey(), 'role_id' => MessRoles::role($this->mess, MessRoles::MEMBER)->getKey(), 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->mate['rafiq']->forceFill(['membership_id' => $login->getKey()])->save();
    }

    protected function messMember(string $name, string $from = '2026-12-01', ?string $seat = null, ?string $mobile = null, ?string $until = null): MessMember
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->mess->getKey()])->save();
        $party->roles()->create(['role_key' => 'member']);
        $member = tap(new MessMember, fn (MessMember $m) => $m->forceFill(['business_id' => $this->mess->getKey(), 'party_id' => $party->getKey(), 'joined_on' => $from, 'left_on' => $until])->save());
        $seat === null || tap(new MessStay, fn (MessStay $s) => $s->forceFill(['business_id' => $this->mess->getKey(), 'seat_id' => $this->seat[$seat]->getKey(), 'member_id' => $member->getKey(), 'from_on' => $from, 'until_on' => $until])->save());

        return $member->refresh()->load('party');
    }

    protected function messClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** The next pages are opened by রফিক, who holds a login as a member only. */
    protected function asRafiq(): void
    {
        $this->messAs($this->rafiqUser);
    }

    protected function messAs(User $user): void
    {
        $this->freshAccess();
        $this->flushSession();
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $this->mess->getKey(), 'locale' => 'bn']);
        $this->openBusinessAs($user, $this->mess);
    }

    protected function messAccount(string $code): string
    {
        return (string) DB::table('accounts')->where('business_id', $this->mess->getKey())->where('code', $code)->value('id');
    }

    /** Debit less credit of an account of the books, in paisa; of one member with $party. */
    protected function messBooks(string $code, ?MessMember $member = null): int
    {
        return (int) DB::table('ledger_lines')->where('business_id', $this->mess->getKey())->where('account_id', $this->messAccount($code))->when($member !== null, fn ($q) => $q->where('party_id', $member->party_id))
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as s')->value('s');
    }
}
