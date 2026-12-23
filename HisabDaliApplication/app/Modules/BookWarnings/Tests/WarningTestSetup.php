<?php

namespace App\Modules\BookWarnings\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\Looks;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\BookWarnings\Support\WarningText;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** M36.06 A business on 20 December 2026 whose entries are written the way the software writes them. Added by hand (batch 24). */
trait WarningTestSetup
{
    private Business $business;

    private User $user;

    protected function open(string $type = 'retail', string $now = '2026-12-20 12:00:00'): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock($now);
        $this->seed(UnitSeeder::class);
        ['business' => $this->business, 'user' => $this->user] = $this->signInOwner($type);
        // Not a new business.
        DB::table('businesses')->where('id', $this->business->getKey())->update(['created_at' => '2026-01-01']);
        $this->business->refresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    /** ৳ whole taka on a heading; the shop's chart: 5110 electricity, 5160 repairs, 5170 tea. */
    private function spend(string $code, int $taka, string $day = '2026-12-20', array $more = []): Voucher
    {
        return CategoryVouchers::record($this->business, 'expense', $more + [
            'voucher_date' => $day,
            'lines' => [['account_id' => $this->account($code), 'amount_paisa' => $taka * 100]],
            'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $taka * 100]],
        ], null, 'web');
    }

    /** Six small ones on earlier days, written on their day. */
    private function usual(string $code = '5170', int $taka = 200, array $more = []): void
    {
        $now = Carbon::now();

        foreach (['2026-10-05', '2026-10-20', '2026-11-04', '2026-11-18', '2026-12-02', '2026-12-10'] as $i => $day) {
            $this->clock($day.' 11:00');
            $this->spend($code, $taka + $i, $day, $more);
        }

        Carbon::setTestNow($now);
    }

    private function look(): int
    {
        return Looks::at($this->business->fresh());
    }

    /** @return list<string> kinds of the open ones, in order of the alphabet */
    private function kinds(): array
    {
        return BookWarning::withoutGlobalScope('business')->where('book_warnings.business_id', $this->business->getKey())->open()->orderBy('kind')->pluck('kind')->all();
    }

    private function warning(string $kind): BookWarning
    {
        return BookWarning::withoutGlobalScope('business')->where('book_warnings.business_id', $this->business->getKey())->where('kind', $kind)->whereNull('gone_at')->sole();
    }

    private function says(string $kind): string
    {
        $w = $this->warning($kind);
        WarningText::load(collect([$w]));

        return WarningText::sentence($w, $this->business);
    }

    private function rules(array $values): void
    {
        WarningSettings::save($this->business, $values);
    }

    /** Only one topic, so that a test speaks of nothing else. */
    private function only(string $topic, string $level = 'usual'): void
    {
        $this->rules(array_fill_keys(['expense', 'deposit', 'stock', 'cash'], 0));
        $this->rules([$topic => 1, 'level' => $level]);
    }
}
