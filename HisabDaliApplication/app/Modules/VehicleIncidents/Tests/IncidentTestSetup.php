<?php

namespace App\Modules\VehicleIncidents\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Tests\DailyTestSetup;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\VehicleIncidents\Support\Incidents;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M37.06 What the tests of accidents and fines share. Added by hand (batch 24). */
trait IncidentTestSetup
{
    use DailyTestSetup;

    /** @param array<string, mixed> $more @return array<string, mixed> the form of a new incident */
    protected function form(VehicleDuty $duty, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'kind' => 'accident', 'asset_id' => (string) $duty->asset_id, 'day' => self::DAY, 'at' => '08:30', 'driver' => 'auto', 'story' => 'পেছন থেকে ধাক্কা লেগেছে', 'place' => 'মিরপুর ১০', 'hurt' => 'none', 'insurance' => 'none'];
    }

    /** @param array<string, mixed> $more */
    protected function incident(Business $business, VehicleDuty $duty, array $more = []): VehicleIncident
    {
        $data = $this->form($duty, $more);

        return Incidents::create($business, $data + ['expected_paisa' => null, 'deadline_on' => null, 'police_no' => null], (string) $business->owner_id);
    }

    protected function cashId(Business $business): string
    {
        return (string) Deposits::accounts((string) $business->getKey())->first()->id;
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function costForm(Business $business, string $amount, array $more = []): array
    {
        return $more + ['cost_key' => (string) Str::uuid(), 'cost_what' => 'repair', 'cost_amount' => $amount, 'cost_day' => self::DAY, 'cost_pay' => 'now', 'cost_account_id' => $this->cashId($business)];
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function shareForm(string $amount, array $more = []): array
    {
        return $more + ['share_key' => (string) Str::uuid(), 'share_amount' => $amount, 'share_day' => self::DAY, 'share_note' => 'মোবাইলে কথা বলছিলেন'];
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function backForm(Business $business, string $amount, array $more = []): array
    {
        return $more + ['back_key' => (string) Str::uuid(), 'back_what' => 'other_side', 'back_amount' => $amount, 'back_day' => self::DAY, 'back_account_id' => $this->cashId($business)];
    }

    protected function lastMoney(string $kind): VehicleIncidentMoney
    {
        return VehicleIncidentMoney::query()->withoutGlobalScope('business')->where('kind', $kind)->orderByDesc('id')->firstOrFail();
    }

    /** Somebody new in the business who holds these rights only. @param list<string> $keys */
    protected function memberWith(Business $business, array $keys): void
    {
        Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', 'viewer')->firstOrFail()->syncPermissions($keys);
        $this->signInStaff($business->fresh(), 'viewer');
    }

    protected function picture(string $name = 'scene.jpg', int $width = 1800): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, 1200);
    }

    /** Debits and credits of the whole ledger are the same. */
    protected function assertBalanced(Business $business): void
    {
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $business->getKey())->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n'));
    }
}
