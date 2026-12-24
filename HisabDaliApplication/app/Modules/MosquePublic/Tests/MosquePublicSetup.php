<?php

namespace App\Modules\MosquePublic\Tests;

use App\Models\Account;
use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosquePublic\Models\MosquePublicAccount;
use App\Modules\MosquePublic\Support\PublicAccounts;
use App\Modules\MosquePublic\Support\PublicPage;
use App\Modules\Parties\Models\Party;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Support\Access\CurrentBusiness;

/**
 * M48.06 The mosque of MosqueSetup with a committee, three donors and the
 * books of November 2026: ৳5,000 of রফিক (agreed to be named), ৳3,000 of সালাম
 * (not agreed), ৳700 without a name, ৳2,300 of the box, ৳4,000 for power.
 * Added by hand (batch 30).
 */
trait MosquePublicSetup
{
    use MosqueSetup;

    protected Party $agreed;

    protected Party $silent;

    protected function setUpPublic(): void
    {
        $this->setUpMosque();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->mosque->id, 'module' => 'M35'], ['enabled' => true]);
        $this->agreed = People::add($this->mosque, People::DONOR, ['name' => 'রফিক মিয়া', 'mobile' => '+8801711223344', 'village' => 'গোপন পাড়া', 'address' => 'গোপন সড়ক ৭', 'show_name' => true], $this->mosqueUserId);
        $this->silent = People::add($this->mosque, People::DONOR, ['name' => 'সালাম শেখ', 'mobile' => '+8801811223355'], $this->mosqueUserId);
        $committee = Committees::save($this->mosque, null, ['name' => 'পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => '2026-01-01'], $this->mosqueUserId);

        SystemAccounts::ensure($this->mosque, '5979');

        foreach (['president' => 'হাজী মালেক', 'treasurer' => 'নুরুল হক'] as $post => $name) {
            Seats::add($committee, ['name' => $name, 'post' => $post], $this->mosqueUserId);
        }

        $this->give(500000, ['who' => 'known', 'party_id' => (string) $this->agreed->id]);
        $this->give(300000, ['who' => 'known', 'party_id' => (string) $this->silent->id]);
        $this->give(70000, ['who' => 'nameless']);
        Donations::box($this->mosque, ['box' => 'বড় বাক্স', 'paisa' => 230000, 'counted_by' => ['ক', 'খ'], 'account_id' => $this->account('1010'), 'day' => '2026-11-06'], $this->mosqueUserId);
        $this->spend(400000);
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->mosque->id)->where('code', $code)->valueOrFail('id');
    }

    /** @param array<string, mixed> $who */
    protected function give(int $paisa, array $who, string $day = '2026-11-10'): MosqueDonation
    {
        return Donations::take($this->mosque, $who + ['kind' => MosqueDonation::GIFT, 'paisa' => $paisa, 'account_id' => $this->account('1010'), 'day' => $day], $this->mosqueUserId);
    }

    protected function spend(int $paisa, string $day = '2026-11-20', string $code = '5979'): Voucher
    {
        return CategoryVouchers::record($this->mosque, 'expense', ['voucher_date' => $day, 'lines' => [['account_id' => $this->account($code), 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $paisa]]], $this->mosqueUserId);
    }

    /** @param array<string, mixed> $data */
    protected function draft(array $data = [], string $ym = '2026-11'): MosquePublicAccount
    {
        return PublicAccounts::prepare($this->mosque, $ym, $data, $this->mosqueUserId)->refresh();
    }

    /** @param array<string, mixed> $data */
    protected function publish(MosquePublicAccount $draft, array $data = []): MosquePublicAccount
    {
        return PublicAccounts::approve($draft, $data + ['decided_on' => '2026-12-04', 'posts' => ['president', 'treasurer'], 'seen' => PublicAccounts::seal($draft), 'self' => true], $this->mosqueUserId)->refresh();
    }

    /** The code of the mosque, with the accounts switched on. */
    protected function code(bool $accounts = true): QrCode
    {
        $code = PublicPage::current($this->mosque) ?? QrCodes::make($this->mosque, $this->mosque, $this->mosqueUserId);

        return QrCodes::show($code, ['area' => true, 'mosque_accounts' => $accounts])->refresh();
    }

    /** A page as a stranger sees it: signed out, no business open. */
    protected function asStranger(string $url)
    {
        auth()->guard('web')->logout();
        CurrentBusiness::clear();
        $this->flushSession();

        return $this->get($url);
    }
}
