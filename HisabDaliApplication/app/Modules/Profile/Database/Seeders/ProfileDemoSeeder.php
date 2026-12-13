<?php

namespace App\Modules\Profile\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\User;
use App\Models\Village;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Database\Seeder;

/**
 * M01.03 / M01.04 demo (added by hand; run after PortalDemoSeeder and
 * FarmDemoSeeder):
 *  - রহিম উদ্দিন (01711000001) and করিম মিয়া (01711000002) get an area
 *    (the first village found under সাভার, else the lowest place found)
 *    and a house address line;
 *  - the SRS story of M01.04: করিম মিয়া owns "করিম এগ্রো" (farm), and রহিম
 *    is Data entry there, so রহিম has a business he owns and one he only
 *    works in; the combined summary shows "—" for করিম এগ্রো.
 * Safe to run twice.
 */
class ProfileDemoSeeder extends Seeder
{
    public function run(): void
    {
        $rahim = User::query()->where('mobile', '+8801711000001')->first();
        $karim = User::query()->where('mobile', '+8801711000002')->first();

        if ($rahim === null) {
            return;
        }

        [$level, $id] = $this->place();
        $this->address($rahim, $level, $id, 'উত্তর পাড়া, মসজিদের পাশে');

        if ($karim === null) {
            return;
        }

        $this->address($karim, $level, $id, 'দক্ষিণ পাড়া, বাড়ি নং ১২/B');

        $agro = Business::query()->where('owner_id', $karim->getKey())->where('name', 'করিম এগ্রো')->first()
            ?? BusinessSetup::create($karim, [
                'name' => 'করিম এগ্রো',
                'type' => 'farm',
                'district' => 'dhaka',
                'upazila' => 'সাভার',
                'address' => 'আশুলিয়া রোড, সাভার',
            ]);
        CurrentBusiness::clear();

        $role = Role::withoutGlobalScope('business')->where('business_id', $agro->getKey())->where('key', 'data_entry')->first();
        $exists = Membership::withoutGlobalScope('business')->where('business_id', $agro->getKey())->where('user_id', $rahim->getKey())->exists();

        if ($role !== null && ! $exists) {
            $membership = new Membership(['name' => $rahim->name, 'mobile' => $rahim->mobile, 'role_id' => $role->getKey()]);
            $membership->forceFill([
                'business_id' => $agro->getKey(),
                'user_id' => $rahim->getKey(),
                'status' => Membership::ACTIVE,
                'joined_at' => now()->subDays(12),
                'invited_by' => $karim->getKey(),
            ])->save();
        }
    }

    /** A village under সাভার when the location seed has one, else the lowest place found. @return array{0: ?string, 1: ?string} */
    private function place(): array
    {
        $upazila = Upazila::query()->active()->where('name_bn', 'সাভার')->first() ?? Upazila::query()->active()->first();
        $union = $upazila ? Union::query()->active()->where('upazila_id', $upazila->getKey())->orderBy('name_bn')->first() : null;
        $village = $union ? Village::query()->active()->where('union_id', $union->getKey())->orderBy('name_bn')->first() : null;

        return match (true) {
            $village !== null => ['village', (string) $village->getKey()],
            $union !== null => ['union', (string) $union->getKey()],
            $upazila !== null => ['upazila', (string) $upazila->getKey()],
            default => [null, null],
        };
    }

    private function address(User $user, ?string $level, ?string $id, string $line): void
    {
        if ($user->getAttribute('address_line') !== null) {
            return;
        }

        $user->forceFill(['location_level' => $level, 'location_id' => $id, 'address_line' => $line])->save();
    }
}
