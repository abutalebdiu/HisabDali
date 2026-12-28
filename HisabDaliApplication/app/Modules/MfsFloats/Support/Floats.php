<?php

namespace App\Modules\MfsFloats\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsFloats\Models\MfsDrawer;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\Vouchers\Support\OpeningBalances;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M65.01 The only writer of mfs_floats and mfs_drawers. A float is an ordinary
 * payment account of kind mobile_wallet with a row beside it. Money goes in
 * and out by the common vouchers. Added by hand (batch 39).
 */
final class Floats
{
    /** The accounts the template has for a company: used at the start when nobody uses them yet. */
    private const TEMPLATE = ['bkash' => '1030', 'nagad' => '1031'];

    /** Whether there is any float yet: "শুরু করুন" is done once. */
    public static function started(Business $business): bool
    {
        return MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
    }

    /** Wallet accounts of the business that are no float yet. @return Collection<int, Account> */
    public static function freeAccounts(Business $business): Collection
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_payment_account', true)->where('subtype', 'mobile_wallet')->where('status', Account::ACTIVE)
            ->whereNotIn('id', DB::table('mfs_floats')->where('business_id', $business->getKey())->select('account_id'))->orderBy('code')->get();
    }

    /** Cash accounts that can be the drawer. @return Collection<int, Account> */
    public static function cashAccounts(Business $business): Collection
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_payment_account', true)->where('subtype', 'cash')->where('status', Account::ACTIVE)->orderBy('code')->get();
    }

    /**
     * The first day: which companies, what is in each, and the cash.
     *
     * @param  list<array{kind: string, provider: string, name: string, now: int, low?: ?int}>  $rows  sums in paisa
     *
     * @throws MfsException started, nothing, name_taken, full
     */
    public static function start(Business $business, array $rows, ?int $cashNow, ?string $userId): void
    {
        $rows === [] && throw new MfsException('nothing', field: 'rows');

        DB::transaction(function () use ($business, $rows, $cashNow, $userId) {
            $drawer = Drawer::of($business, lock: true);
            self::started($business) && throw new MfsException('started');
            $now = [];

            foreach (array_values($rows) as $i => $row) {
                $code = $row['kind'] === MfsFloat::AGENT ? self::TEMPLATE[$row['provider']] ?? null : null;
                $account = $code === null ? null : self::freeAccounts($business)->firstWhere('code', $code);
                $float = self::make($business, $row + ['sort' => $i + 1, 'account_id' => $account?->getKey()], $userId);
                $now[(string) $float->account_id] = $row['now'];
            }

            if ($cashNow !== null) {
                $now[(string) $drawer->account_id] = $cashNow;
            }

            self::opening($business, $now, $userId);
        });
    }

    /**
     * One more float. now: what is in it, when nothing was written for it yet.
     *
     * @param  array{kind: string, provider: string, name: string, low?: ?int, sort?: ?int, account_id?: ?string, number?: ?string, now?: ?int}  $data
     *
     * @throws MfsException name_taken, full, account
     */
    public static function add(Business $business, array $data, ?string $userId): MfsFloat
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Drawer::of($business, lock: true);
            $float = self::make($business, $data, $userId);
            isset($data['now']) && self::opening($business, [(string) $float->account_id => (int) $data['now']], $userId);

            return $float;
        });
    }

    /** @param array<string, mixed> $data */
    private static function make(Business $business, array $data, ?string $userId): MfsFloat
    {
        $count = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', MfsFloat::OPEN)->count();
        $count < (int) MfsSettings::get('floats_max') || throw new MfsException('full', ['max' => Display::number((int) MfsSettings::get('floats_max'))]);

        if (! empty($data['account_id'])) {
            $account = self::freeAccounts($business)->firstWhere('id', $data['account_id']) ?? throw new MfsException('account', field: 'account_id');
        } else {
            MoneyAccounts::nameTaken($business, $data['name']) && throw new MfsException('name_taken', ['name' => $data['name']], 'name');
            $account = MoneyAccounts::create($business, 'mobile_wallet', $data['name'], null, $data['number'] ?? null, $userId) ?? throw new MfsException('full', ['max' => Display::number(MoneyAccounts::maxFor('mobile_wallet'))]);
        }

        $float = new MfsFloat;
        $float->forceFill([
            'business_id' => $business->getKey(), 'account_id' => $account->getKey(), 'kind' => $data['kind'], 'provider' => $data['provider'], 'name' => $data['name'],
            'low_paisa' => $data['low'] ?? null, 'sort' => $data['sort'] ?? $count + 1, 'created_by' => $userId,
        ])->save();
        Audit::record('commerce.mfs_agent.float.added', $float, summary: __('mfs_floats.audit.added', ['name' => $float->name], 'bn'), business: $business);

        return $float->setRelation('account', $account);
    }

    /** @param array{provider: string, name: string, low?: ?int, sort?: ?int} $data */
    public static function change(MfsFloat $float, array $data): MfsFloat
    {
        return DB::transaction(function () use ($float, $data) {
            Drawer::of((string) $float->business_id, lock: true);
            $float = self::locked($float);
            $before = ['provider' => $float->provider, 'low_paisa' => $float->low_paisa];
            $float->forceFill(['provider' => $data['provider'], 'name' => $data['name'], 'low_paisa' => $data['low'] ?? null, 'sort' => $data['sort'] ?? $float->sort])->save();
            self::watch((string) $float->business_id);
            Audit::record('commerce.mfs_agent.float.changed', $float, summary: __('mfs_floats.audit.changed', ['name' => $float->name], 'bn'), changes: ['before' => $before, 'after' => ['provider' => $float->provider, 'low_paisa' => $float->low_paisa]]);

            return $float;
        });
    }

    /** Not used any more: only when nothing is left in it. The account and all that was written stay. @throws MfsException has_money */
    public static function close(MfsFloat $float): MfsFloat
    {
        return DB::transaction(function () use ($float) {
            Drawer::of((string) $float->business_id, lock: true);
            $float = self::locked($float);
            $left = FloatBook::balances((string) $float->business_id, [(string) $float->account_id])[(string) $float->account_id];
            $left === 0 || throw new MfsException('has_money', ['name' => $float->name, 'sum' => Money::signed($left)]);
            $float->forceFill(['state' => MfsFloat::CLOSED, 'told_at' => null])->save();
            Audit::record('commerce.mfs_agent.float.closed', $float, summary: __('mfs_floats.audit.closed', ['name' => $float->name], 'bn'));

            return $float;
        });
    }

    /** @throws MfsException account */
    public static function reopen(MfsFloat $float): MfsFloat
    {
        return DB::transaction(function () use ($float) {
            Drawer::of((string) $float->business_id, lock: true);
            $float = self::locked($float);
            $float->account?->status === Account::ACTIVE || throw new MfsException('account');
            $float->forceFill(['state' => MfsFloat::OPEN])->save();
            Audit::record('commerce.mfs_agent.float.opened', $float, summary: __('mfs_floats.audit.opened', ['name' => $float->name], 'bn'));

            return $float;
        });
    }

    /** Which cash is the drawer of the counter, and below what he is told. @throws MfsException account */
    public static function setDrawer(Business $business, string $accountId, ?int $low): MfsDrawer
    {
        return DB::transaction(function () use ($business, $accountId, $low) {
            $drawer = Drawer::of($business, lock: true);
            $account = self::cashAccounts($business)->firstWhere('id', $accountId) ?? throw new MfsException('account', field: 'account_id');
            $drawer->forceFill(['account_id' => $account->getKey(), 'low_paisa' => $low])->save();
            self::watch((string) $business->getKey());
            Audit::record('commerce.mfs_agent.float.drawer', $drawer, summary: __('mfs_floats.audit.drawer', ['name' => $account->name_bn], 'bn'), changes: ['after' => ['low_paisa' => $low]], business: $business);

            return $drawer->setRelation('account', $account);
        });
    }

    /** Money from one of his places to another: the ordinary voucher account_transfer. @throws MfsException form_used */
    public static function transfer(Business $business, string $from, string $to, int $paisa, string $key, ?string $userId): Voucher
    {
        $voucher = Vouchers::create($business, 'account_transfer', ['voucher_date' => LedgerReport::today(), 'client_uuid' => $key], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $to, 'amount_paisa' => $paisa],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $from, 'amount_paisa' => $paisa],
        ], $userId);

        // The same form with another sum or place in it (the back button) must not vanish.
        $voucher->wasRecentlyCreated || VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('amount_paisa', $paisa)->whereIn('account_id', [$from, $to])->count() === 2 || throw new MfsException('form_used', [], 'form_key', 'mfs_entries');

        return $voucher;
    }

    /**
     * What is there now, written as the opening balance of yesterday, so that
     * the first day begins with it. What moved today is taken off.
     *
     * @param  array<string, int>  $now  account id => paisa
     */
    private static function opening(Business $business, array $now, ?string $userId): void
    {
        $yesterday = Carbon::parse(LedgerReport::today())->subDay()->toDateString();
        $today = FloatBook::balances((string) $business->getKey(), array_keys($now));
        $before = FloatBook::balances((string) $business->getKey(), array_keys($now), $yesterday);
        $rows = [];

        foreach ($now as $id => $paisa) {
            $was = $paisa - ($today[$id] - $before[$id]);
            $rows[] = ['account_id' => (string) $id, 'actual_side' => $was < 0 ? 'credit' : 'debit', 'actual_paisa' => abs($was), 'book_seen_paisa' => $before[$id]];
        }

        if (array_filter($now, fn (int $paisa, $id) => $paisa !== $today[$id], ARRAY_FILTER_USE_BOTH) === []) {
            return; // the books say the same already
        }

        OpeningBalances::save($business, $yesterday, $rows, null, $userId);
    }

    private static function locked(MfsFloat $float): MfsFloat
    {
        return MfsFloat::query()->withoutGlobalScope('business')->whereKey($float->getKey())->with('account')->lockForUpdate()->firstOrFail();
    }

    private static function watch(string $businessId): void
    {
        DB::afterCommit(fn () => rescue(fn () => LowNews::look($businessId)));
    }
}
