<?php

namespace App\Modules\FreeMoney\Tests;

use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWalletMove;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeMoney\Support\Withdrawals;
use App\Modules\FreeProjects\Tests\FreeSetup;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Str;

/** M47.03 The agency of FreeProjects\Tests\FreeSetup with wallets. Sums in cents and paisa. Added by hand (batch 29). */
trait MoneySetup
{
    use FreeSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
    }

    /** @param array<string, mixed> $more */
    protected function wallet(string $name = 'Upwork', ?int $opening = null, string $rate = '120', array $more = []): FreeWallet
    {
        return WalletBook::open($this->agency, $more + ['form_key' => (string) Str::uuid(), 'name' => $name, 'kind' => 'marketplace', 'currency' => 'USD', 'opening' => $opening, 'opening_rate' => $rate, 'opening_day' => '2026-12-01'], $this->freeUserId);
    }

    /** More money in the wallet, as a count that showed more (Cr 4963). */
    protected function more(FreeWallet $wallet, int $minor, string $rate): void
    {
        WalletBook::count($wallet, ['form_key' => (string) Str::uuid(), 'minor' => Wallets::balance($wallet)['minor'] - (Wallets::onWay((string) $wallet->business_id)[(string) $wallet->getKey()] ?? 0) + $minor, 'rate' => $rate, 'words' => 'more'], $this->freeUserId);
    }

    /** Sent and arrived in the bank unless $came is null. @param array<string, mixed>|null $came @param array<string, mixed> $more */
    protected function take(FreeWallet $wallet, int $minor, ?array $came, array $more = []): FreeWithdrawal
    {
        return Withdrawals::send($wallet, $more + ['form_key' => (string) Str::uuid(), 'account_id' => $this->freeBank, 'minor' => $minor, 'left_on' => '2026-12-20', 'arrived' => $came === null ? null : $came + ['came_on' => '2026-12-22']], $this->freeUserId);
    }

    /** The taka of all wallets is the balance of 1190, and nothing is left in taka where nothing is left at all. */
    protected function assertWallets(): void
    {
        $all = Wallets::balances((string) $this->agency->getKey());
        $this->assertSame($this->freeBalance('1190'), array_sum(array_column($all, 'paisa')));

        foreach ($all as $one) {
            $this->assertSame($one['minor'] === 0, $one['paisa'] === 0);
            $this->assertGreaterThanOrEqual(0, $one['minor']);
        }

        $this->assertSame(0, FreeWalletMove::query()->standing()->whereHas('voucher', fn ($q) => $q->where('status', 'reversed'))->count());
    }

    /** @param array{0: int, 1: int} $stand cents and paisa */
    protected function assertStands(array $stand, FreeWallet $wallet): void
    {
        $this->assertSame(['minor' => $stand[0], 'paisa' => $stand[1]], Wallets::balance($wallet));
        $this->assertWallets();
    }

    /** @param Closure(): mixed $do */
    protected function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (VoucherException $e) {
            $this->assertSame('free_money_'.$reason, $e->codeKey);
            $this->assertStringNotContainsString('free_money.', $e->getMessage());

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
