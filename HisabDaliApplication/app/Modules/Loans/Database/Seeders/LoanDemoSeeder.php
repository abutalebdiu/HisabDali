<?php

namespace App\Modules\Loans\Database\Seeders;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockSettings;
use App\Models\Unit;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M13.05 on the demo farm (FarmDemoSeeder, "রহিম খামার"):
 *
 *  - a ৳30,000 loan from "গ্রাম উন্নয়ন সমিতি" taken three months ago into
 *    cash (1010), ৳300 kept back as a fee (5210), six monthly instalments of
 *    ৳5,500 from a month later, the first one paid (৳5,000 principal + ৳500
 *    charge);
 *  - a ৳10,000 দাদন from "বশির মহাজন" a month ago against 10 মণ of the
 *    farm's rice at ৳1,000 a মণ (when the farm has a rice item and মণ), due
 *    in three months;
 *  - ৳8,000 lent to "মতিন মিয়া" ten days ago, due in two months.
 *
 * Every amount is a voucher (LR, LP, LG) through Loans::create / record.
 * Guarded like LabourDemoSeeder: nothing happens without the loans and
 * vouchers tables, a farm with a land asset, or a cash account; it stops
 * when the farm already has loans, so it is safe to run again.
 */
class LoanDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('loans') || ! Schema::hasTable('vouchers') || ! Schema::hasTable('assets')) {
            return;
        }

        $business = self::farm();

        if ($business === null) {
            $this->command?->warn('LoanDemoSeeder: no active business with a land asset; no demo loans.');

            return;
        }

        if (Loan::withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $cash = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');

        if (! $cash) {
            $this->command?->warn('LoanDemoSeeder: the farm has no cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        $owner = User::query()->find($business->owner_id);
        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first();

        if (! $membership) {
            return;
        }

        CurrentBusiness::set($business, $membership);

        if ($owner) {
            Auth::setUser($owner);
        }

        try {
            DB::transaction(fn () => $this->seed($business, (string) $cash, $owner?->getKey()));
        } catch (\Throwable $e) {
            $this->command?->warn('LoanDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $business, string $cash, ?string $userId): void
    {
        $today = Carbon::now('Asia/Dhaka')->startOfDay();
        $kinds = Loans::availableKinds($business);

        // 1. Loan from the village society, with a monthly plan and one instalment paid.
        $started = $today->copy()->subMonths(3);
        $samity = $this->party('গ্রাম উন্নয়ন সমিতি', '01711000301', 'রামপুর');
        $loan = Loans::create($business, [
            'loan_kind' => 'borrowing',
            'party_id' => $samity->getKey(),
            'started_on' => $started->toDateString(),
            'amount_paisa' => 3000000,
            'fee_paisa' => 30000,
            'account_id' => $cash,
            'due_on' => $started->copy()->addMonths(6)->toDateString(),
            'interest_terms' => 'প্রতি কিস্তিতে ৫০০ টাকা সার্ভিস চার্জ',
            'charge_per_instalment_paisa' => 50000,
            'plan' => [
                'freq' => 'monthly',
                'instalment_paisa' => 550000,
                'first_due_on' => $started->copy()->addMonth()->toDateString(),
                'count' => 6,
                'remind_before_days' => 3,
            ],
        ], $userId);

        Loans::record($loan, 'back', [
            'voucher_date' => $started->copy()->addMonth()->toDateString(),
            'account_id' => $cash,
            'principal_paisa' => 500000,
            'interest_paisa' => 50000,
        ], $userId);

        // 2. দাদন from the trader against 10 মণ of rice (crop terms only when the farm has the item and the unit).
        if (in_array('dadan_taken', $kinds, true)) {
            $started = $today->copy()->subMonth();
            $trader = $this->party('বশির মহাজন', '01711000302', 'হাটখোলা');
            $crop = $this->cropTerms($business, 10, '1000');

            Loans::create($business, [
                'loan_kind' => 'dadan_taken',
                'party_id' => $trader->getKey(),
                'started_on' => $started->toDateString(),
                'amount_paisa' => 1000000,
                'account_id' => $cash,
                'due_on' => $started->copy()->addMonths(3)->toDateString(),
                'interest_terms' => 'ধান কাটার পর মণপ্রতি ১,০০০ টাকা দরে ধান দিয়ে শোধ',
                ...$crop,
            ], $userId);
        }

        // 3. Money lent to a neighbour.
        if (in_array('lending', $kinds, true)) {
            $started = $today->copy()->subDays(10);
            $matin = $this->party('মতিন মিয়া', '01711000303', 'রামপুর');

            Loans::create($business, [
                'loan_kind' => 'lending',
                'party_id' => $matin->getKey(),
                'started_on' => $started->toDateString(),
                'amount_paisa' => 800000,
                'account_id' => $cash,
                'due_on' => $today->copy()->addMonths(2)->toDateString(),
                'notes' => 'মেয়ের বিয়ের জন্য ধার; সুদ নেই।',
            ], $userId);
        }
    }

    private function party(string $name, string $mobile, string $village): Party
    {
        return Party::query()->where('name', $name)->first()
            ?? Party::query()->create(['name' => $name, 'mobile' => '+88'.$mobile, 'village' => $village]);
    }

    /** Item, quantity in the item's base unit, entered quantity, unit and rate, or [] when the farm has no rice item or মণ. */
    private function cropTerms(Business $business, int $maund, string $rate): array
    {
        $item = Item::query()->where('item_type', 'goods')->where('status', Item::ACTIVE)
            ->where(fn ($q) => $q->where('name', 'like', '%ধান%')->orWhere('name_en', 'ilike', '%rice%'))->orderBy('name')->first();
        $unitId = Unit::query()->where('key', StockSettings::cropDisplayUnit($business))->value('id');

        if (! $item || ! $unitId || ! ($factor = ItemUnits::factor($item, $business, (string) $unitId))) {
            return [];
        }

        $entered = $maund.'.000';

        return [
            'item_id' => $item->getKey(),
            'planned_qty' => Num::format(Num::toBase(Num::parse($entered, 3), $factor), 3),
            'planned_qty_entered' => $entered,
            'planned_unit_id' => (string) $unitId,
            'agreed_rate' => $rate,
        ];
    }

    /** The demo farm: "রহিম খামার", else the oldest active business with a land asset. */
    public static function farm(): ?Business
    {
        $withLand = Asset::withoutGlobalScope('business')->where('asset_type', 'land')->distinct()->pluck('business_id')->all();

        if ($withLand === []) {
            return null;
        }

        $query = Business::query()->whereIn('id', $withLand)->where('status', 'active');

        return (clone $query)->where('name', 'রহিম খামার')->orderBy('created_at')->first()
            ?? $query->orderBy('created_at')->first();
    }
}
