<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M75 A private tutor of 12 January 2027, 11:00 in Dhaka. Names and mobiles are invented. Added by hand (batch 44). */
trait TutorSetup
{
    protected Business $tutor;

    protected User $owner;

    private int $mobile = 3000;

    protected function setUpTutor(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2027-01-12 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->tutor] = $this->signInOwner('tutor');
        BusinessBooks::setUp($this->tutor);
        $this->asOwner();
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->tutor->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->tutor);
    }

    /** Somebody who helps the tutor, with only these permissions. @param list<string> $only */
    protected function asHelper(array $only): User
    {
        $user = $this->signInStaff($this->tutor, 'data_entry');
        Role::query()->withoutGlobalScope('business')->where('business_id', $this->tutor->getKey())->where('key', 'data_entry')->firstOrFail()->syncPermissions($only);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->tutor);

        return $user;
    }

    protected function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    protected function nextMobile(): string
    {
        return '+880171200'.($this->mobile++);
    }

    /** A place with one student, as Tuitions::create() takes it. @param array<string, mixed> $more */
    protected function place(array $more = []): EduBatch
    {
        return Tuitions::create($this->tutor, $more + $this->person() + [
            'place' => 'সপ্তম শ্রেণি, গণিত', 'weekdays' => ['sat', 'mon', 'wed'], 'from' => '17:00', 'until' => '18:30', 'fee' => 200000, 'due_day' => 5, 'pays' => 'after',
        ], (string) $this->owner->getKey());
    }

    /** @return array<string, mixed> */
    protected function person(string $name = 'নমুনা রাফি', bool $sms = true): array
    {
        return ['name' => $name, 'relation' => 'father', 'guardian_name' => 'নমুনা অভিভাবক '.$this->mobile, 'guardian_mobile' => $this->nextMobile(), 'consent' => ['how' => 'present', 'sms' => $sms], 'on' => '2027-01-02', 'first_month' => '2027-01-01', 'form_key' => (string) Str::uuid()];
    }

    /** The form of a new place as a browser sends it. @param array<string, mixed> $more @return array<string, mixed> */
    protected function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'name' => 'নমুনা রাফি', 'relation' => 'mother', 'guardian_name' => 'নমুনা রহিমা', 'guardian_mobile' => '০১৭১২০০২৯৯৯', 'on' => '2027-01-02', 'place' => 'সপ্তম শ্রেণি, গণিত', 'weekdays' => ['sat', 'mon'], 'from' => '১৭:০০', 'until' => '18:30',
            'fee' => '২,০০০', 'due_day' => '৫', 'pays' => 'after', 'first_month' => '2027-01', 'first_sum' => '', 'consent_how' => 'present'];
    }

    protected function student(int $number = 1): EduStudent
    {
        return EduStudent::query()->withoutGlobalScope('business')->where('business_id', $this->tutor->getKey())->where('number', $number)->with(['party', 'current.group'])->sole();
    }

    /** What a student was asked, by month: "2027-01" => taka. @return array<string, int> */
    protected function asked(EduStudent $student): array
    {
        return collect(Charges::state($this->tutor, Houses::TUTOR, [(string) $student->getKey()])[(string) $student->getKey()]['rows'])->mapWithKeys(fn (array $r) => [substr((string) $r['month'], 0, 7) => intdiv($r['asked'] - $r['discount'], 100)])->all();
    }

    protected function cash(): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->tutor->getKey())->where('code', '1010')->sole()->getKey();
    }
}
