<?php

namespace App\Modules\Home\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * M52, M53 A home for the tests of its parts: call $this->setUpHome() (a
 * person's own book) or $this->setUpHome('family') in setUp(). It is
 * Thursday 24 December 2026, 11:00 in Dhaka; the owner is signed in; there
 * are ৳10,000 in cash and ৳50,000 in the bank since 1 November 2026. Names are
 * invented. Added by hand (batch 32).
 */
trait HomeSetup
{
    protected Business $home;

    protected User $homeOwner;

    protected string $homeUserId;

    protected function setUpHome(string $type = 'personal'): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->homeClock('2026-12-24 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->homeOwner, 'business' => $this->home] = $this->signInOwner($type);
        $this->home->forceFill(['name' => $type === 'family' ? 'নমুনা পরিবার' : 'নমুনা নিজের হিসাব'])->save();
        BusinessBooks::setUp($this->home);
        $this->homeUserId = (string) $this->homeOwner->getKey();
        Posting::post($this->home, '2026-11-01', ['1010' => ['debit' => 10000_00], '1020' => ['debit' => 50000_00], '3010' => ['credit' => 60000_00]], $this->home);
    }

    protected function homeClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** Id of an account of the home by its code: 1010 cash, 1020 bank, 1030 bKash, 1031 Nagad, 5130 groceries, 5170 medical care ... */
    protected function homeAccount(string $code): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->home->getKey())->where('code', $code)->value('id');
    }

    /** One expense or income, paid at once. */
    protected function homeEntry(string $type, string $head, int $paisa, string $day = '2026-12-24', string $money = '1010', ?string $words = null): Voucher
    {
        return CategoryVouchers::record($this->home, $type, ['voucher_date' => $day, 'notes' => $words, 'lines' => [['account_id' => $this->homeAccount($head), 'amount_paisa' => $paisa]],
            'payments' => [['account_id' => $this->homeAccount($money), 'amount_paisa' => $paisa]]], $this->homeUserId);
    }

    protected function homeParty(string $name = 'রফিক', ?string $mobile = '+8801711000901'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->home->getKey()])->save();

        return $party;
    }

    /** Debit less credit of an account of the books, in paisa. */
    protected function homeBooks(string $code): int
    {
        return (int) DB::table('ledger_lines')->where('business_id', $this->home->getKey())->where('account_id', $this->homeAccount($code))->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as s')->value('s');
    }
}
