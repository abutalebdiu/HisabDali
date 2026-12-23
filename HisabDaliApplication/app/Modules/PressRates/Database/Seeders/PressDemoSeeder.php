<?php

namespace App\Modules\PressRates\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\PressDeliveries\Support\Deliveries;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressOutside\Database\Seeders\PressOutsideDemo;
use App\Modules\PressProofs\Models\PressProof;
use App\Modules\PressProofs\Support\Proofs;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\PressSteps\Support\JobSteps;
use App\Modules\PressSteps\Support\Steps;
use App\Modules\PressStock\Database\Seeders\PressStockDemo;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M46: "রঙিন প্রেস", a printing press of রহিম উদ্দিন with
 * rates, an estimate and a few jobs. People, mobiles and every rate are
 * invented and marked নমুনা: no figure of the market. Safe to run again.
 * Added by hand (batch 28).
 */
class PressDemoSeeder extends Seeder
{
    public const BUSINESS = 'রঙিন প্রেস';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        // Migrations before this in the same run may have read the steps while there were none.
        StatusFlow::flush();
        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'printing', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            PressPaper::query()->exists() || $this->rates($business);
            PressEstimate::query()->exists() || PressJob::query()->exists() || $this->work($business->fresh(), (string) $owner->getKey());
            // Batch 29: paper and ink (M46.04), work done outside (M46.05).
            PressStockDemo::fill($business->fresh());
            PressOutsideDemo::fill($business->fresh());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo business, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function rates(Business $business): void
    {
        Rates::save($business, 'papers', null, ['name' => 'নমুনা: অফসেট', 'gsm' => 80, 'width' => '23', 'height' => '36', 'price_per' => 'ream', 'price_paisa' => 200000]);
        Rates::save($business, 'papers', null, ['name' => 'নমুনা: আর্ট কার্ড', 'gsm' => 300, 'width' => '22', 'height' => '28', 'price_per' => 'sheet', 'price_paisa' => 2000]);
        // One rate is left empty on purpose: the estimate asks for it.
        Rates::save($business, 'papers', null, ['name' => 'নমুনা: স্টিকার পেপার', 'gsm' => 80, 'width' => '20', 'height' => '30', 'price_per' => 'sheet']);
        Rates::save($business, 'machines', null, ['name' => 'নমুনা: দুই কালার অফসেট', 'max_width' => '18', 'max_height' => '23', 'colours' => 2, 'plate_paisa' => 20000, 'run_paisa' => 30000, 'ink_paisa' => 5000, 'setup_sheets' => 50, 'waste_bp' => 400]);
        Rates::save($business, 'finishes', null, ['name' => 'নমুনা: লেমিনেশন', 'basis' => 'sqin', 'price_paisa' => 1000]);
        Rates::save($business, 'finishes', null, ['name' => 'নমুনা: কাটিং', 'basis' => 'job', 'price_paisa' => 15000]);
        Rates::save($business, 'finishes', null, ['name' => 'নমুনা: নম্বর বসানো', 'basis' => 'thousand', 'price_paisa' => 6000]);
        PressSettings::save($business, ['profit_bp' => 2500, 'labour_job_paisa' => 30000, 'labour_hour_paisa' => 10000]);
    }

