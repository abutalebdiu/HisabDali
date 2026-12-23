<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWalletMove;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M47.03 The wallets themselves and the vouchers free_wallet: what stood
 * there at the start, fees of the marketplace, things bought from it, and
 * what a count showed. A form sent twice gives the first one back. Sums are
 * in the wallet's own money; what they stand at in taka is asked of
 * Wallets. Added by hand (batch 29).
 */
final class WalletBook
{
    /** Money at marketplaces and wallets; gained and lost on rates; fee of a marketplace; fee of a withdrawal or transfer; tax a bank took; things bought. */
    public const HELD = '1190';

    public const OPENING = '3030';

    public const GAINED = '4963';

    public const LOST = '5997';

    public const MARKET_FEE = '5998';

    public const MOVE_FEE = '5999';

    public const TAX = '1185';

    public const TOOLS = '5977';

    /** Names to choose from; anything else may be typed. @return list<string> */
    public static function names(): array
    {
        return array_values((array) (FreeSettings::get('wallet_names') ?? ['Upwork', 'Fiverr', 'Freelancer.com', 'Payoneer', 'Wise']));
    }

    /**
     * @param  array{form_key: string, name: string, kind: string, currency: string, usual_fee_bp?: ?int, note?: ?string, opening?: ?int, opening_rate?: ?string, opening_day?: ?string}  $data  opening in minor units
     *
     * @throws VoucherException
     */
    public static function open(Business $business, array $data, string $userId): FreeWallet
    {
        $key = self::key($data['form_key']);

        return DB::transaction(function () use ($business, $data, $userId, $key) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['free.wallet:'.$business->getKey()]);
            $before = FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            isset(Fx::currencies()[$data['currency']]) || Wallets::refuse('currency', [], 'currency');
            self::nameIsFree($business, $data['name'], $data['currency'], null);
            $wallet = new FreeWallet;
            $wallet->forceFill(['business_id' => $business->getKey(), 'name' => trim($data['name']), 'kind' => $data['kind'], 'currency' => $data['currency'], 'usual_fee_bp' => $data['usual_fee_bp'] ?? null, 'note' => $data['note'] ?? null, 'active' => true, 'form_key' => $key, 'created_by' => $userId])->save();
            self::audit($wallet, 'opened', $business);

            if ((int) ($data['opening'] ?? 0) > 0) {
                self::opening($wallet, ['form_key' => (string) Str::uuid(), 'minor' => (int) $data['opening'], 'rate' => $data['opening_rate'] ?? null, 'day' => $data['opening_day'] ?? FreeSettings::today()], $userId);
            }

            return $wallet;
        });
    }

    /** The currency never changes: what stands there is in it. @param array{name: string, kind: string, usual_fee_bp?: ?int, note?: ?string} $data */
    public static function change(FreeWallet $wallet, array $data): FreeWallet
    {
        return DB::transaction(function () use ($wallet, $data) {
            $row = Wallets::lock($wallet);
            $business = Business::query()->findOrFail($row->business_id);
            self::nameIsFree($business, $data['name'], $row->currency, (string) $row->getKey());
            $was = $row->only(['name', 'kind', 'usual_fee_bp']);
            $row->forceFill(['name' => trim($data['name']), 'kind' => $data['kind'], 'usual_fee_bp' => $data['usual_fee_bp'] ?? null, 'note' => $data['note'] ?? null])->save();
            self::audit($row, 'changed', $business, Audit::compare($was, $row->only(['name', 'kind', 'usual_fee_bp'])));

            return $row;
        });
    }

    /** No longer in use (only when nothing stands there and nothing is on the way), or again. */
    public static function setActive(FreeWallet $wallet, bool $active): FreeWallet
    {
        return DB::transaction(function () use ($wallet, $active) {
            $row = Wallets::lock($wallet);

            if ($row->active === $active) {
                return $row;
            }

            if (! $active && (Wallets::balance($row)['minor'] !== 0 || FreeWithdrawal::query()->withoutGlobalScope('business')->where('state', FreeWithdrawal::WAY)->where(fn ($q) => $q->where('wallet_id', $row->getKey())->orWhere('to_wallet_id', $row->getKey()))->exists())) {
                Wallets::refuse('not_empty', ['wallet' => $row->label()]);
            }

            $row->forceFill(['active' => $active])->save();
            self::audit($row, $active ? 'reopened' : 'closed', Business::query()->find($row->business_id));

            return $row;
        });
    }

    /** What stood there when the books began: Dr 1190 / Cr 3030. Once for each wallet. @param array{form_key: string, minor: int, rate?: ?string, day: string} $data */
    public static function opening(FreeWallet $wallet, array $data, string $userId): Voucher
    {
        return self::post($wallet, $data['form_key'], function (FreeWallet $row, Business $business, string $key) use ($data, $userId) {
            if (FreeWalletMove::query()->withoutGlobalScope('business')->standing()->where('wallet_id', $row->getKey())->where('kind', 'opening')->exists()) {
                Wallets::refuse('opening_twice', ['wallet' => $row->label()], 'minor');
            }

            $paisa = Fx::paisa($data['minor'], self::rate($row, $data['rate'] ?? null));
            $voucher = self::write($business, $row, $data['day'], self::HELD, self::OPENING, $paisa, 'opening', null, null, $userId, $key);
            Wallets::in($row, $data['minor'], $paisa, $voucher, ['kind' => 'opening']);

            return $voucher;
        });
    }

    /** Connects, membership, or a fee written later: Dr 5998 / Cr 1190. @param array{form_key: string, minor: int, day: string, project_id?: ?string, words?: ?string} $data */
    public static function fee(FreeWallet $wallet, array $data, string $userId): Voucher
    {
        return self::spend($wallet, $data, 'fee', fn (Business $business) => SystemAccounts::ensure($business, self::MARKET_FEE), $userId);
    }

    /** Something bought with the money of the wallet: Dr a heading of expense (5977 when none is chosen) / Cr 1190. @param array{form_key: string, minor: int, day: string, account_id?: ?string, project_id?: ?string, words?: ?string} $data */
    public static function buy(FreeWallet $wallet, array $data, string $userId): Voucher
    {
        return self::spend($wallet, $data, 'bought', function (Business $business) use ($data) {
            if (blank($data['account_id'] ?? null)) {
                return SystemAccounts::ensure($business, self::TOOLS);
            }

            return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_category', true)->where('account_type', 'expense')->find($data['account_id']) ?? Wallets::refuse('heading', [], 'account_id');
        }, $userId);
    }

    /**
     * Counted today: what the site shows is less or more than the books say.
     * The difference goes to 5997 or 4963, with a reason. Null when they agree.
     *
     * @param  array{form_key: string, minor: int, rate?: ?string, words: string}  $data  minor: what the site shows now, without what is on the way
     */
    public static function count(FreeWallet $wallet, array $data, string $userId): ?Voucher
    {
        return self::post($wallet, $data['form_key'], function (FreeWallet $row, Business $business, string $key) use ($data, $userId) {
            $stand = Wallets::balance($row);
            $diff = $data['minor'] + (Wallets::onWay((string) $row->business_id)[(string) $row->getKey()] ?? 0) - $stand['minor'];
            $day = FreeSettings::today();

            if ($diff === 0) {
                return null;
            }

            if ($diff < 0) {
                $paisa = Wallets::worth($row, -$diff, $day, null, 'minor');
                $voucher = self::write($business, $row, $day, self::LOST, self::HELD, $paisa, 'correction', $data['words'], null, $userId, $key);
                Wallets::out($row, -$diff, $paisa, $voucher, ['kind' => 'correction', 'words' => $data['words']]);

                return $voucher;
            }

            // More than the books say: worth what the rest stands at, or at a typed rate.
            $paisa = $stand['minor'] > 0 && blank($data['rate'] ?? null) ? Wallets::share($stand['paisa'], $diff, $stand['minor']) : Fx::paisa($diff, self::rate($row, $data['rate'] ?? null));
            $voucher = self::write($business, $row, $day, self::HELD, self::GAINED, $paisa, 'correction', $data['words'], null, $userId, $key);
            Wallets::in($row, $diff, $paisa, $voucher, ['kind' => 'correction', 'words' => $data['words']]);

            return $voucher;
        });
    }

    /** @param array<string, mixed> $data @param Closure(Business): Account $to */
    private static function spend(FreeWallet $wallet, array $data, string $kind, Closure $to, string $userId): Voucher
    {
        return self::post($wallet, $data['form_key'], function (FreeWallet $row, Business $business, string $key) use ($data, $kind, $to, $userId) {
            $account = $to($business);
            $project = blank($data['project_id'] ?? null) ? null : (string) $data['project_id'];

            if ($project !== null && ! Operation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('operation_type', Operation::FREELANCE)->whereKey($project)->exists()) {
                Wallets::refuse('project', [], 'project_id');
            }

            $paisa = Wallets::worth($row, $data['minor'], $data['day'], null, 'minor');
            $voucher = self::write($business, $row, $data['day'], (string) $account->getKey(), self::HELD, $paisa, $kind, $data['words'] ?? null, $project, $userId, $key);
            Wallets::out($row, $data['minor'], $paisa, $voucher, ['kind' => $kind, 'project_id' => $project, 'words' => $data['words'] ?? null]);

            return $voucher;
        });
    }

    /** @template T @param Closure(FreeWallet, Business, string): T $do @return T|Voucher */
    private static function post(FreeWallet $wallet, string $formKey, Closure $do): mixed
    {
        $key = self::key($formKey);
        SystemAccounts::ensure((string) $wallet->business_id, self::HELD);

        return DB::transaction(function () use ($wallet, $key, $do) {
            $row = Wallets::lock($wallet);
            $before = Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', $key)->first();

            if ($before !== null) {
                return $before->voucher_type === 'free_wallet' ? $before : Wallets::refuse('form');
            }

            $row->active || Wallets::refuse('closed', ['wallet' => $row->label()]);

            return $do($row, Business::query()->findOrFail($row->business_id), $key);
        });
    }

    private static function write(Business $business, FreeWallet $wallet, string $day, string $debit, string $credit, int $paisa, string $kind, ?string $words, ?string $project, string $userId, string $key): Voucher
    {
        $paisa > 0 || Wallets::refuse('amount', [], 'minor');
        $line = fn (string $code, string $side) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, $code), 'side' => $side, 'amount_paisa' => $paisa, 'description' => mb_substr($wallet->label().': '.__('free_money.moves.'.$kind, [], 'bn'), 0, 190)];

        return Vouchers::create($business, 'free_wallet', ['voucher_date' => $day, 'operation_id' => $project, 'client_uuid' => $key, 'notes' => mb_substr(implode(', ', array_filter([$wallet->label(), trim((string) $words)])), 0, 200), 'meta' => ['free_wallet_id' => (string) $wallet->getKey(), 'kind' => $kind]],
            [$line($debit, 'debit'), $line($credit, 'credit')], $userId);
    }

    /** The id of an account by its code; an id stays as it is. */
    public static function account(Business $business, string $code): string
    {
        return match (true) {
            Str::isUuid($code) => $code,
            $code === self::OPENING => SalesBook::accountId((string) $business->getKey(), $code) ?? Wallets::refuse('form'),
            default => (string) SystemAccounts::ensure($business, $code)->getKey(),
        };
    }

    /** Taka for one unit; 1 for a wallet in taka. */
    private static function rate(FreeWallet $wallet, ?string $rate): string
    {
        return $wallet->currency === Fx::TAKA ? '1' : (filled($rate) ? (string) $rate : Wallets::refuse('rate', [], 'rate'));
    }

    public static function key(string $key): string
    {
        return Str::isUuid($key) ? strtolower($key) : Wallets::refuse('form');
    }

    private static function nameIsFree(Business $business, string $name, string $currency, ?string $but): void
    {
        FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('currency', $currency)->whereRaw('lower(name) = lower(?)', [trim($name)])->when($but !== null, fn ($q) => $q->whereKeyNot($but))->exists()
            && Wallets::refuse('same_name', ['wallet' => trim($name).' ('.$currency.')'], 'name');
    }

    /** @param array<string, mixed> $changes */
    private static function audit(FreeWallet $wallet, string $event, ?Business $business, array $changes = []): void
    {
        Audit::record('service.freelance.wallet.'.$event, $wallet, summary: __('free_money.audit.wallet_'.$event, ['wallet' => $wallet->label()], 'bn'), changes: $changes, business: $business);
    }
}
