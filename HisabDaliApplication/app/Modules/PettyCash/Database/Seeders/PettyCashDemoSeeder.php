<?php

namespace App\Modules\PettyCash\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\PettyCash\Support\PettyBoxes;
use App\Modules\PettyCash\Support\StaffCash;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M13.17 on the demo shop "রহিম ট্রেডার্স" (SRS AC-M13.17-01):
 *
 *  - box "খুচরা খরচের ক্যাশ", fixed amount ৳5,000, kept by the owner,
 *    alert below ৳1,000, topped up from cash (1010) ten days ago;
 *  - "সুমন" (worker) got ৳2,000 from the box six days ago for shopping,
 *    and settled four days ago: ৳800 carriage, ৳350 tea, ৳300 bags
 *    (৳1,450 of costs) and ৳550 back into the box, so 1130 for সুমন is ৳0;
 *  - "কামাল" (worker) got ৳1,000 two days ago, still open.
 *
 * Added by hand. Guarded: nothing happens without the tables, the shop,
 * its owner or a cash account, and it stops when the shop already has a
 * petty cash box, so it is safe to run again. Each step that fails (for
 * example cash below ৳5,000) is skipped with a warning.
 */
class PettyCashDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('petty_cash_settings') || ! Schema::hasTable('vouchers')) {
            return;
        }

        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();
        $owner = $shop ? User::query()->find($shop->owner_id) : null;

        if (! $shop || $shop->status !== 'active' || ! $owner) {
            $this->command?->warn('PettyCashDemoSeeder: রহিম ট্রেডার্স or its owner is missing or not active; no demo petty cash.');

            return;
        }

        if (PettyCashBox::withoutGlobalScope('business')->where('business_id', $shop->getKey())->exists()) {
            return;
        }

        $membership = Membership::withoutGlobalScopes()->where('business_id', $shop->getKey())->where('user_id', $owner->getKey())->first();
        $cash = Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');

        if (! $membership || ! $cash) {
            $this->command?->warn('PettyCashDemoSeeder: no owner membership or cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        CurrentBusiness::set($shop, $membership);
        Auth::setUser($owner);

        try {
            $this->seed($shop, $membership, (string) $cash, (string) $owner->getKey());
        } catch (\Throwable $e) {
            $this->command?->warn('PettyCashDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $shop, Membership $owner, string $cash, string $userId): void
    {
        $day = fn (int $ago) => Carbon::now('Asia/Dhaka')->subDays($ago)->toDateString();

        $box = PettyBoxes::create($shop, [
            'name' => 'খুচরা খরচের ক্যাশ', 'custodian_member_id' => (string) $owner->getKey(),
            'float_paisa' => 500000, 'low_alert_paisa' => 100000,
        ], $userId);

        $this->step('top-up', fn () => PettyBoxes::topUp($box->load('account'), [
            'from_account_id' => $cash, 'amount_paisa' => 500000, 'date' => $day(10), 'note' => 'সপ্তাহের খুচরা খরচ',
        ], $userId));

        $suman = $this->worker('সুমন', '01711000501');
        $kamal = $this->worker('কামাল', '01711000502');

        $advance = $this->step('advance to সুমন', fn () => StaffCash::advance($shop, [
            'party_id' => (string) $suman->getKey(), 'amount_paisa' => 200000, 'from_account_id' => (string) $box->account_id,
            'given_on' => $day(6), 'purpose' => 'পাইকারি বাজার থেকে মাল আনা',
        ], $userId));

        if ($advance) {
            $this->step('settlement of সুমন', fn () => StaffCash::settle($advance, [
                'lines' => [
                    ['account_id' => $this->heading($shop, '5120'), 'amount_paisa' => 80000, 'note' => 'ভ্যান ভাড়া'],
                    ['account_id' => $this->heading($shop, '5170'), 'amount_paisa' => 35000, 'note' => 'চা-নাস্তা'],
                    ['account_id' => $this->heading($shop, '5130'), 'amount_paisa' => 30000, 'note' => 'পলিথিন ব্যাগ'],
                ],
                'returned_paisa' => 55000, 'extra_paisa' => 0, 'return_account_id' => (string) $box->account_id,
                'settled_on' => $day(4), 'full' => true,
            ], $userId));
        }

        $this->step('advance to কামাল', fn () => StaffCash::advance($shop, [
            'party_id' => (string) $kamal->getKey(), 'amount_paisa' => 100000, 'from_account_id' => (string) $box->account_id,
            'given_on' => $day(2), 'purpose' => 'দোকানের ছোটখাটো মেরামত',
        ], $userId));

        PettyBoxes::checkAlert($box->refresh());
    }

    private function step(string $what, \Closure $do): mixed
    {
        try {
            return $do();
        } catch (\Throwable $e) {
            $this->command?->warn("PettyCashDemoSeeder: {$what} skipped, ".$e->getMessage());

            return null;
        }
    }

    private function worker(string $name, string $mobile): Party
    {
        $party = Party::query()->where('name', $name)->first()
            ?? Party::query()->create(['name' => $name, 'mobile' => '+88'.$mobile]);
        $party->roles()->firstOrCreate(['role_key' => 'worker']);

        return $party;
    }

    private function heading(Business $shop, string $code): string
    {
        return (string) (Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', $code)->value('id')
            ?? Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '5290')->value('id'));
    }
}