    private function work(Business $business, string $by): void
    {
        $id = fn (string $list, string $name) => (string) Rates::of($business, $list)->firstWhere('name', $name)->getKey();
        $day = fn (int $n) => CarbonImmutable::parse(PressSettings::today())->addDays($n)->toDateString();
        $part = fn (string $paper, int $front, int $back) => ['main' => ['paper_id' => $id('papers', $paper), 'machine_id' => $id('machines', 'নমুনা: দুই কালার অফসেট'), 'front' => $front, 'back' => $back, 'own_paper' => false]];
        $school = ['customer_name' => 'নমুনা: শাপলা কিন্ডারগার্টেন', 'mobile' => '+8801911000741'];

        $leaflet = Estimates::save($business, null, ['kind' => 'leaflet', 'name' => 'নমুনা: ভর্তি লিফলেট', 'unit' => 'in', 'width' => '8.5', 'height' => '11', 'gap' => '0.125', 'quantities' => [1000, 2000, 5000], 'parts' => $part('নমুনা: অফসেট', 4, 4), 'finishes' => [['id' => $id('finishes', 'নমুনা: কাটিং'), 'times' => 1]], 'design_paisa' => 50000], $school + ['form_key' => (string) Str::uuid(), 'notes' => 'নমুনা তথ্য'], $by, true);
        $card = Estimates::save($business, null, ['kind' => 'card', 'name' => 'নমুনা: ভিজিটিং কার্ড', 'unit' => 'in', 'width' => '3.5', 'height' => '2', 'gap' => '0.125', 'quantities' => [1000], 'parts' => $part('নমুনা: আর্ট কার্ড', 4, 0), 'finishes' => [['id' => $id('finishes', 'নমুনা: লেমিনেশন'), 'times' => 1]]], ['customer_name' => 'নমুনা: কামরুল হাসান', 'mobile' => '+8801911000742', 'form_key' => (string) Str::uuid()], $by, true);

        $make = fn (array $data) => Jobs::create($business, $data + ['form_key' => (string) Str::uuid(), 'notes' => 'নমুনা তথ্য'], $by);
        $from = fn (PressEstimate $e, int $option) => array_diff_key(Jobs::start($business, (string) $e->getKey(), $option, null, 1, null), ['number' => 1, 'notes' => 1]);
        $make($from($leaflet, 1) + ['due_on' => $day(2)]);
        Jobs::move($make(['urgent' => true, 'due_time' => '18:00', 'proof_on' => $day(0), 'proof_by' => 'কামরুল হাসান'] + $from($card, 0) + ['due_on' => $day(0)]), PressJob::ACTIVE);
        $memo = $make(['customer_name' => 'নমুনা: মায়ের দোয়া স্টোর', 'mobile' => '+8801911000743', 'name' => 'নমুনা: ক্যাশ মেমো', 'kind' => 'memo', 'quantity' => 50, 'size' => '৫.৫ × ৮.৫ ইঞ্চি', 'paper' => 'অফসেট ৮০ জিএসএম', 'colours' => '১+০', 'finishing' => 'নম্বর বসানো, বাঁধাই', 'price_paisa' => 450000, 'due_on' => $day(1)]);
        Jobs::move($memo, PressJob::READY);
        $this->flow($business, $by);
    }

    /** Batch 29 (M46.03): the usual steps, a job in the middle of them, a proof that waits and a part that went out. */
    private function flow(Business $business, string $by): void
    {
        Steps::takeUsual($business);
        $day = fn (int $n) => CarbonImmutable::parse(PressSettings::today())->addDays($n)->toDateString();
        $job = fn (array $data) => Jobs::create($business, $data + ['form_key' => (string) Str::uuid(), 'notes' => 'নমুনা তথ্য', 'customer_name' => 'নমুনা: আল আমিন ট্রেডার্স', 'size' => '৮.৫ × ১১ ইঞ্চি', 'paper' => 'অফসেট ৮০ জিএসএম'], $by);
        $proof = fn (PressJob $of) => Proofs::give($of, ['form_key' => (string) Str::uuid(), 'shown_on' => $day(0), 'way' => 'whatsapp', 'what' => 'নমুনা: ১ম সংস্করণ'], $by);

        $pad = $job(['name' => 'নমুনা: প্যাড', 'kind' => 'memo', 'quantity' => 20, 'due_on' => $day(4)]);
        JobSteps::begin($pad);
        JobSteps::done($pad, (string) JobSteps::current(JobSteps::of($pad))->getKey(), $by);
        $proof($pad);

        $poster = $job(['name' => 'নমুনা: পোস্টার', 'kind' => 'poster', 'quantity' => 2000, 'due_on' => $day(3)]);
        Proofs::answer($proof($poster), PressProof::AGREED, ['answered_on' => $day(0), 'answer_by' => 'নমুনা: আল আমিন'], $by);
        JobSteps::begin($poster);

        for ($i = 0; $i < 3; $i++) {
            JobSteps::done($poster, (string) JobSteps::current(JobSteps::of($poster))->getKey(), $by);
        }

        Deliveries::make($business, $poster, ['form_key' => (string) Str::uuid(), 'given_on' => $day(0), 'pieces' => 500, 'packets' => 1, 'way' => 'customer', 'taken_by' => 'নমুনা: আল আমিন', 'note' => 'নমুনা তথ্য'], $by, false);
    }
}
