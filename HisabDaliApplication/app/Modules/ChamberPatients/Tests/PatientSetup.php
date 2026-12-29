<?php

namespace App\Modules\ChamberPatients\Tests;

use App\Modules\ChamberFees\Tests\ChamberSetup;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGates;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M76.01 The chamber of the tests with names of patients: openGate(), patient(), hours(), give(). Everything is invented. Added by hand (batch 44). */
trait PatientSetup
{
    use ChamberSetup;

    protected function openGate(int $months = 24): ChamberPatientGate
    {
        $admin = $this->signInAdmin();
        $gate = PatientGates::open(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'সম্মতি নিয়ে নাম রাখা যায়।', 'keep_months' => $months], $admin);
        $this->asDoctor();

        return $gate;
    }

    protected function asDoctor(): void
    {
        auth()->guard('admin')->forgetUser();
        $this->actingAs($this->doctor, 'web')->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => (string) $this->chamber->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->doctor, $this->chamber);
    }

    protected function shutGate(): void
    {
        ChamberPatientGate::query()->notShut()->firstOrFail()->forceFill(['shut_at' => now(), 'shut_reason' => 'পরীক্ষা'])->save();
    }

    /** @param array<string, mixed> $more */
    protected function patient(string $name = 'নমুনা রহিমা', ?string $mobile = '01711000001', bool $sms = false, array $more = []): ChamberPatient
    {
        return Patients::add($this->chamber, $more + ['name' => $name, 'mobile' => $mobile, 'how' => 'present', 'given_by' => 'patient', 'sms' => $sms], $this->by());
    }

    /** @param array<string, mixed> $more */
    protected function hours(array $more = []): \App\Models\Schedule
    {
        return Hours::write($this->chamber, $more + ['weekdays' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'], 'from' => '17:00', 'until' => '21:00', 'starts_on' => '2027-01-01'], $this->by());
    }

    /** @param array<string, mixed> $more */
    protected function give(array $more = []): ChamberSerial
    {
        return Serials::give($this->chamber, $more + ['day' => '2027-01-12', 'kind' => 'new', 'form_key' => (string) Str::uuid()], $this->by());
    }

    protected function switchSms(array $on): void
    {
        ChamberSettings::save($this->chamber->refresh(), $on + ['sms_name' => 'নমুনা চেম্বার']);
    }

    protected function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    protected function not(string $reason, \Closure $do): ChamberException
    {
        try {
            $do();
        } catch (ChamberException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** Nothing in the change log, the notices, the sessions, the books and the schedules says this. */
    protected function assertNowhere(string ...$words): void
    {
        foreach (['audit_logs', 'notifications', 'sessions', 'vouchers', 'voucher_lines', 'schedules', 'chamber_patients', 'chamber_consents', 'chamber_serials', 'chamber_messages', 'parties'] as $table) {
            $all = DB::getSchemaBuilder()->hasTable($table) ? DB::table($table)->selectRaw("coalesce(string_agg(to_jsonb({$table})::text, ' '), '') as t")->value('t') : '';

            foreach ($words as $word) {
                $this->assertStringNotContainsString($word, $all, $table);
                $this->assertStringNotContainsString(trim((string) json_encode($word), '"'), $all, $table);
            }
        }
    }
}
