<?php

namespace App\Modules\Vouchers\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Vouchers\Support\InterBusiness;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Local demo vouchers (M13.08, M13.09) for "রহিম ট্রেডার্স"
 * (PortalDemoSeeder, books from LedgerDemoSeeder): two transfers between
 * cash and bKash (one with a cash-out charge), the owner putting money in
 * and taking some out, and money sent to the owner's farm "রহিম খামার"
 * (FarmDemoSeeder) as an inter-business pair.
 *
 * Every voucher goes through the engine (Vouchers::create /
 * InterBusiness::send, origin system). Run after LedgerDemoSeeder and
 * FarmDemoSeeder. Safe to run again: each voucher has a fixed client_uuid
 * (a replay returns the first one); the inter-business pair is skipped
 * when a voucher with its note already exists.
 */
class VoucherDemoSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if (! $shop || $shop->status !== 'active' || ! $owner) {
            $this->command?->warn('VoucherDemoSeeder: রহিম ট্রেডার্স or its owner is missing or not active; no demo vouchers.');

            return;
        }

        $membership = Membership::withoutGlobalScopes()->where('business_id', $shop->getKey())->where('user_id', $owner->getKey())->first();
        if ($membership) {
            CurrentBusiness::set($shop, $membership);
        }

        $today = Carbon::parse(LedgerReport::today());
        $day = fn (int $ago) => $today->copy()->subDays($ago)->toDateString();
        $tk = fn (int|float $taka) => (int) round($taka * 100);
        $id = fn (string $code) => Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', $code)->value('id');

        $cash = $id('1010');
        $wallet = $id('1030') ?? $id('1020');
        $charges = $id((string) VoucherSettings::account('charges'));

        if (! $cash || ! $wallet) {
            $this->command?->warn('VoucherDemoSeeder: cash or bKash account missing; no demo vouchers.');

            return;
        }

        $vouchers = [
            ['om-in-1', 'owner_money', 11, ['meta' => ['direction' => 'in'], 'notes' => 'মালিক দোকানে টাকা দিলেন'], [
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $cash, 'amount_paisa' => $tk(10000)],
            ]],
            ['tr-1', 'account_transfer', 8, ['notes' => 'ক্যাশ থেকে বিকাশে'], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $wallet, 'amount_paisa' => $tk(5000)],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $cash, 'amount_paisa' => $tk(5000)],
            ]],
            ['tr-2', 'account_transfer', 5, ['notes' => 'বিকাশ থেকে ক্যাশ আউট'], array_values(array_filter([
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $cash, 'amount_paisa' => $tk(2000)],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $wallet, 'amount_paisa' => $tk(2000)],
                $charges ? ['line_kind' => VoucherLine::CHARGE, 'account_id' => $charges, 'paid_from_account_id' => $wallet, 'amount_paisa' => $tk(37)] : null,
            ]))],
            ['om-out-1', 'owner_money', 2, ['meta' => ['direction' => 'out'], 'notes' => 'মালিকের ঔষধ কেনা'], [
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $wallet, 'amount_paisa' => $tk(1500)],
            ]],
        ];

        foreach ($vouchers as [$key, $type, $ago, $header, $lines]) {
            Vouchers::create($shop, $type, $header + [
                'voucher_date' => $day($ago),
                'client_uuid' => self::uuidFor('rahim-'.$key),
            ], $lines, $owner->getKey(), 'system');
        }

        $this->interBusiness($shop, $owner, $cash, $day(1), $tk(7000));

        CurrentBusiness::clear();
    }

    /** Money from the shop to the owner's farm, once. */
    private function interBusiness(Business $shop, User $owner, string $cash, string $date, int $amount): void
    {
        $farm = Business::query()->where('name', 'রহিম খামার')->where('owner_id', $owner->getKey())->first();
        $note = 'খামারের সার কেনার টাকা পাঠানো';

        if (! $farm || $farm->status !== 'active' || ! InterBusiness::ownsBoth($owner->getKey(), $shop->getKey(), $farm->getKey())) {
            $this->command?->warn('VoucherDemoSeeder: রহিম খামার not found or not owned by the same person; no inter-business pair.');

            return;
        }

        if (! Account::withoutGlobalScope('business')->where('business_id', $farm->getKey())->exists()) {
            BusinessBooks::setUp($farm);
        }

        $farmCash = Account::withoutGlobalScope('business')->where('business_id', $farm->getKey())->where('code', '1010')->value('id');
        $done = Voucher::withoutGlobalScope('business')->where('business_id', $shop->getKey())->ofType('inter_business')->where('notes', $note)->exists();

        if ($farmCash && ! $done) {
            InterBusiness::send($shop, $farm->getKey(), $owner->getKey(), $date, $amount, $cash, $farmCash, $note, 'system');
        }
    }

    /** A fixed UUID for a seed key, so running again replays instead of adding. */
    private static function uuidFor(string $key): string
    {
        $h = md5('hisabdali-voucher-demo:'.$key);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }
}
