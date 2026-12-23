<?php

namespace App\Modules\FreeMoney\Database\Seeders;

use App\Models\Business;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\FreeMoney\Support\Withdrawals;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local demo for M47.03, called by the demo seeder of the freelancer
 * (FreeProjects) before invoices are paid: "Upwork" and "Payoneer" with
 * some dollars, a fee, money that arrived and money on the way. Sums and
 * rates are invented and marked নমুনা. Safe to run again. Added by hand
 * (batch 29).
 */
final class FreeMoneyDemo
{
    public const WALLET = 'Upwork';

    public static function fill(Business $business): void
    {
        if (FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $user = (string) $business->owner_id;
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => (string) Str::uuid();
        $cash = SalesBook::cashAccountId($business);

        Rates::note($business, 'USD', $day(30), '121', 'নমুনা দর', $user);
        $upwork = WalletBook::open($business, ['form_key' => $key(), 'name' => self::WALLET, 'kind' => 'marketplace', 'currency' => 'USD', 'usual_fee_bp' => null, 'note' => 'নমুনা', 'opening' => 800_00, 'opening_rate' => '121', 'opening_day' => $day(30)], $user);
        $payoneer = WalletBook::open($business, ['form_key' => $key(), 'name' => 'Payoneer', 'kind' => 'payment', 'currency' => 'USD', 'note' => 'নমুনা'], $user);
        WalletBook::fee($upwork, ['form_key' => $key(), 'minor' => 12_00, 'day' => $day(20), 'words' => 'নমুনা: Connects'], $user);
        Withdrawals::send($upwork, ['form_key' => $key(), 'to_wallet_id' => (string) $payoneer->getKey(), 'minor' => 300_00, 'fee_minor' => 2_00, 'left_on' => $day(15), 'note' => 'নমুনা', 'arrived' => ['came_on' => $day(14)]], $user);
        Withdrawals::send($upwork, ['form_key' => $key(), 'account_id' => $cash, 'minor' => 200_00, 'left_on' => $day(10), 'note' => 'নমুনা', 'arrived' => ['came_on' => $day(8), 'got' => 24_300_00, 'fee' => 100_00]], $user);
        Withdrawals::send($payoneer, ['form_key' => $key(), 'account_id' => $cash, 'minor' => 100_00, 'left_on' => $day(1), 'note' => 'নমুনা'], $user);
    }
}
