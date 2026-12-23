<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWalletMove;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.03 What the wallets hold: each in its own money (minor units, cents)
 * and in taka as booked on 1190. The only writer of free_wallet_moves.
 *
 * The ledger lines belong to the voucher of whoever calls; the move beside
 * it says the same paisa, so the taka of all wallets is always the balance
 * of 1190, and a wallet with no money of its own left has no taka left.
 *
 *     DB::transaction(function () {
 *         $wallet = Wallets::lock($wallet);
 *         // money in: the voucher has Dr 1190 $paisa
 *         Wallets::in($wallet, $minor, $paisa, $voucher, ['kind' => 'receipt', 'project_id' => $id, 'words' => 'INV-1']);
 *         // money out: first ask what it stands at, then the voucher has Cr 1190 $paisa
 *         $paisa = Wallets::worth($wallet, $minor, $day);
 *         Wallets::out($wallet, $minor, $paisa, $voucher, ['kind' => 'refund']);
 *     });
 *
 * One voucher has at most one move for each wallet. The day is that of the
 * voucher. Whoever takes a voucher back need not think of the wallet:
 * Support\WalletKeeper asks undo() for every voucher, from any page.
 * Every refusal is a VoucherException with the person's words.
 * Added by hand (batch 29).
 */
final class Wallets
{
    /** Inside a transaction: nobody else changes this wallet until the end of it. */
    public static function lock(FreeWallet $wallet): FreeWallet
    {
        return FreeWallet::query()->withoutGlobalScope('business')->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Several at once, always in the same order. @param list<string> $ids @return Collection<string, FreeWallet> by id */
    public static function lockMany(array $ids): Collection
    {
        return FreeWallet::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy(fn (FreeWallet $w) => (string) $w->getKey());
    }

    /**
     * Money came into the wallet. The caller's voucher has Dr 1190 with the same paisa.
     *
     * @param  array{kind?: string, project_id?: ?string, words?: ?string}  $more
     *
     * @throws VoucherException
     */
    public static function in(FreeWallet $wallet, int $minor, int $paisa, Voucher $voucher, array $more = []): FreeWalletMove
    {
        if ($minor <= 0 || $paisa <= 0) {
            self::refuse('amount', [], 'amount');
        }

        return self::write($wallet, $minor, $paisa, $voucher, $more + ['kind' => 'receipt']);
    }

    /**
     * Money left the wallet: $paisa is what worth() said. The caller's voucher has Cr 1190 with the same paisa.
     *
     * @param  array{kind?: string, project_id?: ?string, words?: ?string}  $more
     *
     * @throws VoucherException
     */
    public static function out(FreeWallet $wallet, int $minor, int $paisa, Voucher $voucher, array $more = []): FreeWalletMove
    {
        if ($minor <= 0 || $paisa <= 0) {
            self::refuse('amount', [], 'amount');
        }

        return self::write($wallet, -$minor, -$paisa, $voucher, $more + ['kind' => 'refund']);
    }

    /**
     * What so much of the wallet's money stands at in the books on a day: the
     * average, and all that is left for the last of it. Refuses more than
     * there is, on that day or on any day after it, and what is on the way.
     * $ownWay: a withdrawal on the way that is this very money.
     *
     * @throws VoucherException
     */
    public static function worth(FreeWallet $wallet, int $minor, string $day, ?FreeWithdrawal $ownWay = null, string $field = 'amount'): int
    {
        $days = self::need($wallet, $minor, $day, $ownWay, $field);

        // The average of that day; when later days would not come out with it, the average of today.
        foreach ([self::at($days, $day), self::at($days, '9999-12-31')] as $stand) {
            $paisa = $stand['minor'] === $minor ? $stand['paisa'] : self::share($stand['paisa'], $minor, $stand['minor']);

            if ($paisa > 0 && self::comesOut($days, $day, -$minor, -$paisa)) {
                return $paisa;
            }
        }

        self::refuse('later_first', ['wallet' => $wallet->label(), 'day' => Fmt::date((string) array_key_last($days))], 'day');
    }

    /**
     * Refuses more than may leave the wallet that day.
     *
     * @return array<string, array{minor: int, paisa: int}> what moved on each day
     *
     * @throws VoucherException
     */
    public static function need(FreeWallet $wallet, int $minor, string $day, ?FreeWithdrawal $ownWay = null, string $field = 'amount'): array
    {
        if ($minor <= 0) {
            self::refuse('amount', [], $field);
        }

        $days = self::days($wallet);
        $free = self::free($wallet, $days, $day, $ownWay);

        if ($minor > $free) {
            self::refuse('below_zero', ['wallet' => $wallet->label(), 'free' => Fx::show(max(0, $free), $wallet->currency), 'day' => Fmt::date($day)], $field);
        }

        return $days;
    }

    /** How much may leave the wallet on a day. */
    public static function available(FreeWallet $wallet, string $day): int
    {
        return max(0, self::free($wallet, self::days($wallet), $day, null));
    }

    /**
     * The voucher is taken back: its moves no longer count. Refused in words
     * when money that left later needs what came with it. Safe to call twice.
     *
     * @throws VoucherException
     */
    public static function undo(Voucher $voucher): void
    {
        $moves = FreeWalletMove::query()->withoutGlobalScope('business')->standing()->where('voucher_id', $voucher->getKey())->get();

        if ($moves->isEmpty()) {
            return;
        }

        $wallets = self::lockMany($moves->map(fn (FreeWalletMove $m) => (string) $m->wallet_id)->all());

        foreach ($moves as $move) {
            $move->refresh();

            if ($move->undone_at !== null) {
                continue;
            }

            $wallet = $wallets[(string) $move->wallet_id];
            $days = self::days($wallet);
            $day = $move->on_day->toDateString();

            if (! self::comesOut($days, $day, -$move->minor, -$move->paisa) || ($move->minor > 0 && self::free($wallet, $days, $day, null) < $move->minor)) {
                throw new VoucherException('free_money_later_needs', (string) __('free_money.errors.later_needs', ['wallet' => $wallet->label()]), ['field' => 'reason']);
            }

            $move->forceFill(['undone_at' => now()])->save();
        }
    }

    /** What the wallet holds now, in its own money and in taka as booked. @return array{minor: int, paisa: int} */
    public static function balance(FreeWallet $wallet): array
    {
        return self::balances((string) $wallet->business_id)[(string) $wallet->getKey()] ?? ['minor' => 0, 'paisa' => 0];
    }

    /** All wallets of a business in one question. @return array<string, array{minor: int, paisa: int}> by wallet id */
    public static function balances(string $businessId): array
    {
        return DB::table('free_wallet_moves')->where('business_id', $businessId)->whereNull('undone_at')->groupBy('wallet_id')->selectRaw('wallet_id, SUM(minor) AS minor, SUM(paisa) AS paisa')->get()
            ->mapWithKeys(fn (object $r) => [(string) $r->wallet_id => ['minor' => (int) $r->minor, 'paisa' => (int) $r->paisa]])->all();
    }

    /** What has left but not arrived, in the wallet's own money. @return array<string, int> by wallet id */
    public static function onWay(string $businessId): array
    {
        return DB::table('free_withdrawals')->where('business_id', $businessId)->where('state', FreeWithdrawal::WAY)->groupBy('wallet_id')->selectRaw('wallet_id, SUM(minor) AS n')->pluck('n', 'wallet_id')->map(fn ($n) => (int) $n)->all();
    }

    /** For a choice in a form: the wallets in use. @return array<string, string> id => "Upwork (USD)" */
    public static function options(Business $business, ?string $currency = null, ?string $keep = null): array
    {
        return FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->where('active', true)->when($keep !== null, fn ($q) => $q->orWhere('id', $keep)))
            ->when($currency !== null, fn ($q) => $q->where('currency', $currency))->orderBy('name')->orderBy('currency')->get()
            ->mapWithKeys(fn (FreeWallet $w) => [(string) $w->getKey() => $w->label()])->all();
    }

