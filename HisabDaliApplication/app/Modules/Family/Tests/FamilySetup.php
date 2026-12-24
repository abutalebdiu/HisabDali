<?php

namespace App\Modules\Family\Tests;

use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\Levels;
use App\Modules\Family\Support\Members;
use App\Modules\Home\Tests\HomeSetup;
use App\Support\Access\CurrentBusiness;

/**
 * M53 A family for the tests: the head, and a member with a login for each of
 * the four levels, all active; and a child without one. Names are invented.
 * Call $this->setUpFamily() in setUp(). Added by hand (batch 32).
 */
trait FamilySetup
{
    use HomeSetup;

    protected FamilyMember $head;

    /** @var array<string, FamilyMember> level => member */
    protected array $member = [];

    protected FamilyMember $child;

    protected const NAMES = [Levels::FULL => 'রাশেদা', Levels::LOOK => 'আব্বাস', Levels::OWN_SHARED => 'সোহেল', Levels::OWN => 'মিতালি'];

    protected function setUpFamily(): void
    {
        $this->setUpHome('family');
        $this->head = Members::head($this->home);
        $n = 0;

        foreach (self::NAMES as $level => $name) {
            $user = User::factory()->create(['name' => $name, 'mobile' => '+88017110008'.sprintf('%02d', ++$n), 'mobile_verified_at' => now()]);
            [$member] = Members::add($this->home, $this->homeOwner, ['name' => $name, 'relation' => ['wife', 'father', 'brother', 'daughter'][$n - 1]], ['mobile' => $user->mobile, 'level' => $level]);
            $member->membership->forceFill(['status' => Membership::ACTIVE, 'joined_at' => now()])->save();
            $this->member[$level] = $member->refresh();
        }

        [$this->child] = Members::add($this->home, $this->homeOwner, ['name' => 'ঝুমঝুমি', 'relation' => 'son']);
    }

    /** The next pages are opened by the member of this level, or by the head (null). */
    protected function as(?string $level): User
    {
        $user = $level === null ? $this->homeOwner : $this->member[$level]->membership->user;
        $this->freshAccess();
        $this->flushSession();
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $this->home->getKey(), 'locale' => 'bn']);
        $this->openBusinessAs($user, $this->home);

        return $user;
    }

    /** A cost paid with the cash of the family by the head, for a member or (null) common. */
    protected function familyCost(string $head, int $paisa, ?FamilyMember $for, string $words = '', string $money = '1010', string $day = '2026-12-24'): Voucher
    {
        $voucher = $this->homeEntry('expense', $head, $paisa, $day, $money, $words);
        FamilyCosts::mark($voucher, $for === null ? null : (string) $for->getKey(), userId: $this->homeUserId);

        return $voucher;
    }

    /** What a form of a cost sends. @return array<string, mixed> */
    protected function costForm(array $change = []): array
    {
        return $change + ['sum' => '৫০০', 'head' => $this->homeAccount('5130'), 'family_for' => 'common', 'from' => $this->homeAccount('1010'), 'day' => '2026-12-24', 'words' => 'চাল', 'form_key' => (string) \Illuminate\Support\Str::uuid()];
    }
}
