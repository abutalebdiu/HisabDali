<?php

namespace App\Modules\GarageBills\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Support\OutsideParts;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageJobs\Support\Works;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\GarageMechanics\Support\Rules;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M84: "নমুনা গ্যারেজ" of রহিম উদ্দিন: six vehicles, parts in
 * the stock, two mechanics with a commission, eight job cards in different
 * steps: three handed back (one with a part from outside that is owed, one
 * with a warranty and the next service by km), one ready, one with an advance
 * that is late, one that waits for a part, one for the customer's yes, one of
 * today. Every name, number, price and percent is invented, none is a
 * proposal. Safe to run again. Added by hand (batch 47).
 */
class GarageDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা গ্যারেজ';

    private const OWNER = '+8801711000001';

    /** name => bought for, sold at, how many */
    private const PARTS = ['ইঞ্জিন অয়েল ১ লিটার (নমুনা)' => ['420', '520', '30'], 'ব্রেক শু (নমুনা)' => ['180', '260', '20'], 'এয়ার ফিল্টার (নমুনা)' => ['150', '220', '12'], 'স্পার্ক প্লাগ (নমুনা)' => ['90', '150', '25']];

    /** number, kind, model, owner, mobile */
    private const VEHICLES = [
        'bike' => ['ঢাকা মেট্রো-ল ৯৯-০০০১', 'motorcycle', 'নমুনা ১২৫', 'হাসান আলী (নমুনা)', '+8801911000841'], 'car' => ['ঢাকা মেট্রো-গ ৯৯-০০০২', 'car', 'নমুনা সেডান', 'মিতু রানী (নমুনা)', '+8801911000842'], 'truck' => ['ঢাকা মেট্রো-ট ৯৯-০০০৩', 'truck', 'নমুনা ৫ টন', 'সেলিম মিয়া (নমুনা)', '+8801911000843'],
        'cng' => ['ঢাকা থ ৯৯-০০০৪', 'cng', 'নমুনা থ্রি হুইলার', 'রহিমা খাতুন (নমুনা)', '+8801911000844'], 'micro' => ['ঢাকা মেট্রো-চ ৯৯-০০০৫', 'micro', 'নমুনা ১১ সিট', 'কামরুল হাসান (নমুনা)', '+8801911000845'], 'pickup' => [null, 'pickup', 'নমুনা ১ টন', 'জাহিদ মিয়া (নমুনা)', '+8801911000846'],
    ];

    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', self::OWNER)->select('id'))->first();
    }

    public function run(): void
    {
        $owner = User::query()->where('mobile', self::OWNER)->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'garage', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা বাজার']);

        foreach (['M84', 'M09', 'M12'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Vouchers of an earlier run stand even when the tables of the garage were rolled back: then nothing is written.
            $there = GarageJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(function () use ($business, $owner) {
                BusinessBooks::setUp($business);
                self::fill($business, (string) $owner->getKey());
            });
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private static function fill(Business $b, string $by): void
    {
        $parts = self::on(25, fn () => self::parts());
        [$karim, $jasim] = self::on(24, fn () => self::people($b, $by));
        $mine = [];

        $open = function (string $which, string $problem, ?int $km, array $lines, ?string $who = null, array $more = []) use ($b, $by, $parts, &$mine): GarageJob {
            [$number, $kind, $model, $name, $mobile] = self::VEHICLES[$which];
            $vehicle = isset($mine[$which]) ? ['vehicle_id' => $mine[$which]] : ['reg_no' => $number, 'name' => $number === null ? 'নীল পিকআপ (নমুনা)' : null, 'kind' => $kind, 'model' => $model, 'owner_name' => $name, 'mobile' => $mobile];
            $job = Jobs::open($b, $vehicle + $more + ['km' => $km, 'problems' => [$problem], 'form_key' => (string) Str::uuid()], $by);
            $mine[$which] = (string) $job->vehicle_id;
            $who === null || Hands::lead($b, (string) $job->getKey(), $who, $by);

            foreach ($lines as [$kind, $what, $qty, $taka]) {
                Lines::add($job, ['kind' => $kind, 'qty' => $qty] + ($kind === GarageJobLine::PART ? ['item_id' => $parts[$what]] : ['name' => $what, 'price_paisa' => $taka === null ? null : $taka * 100]), $by);
            }

            return $job->refresh();
        };
        $yes = fn (GarageJob $job, string $how = 'here') => Consents::give($job, ['how' => $how, 'start' => true], $by);
        $ready = function (GarageJob $job) use ($by): void {
            $job->refresh();
            Lines::of($job)->each(fn (GarageJobLine $l) => Lines::done($l, true, $by));
            Steps::step($job, $job->step, $by);
        };
        $bill = fn (GarageJob $job, array $data) => JobMoney::bill($job->refresh(), $data + ['form_key' => (string) Str::uuid()], $by);

        // Handed back and paid, with a warranty and the next oil change.
        self::on(20, function () use ($open, $yes, $ready, $bill, $karim) {
            $job = $open('bike', 'ব্রেক কম ধরে, তেল বদলাতে হবে', 14200, [['labour', 'সার্ভিসিং ও ব্রেক ঠিক করা', '1', 450], ['part', 'ইঞ্জিন অয়েল ১ লিটার (নমুনা)', '1', null], ['part', 'ব্রেক শু (নমুনা)', '2', null]], $karim);
            $yes($job);
            $ready($job);
            $bill($job, ['amount' => '1490', 'deliver' => true, 'warranty' => ['all' => ['days' => 30, 'covers' => 'labour']], 'reminder' => ['rows' => [['work' => 'ইঞ্জিন অয়েল (নমুনা)', 'km' => 2000]]]]);
        });
        // A part from outside that is owed to the shop, and a bill that is partly owed.
        self::on(12, function () use ($b, $by, $open, $yes, $ready, $bill, $jasim) {
            $job = $open('car', 'এসি ঠান্ডা করে না', 61800, [['labour', 'এসি ঠিক করা', '1', 1500], ['part', 'এয়ার ফিল্টার (নমুনা)', '1', null]], $jasim);
            OutsideParts::buy($b, ['form_key' => (string) Str::uuid(), 'owed' => true, 'shop_name' => 'নমুনা অটো পার্টস', 'rows' => [['job_id' => (string) $job->getKey(), 'name' => 'এসির বেল্ট (নমুনা)', 'qty' => '1', 'cost_paisa' => 65000, 'price_paisa' => 90000]]], $by);
            $yes($job, 'phone');
            $ready($job);
            $bill($job, ['amount' => '1500', 'deliver' => true, 'discount_type' => 'amount', 'discount_value' => '120']);
        });
        // The motorcycle again: a second reading of its meter.
        self::on(5, function () use ($open, $yes, $ready, $bill, $karim) {
            $job = $open('bike', 'স্টার্ট নিতে দেরি হয়', 14950, [['labour', 'ইঞ্জিন টিউনিং', '1', 300], ['part', 'স্পার্ক প্লাগ (নমুনা)', '1', null]], $karim);
            $yes($job);
            $ready($job);
            $bill($job, ['amount' => '450', 'deliver' => true]);
        });
        // A long job with an advance, its day is over.
        self::on(9, function () use ($by, $open, $yes, $jasim) {
            $job = $open('truck', 'গিয়ার আটকে যায়', 188400, [['labour', 'গিয়ারবক্স খুলে ঠিক করা', '1', 8000], ['outside', 'গিয়ারের বিয়ারিং (নমুনা)', '2', 1800]], $jasim, ['promised_on' => Carbon::now('Asia/Dhaka')->addDays(7)->toDateString()]);
            $yes($job, 'paper');
            JobMoney::take($job, ['form_key' => (string) Str::uuid(), 'amount' => '5000'], $by);
        });
        // Ready, no bill yet.
        self::on(2, function () use ($open, $yes, $ready, $karim) {
            $job = $open('cng', 'হেডলাইট জ্বলে না', 45210, [['labour', 'ওয়্যারিং ঠিক করা', '1', 350], ['own', 'হেডলাইটের বাল্ব (গ্রাহক এনেছেন)', '1', null]], $karim);
            $yes($job);
            $ready($job);
        });
        // The work stands still until a part comes.
        self::on(3, function () use ($by, $open, $yes, $jasim) {
            $job = $open('micro', 'চাকা থেকে শব্দ আসে', 97300, [['labour', 'হুইল বিয়ারিং বদল', '1', 1200], ['outside', 'হুইল বিয়ারিং (নমুনা)', '1', null]], $jasim);
            $yes($job);
            Steps::waitForParts($job->refresh(), 'হুইল বিয়ারিং, বাজারে খোঁজা হচ্ছে (নমুনা)', $by);
        });
        // The customer has not said yes; and one of this morning.
        self::on(1, function () use ($by, $open) {
            $job = $open('car', 'গাড়ি ডানে টানে', 62100, [['labour', 'চাকার এলাইনমেন্ট', '1', 800]]);

            for ($i = 0; $i < 2 && in_array($job->step, [GarageJob::TAKEN, GarageJob::LOOKING], true); $i++) {
                Steps::step($job, $job->step, $by);
            }
        });
        $open('pickup', 'ব্রেক চাপলে শব্দ হয়', 23000, []);

        // More of warranties and reminders, when M84.05 brings a demo of its own.
        $more = 'App\\Modules\\GarageReminders\\Database\\Seeders\\GarageReminderDemo';
        class_exists($more) && $more::fill($b, $by);
    }

    /** @return array<string, string> name => id */
    private static function parts(): array
    {
        [$category, $unit] = [ProductCategory::query()->where('key', 'other')->value('id'), (string) Unit::query()->where('key', 'piece')->value('id')];

        return collect(self::PARTS)->map(fn (array $p, string $name) => (string) ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => $category, 'base_unit_id' => $unit, 'track_stock' => true, 'buy_price' => $p[0], 'sell_price' => $p[1], 'opening_qty' => $p[2], 'opening_rate' => $p[0]])->getKey())->all();
    }

    /** Usual work, two mechanics (one takes work by the job) and an invented commission. @return array{0: string, 1: string} */
    private static function people(Business $b, string $by): array
    {
        foreach (['সার্ভিসিং ও ব্রেক ঠিক করা' => 45000, 'ইঞ্জিন টিউনিং' => 30000, 'চাকার এলাইনমেন্ট' => null] as $name => $paisa) {
            Works::save($b, null, ['name' => $name, 'price_paisa' => $paisa]);
        }

        $save = fn (string $name, string $kind) => (string) Mechanics::save($b, null, ['name' => $name, 'kind' => $kind, 'who' => '', 'is_active' => true], $by)->getKey();
        $people = [$save('করিম (নমুনা)', GarageMechanic::STAFF), $save('জসিম ওস্তাদ (নমুনা)', GarageMechanic::CONTRACT)];
        Rules::add($b, ['basis' => 'percent', 'percent' => '12.5', 'starts_on' => Carbon::now('Asia/Dhaka')->toDateString()], $by);

        return $people;
    }

    /** Everything on its own day, as a person would have done it. */
    private static function on(int $back, Closure $do): mixed
    {
        $was = Carbon::getTestNow();
        Carbon::setTestNow(Carbon::now()->subDays($back)->setTimezone('Asia/Dhaka')->setTime(13, 30)->utc());

        try {
            return $do();
        } finally {
            Carbon::setTestNow($was);
        }
    }
}
