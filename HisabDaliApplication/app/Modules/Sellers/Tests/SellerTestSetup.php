<?php

namespace App\Modules\Sellers\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\Sellers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\UploadedFile;

/** A business with the Seller Center (M15) on, and short ways to a verified seller. Added by hand (batch 10). */
trait SellerTestSetup
{
    /** @return array{user: User, business: Business} */
    private function seller(string $type = 'retail'): array
    {
        $owner = $this->signInOwner($type);
        BusinessModule::updateOrCreate(['business_id' => $owner['business']->getKey(), 'module' => 'M15'], ['enabled' => true]);
        ModuleSwitch::flush();
        $this->freshAccess();
        $this->openBusinessAs($owner['user'], $owner['business']);

        return $owner;
    }

    /** The owner again, after an admin acted in the same test. */
    private function backAs(array $owner): void
    {
        $this->actingAs($owner['user'], 'web')->withSession([CurrentBusiness::SESSION_KEY => $owner['business']->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($owner['user'], $owner['business']);
    }

    /** Different bytes for every paper, or the "same file" checks would find them. */
    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name.'.pdf', '%PDF-1.4 '.$name);
    }

    private function details(array $over = []): array
    {
        return array_replace(['seller_kind' => 'farmer', 'full_name' => 'রহিম উদ্দিন', 'nid' => '1234567890', 'mobile' => '+8801712345678', 'address' => 'গ্রাম কাশিমপুর, সাভার, ঢাকা'], $over);
    }

    /** @return array<string, UploadedFile> */
    private function papers(): array
    {
        return ['photo' => $this->pdf('photo'), 'nid_front' => $this->pdf('front'), 'nid_back' => $this->pdf('back')];
    }

    private function approveSeller(Business $business, User $user, User $admin, string $kind = 'farmer'): SellerProfile
    {
        Sellers::save($business, $this->details(['seller_kind' => $kind]), $this->papers(), (string) $user->getKey());
        $profile = Sellers::submit($business, true, (string) $user->getKey());

        return Sellers::decide($profile, 'approve', 'কাগজ ঠিক আছে', (string) $admin->getKey());
    }

    private function licence(Business $business, array $over = [], ?SellerLicence $renews = null): SellerLicence
    {
        $data = array_replace([
            'licence_type' => 'trade', 'trade_scale' => 'retail', 'outlet_id' => null, 'premises_name' => null,
            'number' => 'TRAD/DNCC/012345/2026', 'issuer' => 'ঢাকা উত্তর সিটি কর্পোরেশন',
            'issued_on' => now('Asia/Dhaka')->subMonth()->toDateString(), 'expires_on' => now('Asia/Dhaka')->addMonths(6)->toDateString(),
        ], $over);

        return Licences::save($business, null, $data, $this->pdf('licence-'.$data['number'].'-'.$data['expires_on']), $renews, null);
    }

    private function approvedLicence(Business $business, User $admin, array $over = []): SellerLicence
    {
        return Licences::decide($this->licence($business, $over), 'approve', 'কাগজের সাথে মিলেছে', (string) $admin->getKey());
    }
}
