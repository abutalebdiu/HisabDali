<?php

namespace App\Modules\MosqueDonations\Tests;

use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\Funds\Models\Fund;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Str;

/** M48.02 A mosque with a donor and a member; money comes into cash. Added by hand (batch 30). */
trait DonationSetup
{
    use MosqueSetup;

    protected string $cash;

    protected Party $donor;

    protected Party $member;

    protected function setUpDonations(): void
    {
        $this->setUpMosque();
        $this->cash = (string) array_key_first(Donations::accounts($this->mosque));
        $this->donor = People::add($this->mosque, People::DONOR, ['name' => 'শফিকুর রহমান', 'mobile' => '+8801711000921', 'village' => 'ঢাকা'], $this->mosqueUserId);
        $this->member = People::add($this->mosque, People::MEMBER, ['name' => 'আব্দুল করিম', 'mobile' => '+8801711000901', 'village' => 'উত্তর পাড়া'], $this->mosqueUserId);
    }

    /** @param array<string, mixed> $more */
    protected function gift(int $taka, string $kind = 'gift', ?Party $who = null, array $more = []): MosqueDonation
    {
        return Donations::take($this->mosque, $more + ['who' => 'known', 'party_id' => (string) ($who ?? $this->donor)->getKey(), 'kind' => $kind, 'paisa' => $taka * 100, 'account_id' => $this->cash, 'fund_id' => Donations::AUTO, 'day' => '2026-12-23'], $this->mosqueUserId);
    }

    protected function fundOf(string $kind, string $name): Fund
    {
        $fund = new Fund;
        $fund->forceFill(['business_id' => $this->mosque->getKey(), 'name' => $name, 'kind' => $kind])->save();

        return $fund;
    }

    /** What the web form sends. @param array<string, mixed> $more @return array<string, mixed> */
    protected function form(array $more = []): array
    {
        return $more + ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'kind' => 'gift', 'amount' => '৫০০', 'account_id' => $this->cash, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()];
    }
}
