<?php

namespace App\Modules\Mess\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessPeople\Support\Managers;
use App\Modules\MessPeople\Support\Members;
use App\Modules\MessPeople\Support\Rooms;
use App\Modules\MessPeople\Support\Stays;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M54: "নমুনা মেস" of রহিম উদ্দিন: two rooms, five members
 * since the first day of last month, meals, bazar and money (made by the other
 * parts of the mess) and a manager who took over today. Every name and sum is
 * invented and marked নমুনা. Nobody gets a login or a message. Safe to run
 * again. Added by hand (batch 33).
 */
class MessDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা মেস';

    /** What the other parts of the mess fill in, in this order: fill(Business, User $owner, list<MessMember>). */
    private const PARTS = [\App\Modules\MessMeals\Database\Seeders\MessMealsDemo::class, \App\Modules\MessMoney\Database\Seeders\MessMoneyDemo::class];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => Mess::TYPE, 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);
        Access::flush();

        try {
            Members::query($business)->exists() || $this->fill($business, $owner);
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
            Access::flush();
        }
    }

    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function fill(Business $business, User $owner): void
    {
        $by = (string) $owner->getKey();
        $from = CarbonImmutable::parse(Mess::thisMonth().'-01')->subMonth()->toDateString();
        Rooms::add($business, ['name' => 'রুম ১', 'floor' => '২য় তলা'], 3, 2500_00, $by);
        Rooms::add($business, ['name' => 'রুম ২', 'floor' => '২য় তলা'], 3, 3000_00, $by);
        $seats = array_keys(Stays::freeSeats($business));

        /** @var list<MessMember> $members */
        $members = [];

        foreach (['নমুনা রফিক', 'নমুনা করিম', 'নমুনা সোহেল', 'নমুনা তুহিন', 'নমুনা হাসান'] as $i => $name) {
            $members[] = Members::join($business, $owner, ['name' => $name, 'joined_on' => $from, 'seat_id' => $seats[$i], 'eats' => true, 'usual' => ['breakfast' => $i % 2 === 0 ? 100 : 0, 'lunch' => 100, 'dinner' => 100], 'form_key' => (string) Str::uuid()]);
        }

        foreach (self::PARTS as $part) {
            class_exists($part) && $part::fill($business, $owner, $members);
        }

        Managers::handOver($business, $owner, $members[1], [], false, 'নমুনা: হিসাব বুঝিয়ে দেওয়া হলো।', (string) Str::uuid());
    }
}
