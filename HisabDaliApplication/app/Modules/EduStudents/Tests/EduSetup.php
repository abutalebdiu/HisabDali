<?php

namespace App\Modules\EduStudents\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * M73, M74 A school and a coaching centre for the tests of their parts: call
 * $this->setUpEdu() (both, the school is open) in setUp(). It is Tuesday 12
 * January 2027, 11:00 in Dhaka. Names and mobiles are invented. Added by hand
 * (batch 43).
 *
 *     $five = $this->group('পঞ্চম', 'ক');                         // of the school
 *     $child = $this->admit($five, 'নমুনা রাফি', roll: 12);          // with a guardian and both consents
 *     $batch = $this->group('SSC ২০২৭ গণিত', house: 'coaching');
 *     $this->openHouse('coaching');                                // sign in there as its owner
 *     $this->asEduStaff('data_entry');                             // somebody of the office of the open house
 */
trait EduSetup
{
    protected Business $school;

    protected User $schoolOwner;

    protected Business $coaching;

    protected User $coachingOwner;

    /** The house that is open: 'school' or 'coaching'. */
    protected string $eduHouse = Houses::SCHOOL;

    private int $eduMobile = 9000;

    protected function setUpEdu(string $open = Houses::SCHOOL): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-12 11:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->coachingOwner, 'business' => $this->coaching] = $this->signInOwner('coaching');
        ['user' => $this->schoolOwner, 'business' => $this->school] = $this->signInOwner('school');
        $this->openHouse($open);
    }

    protected function eduBusiness(?string $house = null): Business
    {
        return ($house ?? $this->eduHouse) === Houses::SCHOOL ? $this->school : $this->coaching;
    }

    protected function eduUserId(?string $house = null): string
    {
        return (string) (($house ?? $this->eduHouse) === Houses::SCHOOL ? $this->schoolOwner : $this->coachingOwner)->getKey();
    }

    /** The owner of this house is signed in and has it open. */
    protected function openHouse(string $house): void
    {
        $this->eduHouse = $house;
        $owner = $house === Houses::SCHOOL ? $this->schoolOwner : $this->coachingOwner;
        $this->actingAs($owner)->withSession([CurrentBusiness::SESSION_KEY => $this->eduBusiness()->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($owner, $this->eduBusiness());
    }

    /** Somebody else signs in to the open house, with a template role, without or with other permissions. @param list<string> $without @param list<string>|null $only */
    protected function asEduStaff(string $role = 'data_entry', array $without = [], ?array $only = null): User
    {
        $business = $this->eduBusiness();
        $user = $this->signInStaff($business, $role);

        if ($without !== [] || $only !== null) {
            $row = Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', $role)->firstOrFail();
            $row->syncPermissions($only ?? array_values(array_diff($row->permissionKeys(), $without)));
            $this->freshAccess();
        }

        $this->openBusinessAs($user, $business);

        return $user;
    }

    /** A class of the school, or a batch of the coaching centre. */
    protected function group(string $name = 'পঞ্চম', ?string $section = null, ?int $seats = null, ?string $house = null): EduGroup
    {
        $house ??= $this->eduHouse;

        return Groups::add($this->eduBusiness($house), $house, ['name' => $name, 'section' => $section, 'seats' => $seats], $this->eduUserId($house));
    }

    /** A party that is nobody's guardian yet. */
    protected function guardian(string $name = 'নমুনা অভিভাবক', ?string $mobile = null, ?string $house = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile ?? $this->nextMobile()]);
        $party->forceFill(['business_id' => $this->eduBusiness($house)->getKey()])->save();
        $party->roles()->create(['role_key' => 'guardian']);

        return $party;
    }

    /**
     * Somebody is admitted into a group (or several batches), with a guardian
     * of his own unless one is given.
     *
     * @param  EduGroup|list<EduGroup>  $groups
     * @param  array<string, mixed>  $more  goes over the data of Students::admit()
     */
    protected function admit(EduGroup|array $groups, string $name = 'নমুনা রাফি', ?int $roll = null, ?Party $guardian = null, string $on = '2027-01-01', bool $sms = true, array $more = []): EduStudent
    {
        $groups = is_array($groups) ? $groups : [$groups];
        $house = $groups[0]->house;
        $data = [
            'name' => $name, 'relation' => 'father', 'groups' => array_map(fn (EduGroup $g) => (string) $g->getKey(), $groups), 'roll' => $roll, 'on' => $on,
            'consent' => ['how' => 'paper', 'sms' => $sms], 'form_key' => (string) Str::uuid(),
        ];
        $data += $guardian === null ? ['guardian_name' => 'নমুনা অভিভাবক '.$this->eduMobile, 'guardian_mobile' => $this->nextMobile()] : ['guardian_name' => $guardian->name, 'guardian_mobile' => $guardian->mobile, 'same' => true];

        return Students::admit($this->eduBusiness($house), $house, $more + $data, $this->eduUserId($house));
    }

    private function nextMobile(): string
    {
        return '+880171100'.($this->eduMobile++);
    }
}