    /** A refusal with the person's words (lang free_money.errors). @param array<string, mixed> $values */
    public static function refuse(string $reason, array $values = [], string $field = 'form'): never
    {
        throw new VoucherException('free_money_'.$reason, (string) __('free_money.errors.'.$reason, $values), ['field' => $field]);
    }

    /** @param array<string, mixed> $more */
    private static function write(FreeWallet $wallet, int $minor, int $paisa, Voucher $voucher, array $more): FreeWalletMove
    {
        if ((string) $voucher->business_id !== (string) $wallet->business_id) {
            self::refuse('wallet', [], 'wallet_id');
        }

        // The same form sent twice brings the same voucher: its move is there already.
        $before = FreeWalletMove::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('wallet_id', $wallet->getKey())->first();

        if ($before !== null) {
            return $before;
        }

        $day = $voucher->voucher_date->toDateString();

        if ($minor < 0 && ! self::comesOut(self::days($wallet), $day, $minor, $paisa)) {
            self::refuse('below_zero', ['wallet' => $wallet->label(), 'free' => Fx::show(self::available($wallet, $day), $wallet->currency), 'day' => Fmt::date($day)], 'amount');
        }

        $move = new FreeWalletMove;
        $move->forceFill(['business_id' => $wallet->business_id, 'wallet_id' => $wallet->getKey(), 'on_day' => $day, 'minor' => $minor, 'paisa' => $paisa, 'kind' => $more['kind'], 'voucher_id' => $voucher->getKey(),
            'project_id' => $more['project_id'] ?? null, 'words' => blank($more['words'] ?? null) ? null : mb_substr((string) $more['words'], 0, 200)])->save();

        return $move;
    }

