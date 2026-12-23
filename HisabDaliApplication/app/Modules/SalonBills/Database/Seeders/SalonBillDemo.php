<?php

namespace App\Modules\SalonBills\Database\Seeders;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\Plans;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use Illuminate\Support\Str;

/** Demo of M42.03 for the salon of SalonDemoSeeder: a package, a card, and three bills of today. Invented; stops when there are plans. Added by hand (batch 26). */
final class SalonBillDemo
{
    public static function fill(Business $business): void
    {
        $cash = SalesBook::cashAccountId($business);

        if ($cash === null || SalonPlan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $services = Services::active($business)->keyBy(fn (SalonService $s) => $s->name_bn);
        $staff = Staff::active($business)->values();
        $people = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereHas('roles', fn ($q) => $q->where('role_key', 'customer'))->orderBy('created_at')->orderBy('id')->limit(2)->get();

        if (! isset($services['ফেসিয়াল'], $services['হেয়ার স্পা'], $services['ম্যানিকিউর']) || $staff->isEmpty() || $people->count() < 2) {
            return;
        }

        $id = fn (string $name) => (string) $services[$name]->getKey();
        $pay = fn () => ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $cash]], 'auto_pay' => true];
        $who = fn (int $i) => (string) $staff[$i % $staff->count()]->getKey();

        $package = Plans::save($business, null, ['kind' => 'package', 'name' => 'নমুনা: ৫টা ফেসিয়াল', 'name_en' => 'Sample: 5 facials', 'price_paisa' => 400000, 'months' => 6, 'services' => [$id('ফেসিয়াল') => 5]], $by);
        $card = Plans::save($business, null, ['kind' => 'card', 'name' => 'নমুনা: সোনালি কার্ড', 'name_en' => 'Sample: gold card', 'price_paisa' => 100000, 'months' => 12, 'services_bp' => 1000, 'goods_bp' => 500], $by);

        $sold = Packages::sell($business, $package, $people[0], $pay(), $by)['package'];
        Cards::sell($business, $card, $people[1], $pay(), $by);

        Bills::create($business, $pay() + ['party_id' => (string) $people[0]->getKey(), 'services' => [['package_line_id' => (string) $sold->lines()->value('id'), 'staff_id' => $who(1)]]], $by);
        Bills::create($business, $pay() + ['party_id' => (string) $people[1]->getKey(), 'services' => [['service_id' => $id('হেয়ার স্পা'), 'staff_id' => $who(1)], ['service_id' => $id('ম্যানিকিউর'), 'staff_id' => $who(0)]]], $by);
        Bills::create($business, $pay() + ['customer_name' => 'নমুনা গ্রাহক', 'services' => [['service_id' => $id('ম্যানিকিউর'), 'staff_id' => $who(0)]]], $by);
    }
}