    /** What moved on each day, in order. @return array<string, array{minor: int, paisa: int}> */
    private static function days(FreeWallet $wallet): array
    {
        return DB::table('free_wallet_moves')->where('wallet_id', $wallet->getKey())->whereNull('undone_at')->groupBy('on_day')->orderBy('on_day')->selectRaw('on_day, SUM(minor) AS minor, SUM(paisa) AS paisa')->get()
            ->mapWithKeys(fn (object $r) => [substr((string) $r->on_day, 0, 10) => ['minor' => (int) $r->minor, 'paisa' => (int) $r->paisa]])->all();
    }

    /** @param array<string, array{minor: int, paisa: int}> $days @return array{minor: int, paisa: int} what stood there at the end of the day */
    private static function at(array $days, string $day): array
    {
        $sum = ['minor' => 0, 'paisa' => 0];

        foreach ($days as $on => $row) {
            if ($on <= $day) {
                $sum = ['minor' => $sum['minor'] + $row['minor'], 'paisa' => $sum['paisa'] + $row['paisa']];
            }
        }

        return $sum;
    }

    /** The least that stood there from the day on, less what is on the way. @param array<string, array{minor: int, paisa: int}> $days */
    private static function free(FreeWallet $wallet, array $days, string $day, ?FreeWithdrawal $ownWay): int
    {
        $stand = $least = self::at($days, $day)['minor'];

        foreach ($days as $on => $row) {
            if ($on > $day) {
                $stand += $row['minor'];
                $least = min($least, $stand);
            }
        }

        $way = (int) DB::table('free_withdrawals')->where('wallet_id', $wallet->getKey())->where('state', FreeWithdrawal::WAY)->when($ownWay !== null, fn ($q) => $q->where('id', '<>', $ownWay->getKey()))->sum('minor');

        return $least - $way;
    }

    /** With this change, does every day end at nothing at all, or at more than nothing in both? @param array<string, array{minor: int, paisa: int}> $days */
    private static function comesOut(array $days, string $day, int $minor, int $paisa): bool
    {
        $days[$day] = ['minor' => ($days[$day]['minor'] ?? 0) + $minor, 'paisa' => ($days[$day]['paisa'] ?? 0) + $paisa];
        ksort($days);
        $sum = ['minor' => 0, 'paisa' => 0];

        foreach ($days as $row) {
            $sum = ['minor' => $sum['minor'] + $row['minor'], 'paisa' => $sum['paisa'] + $row['paisa']];

            if ($sum['minor'] < 0 || $sum['paisa'] < 0 || ($sum['minor'] === 0) !== ($sum['paisa'] === 0)) {
                return false;
            }
        }

        return true;
    }

    /** $whole × $part ÷ $of, half up, whole numbers only and without running over. */
    public static function share(int $whole, int $part, int $of): int
    {
        if ($of <= 0 || $whole <= 0) {
            return 0;
        }

        return intdiv($whole, $of) * $part + intdiv(2 * ($whole % $of) * $part + $of, 2 * $of);
    }
}
