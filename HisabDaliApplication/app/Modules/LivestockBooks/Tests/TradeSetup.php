<?php

namespace App\Modules\LivestockBooks\Tests;

use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Tests\LivestockSetup;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use Illuminate\Support\Str;

/** M30.02 Purchases and sales for the tests. Added by hand (batch 25). */
trait TradeSetup
{
    use LivestockSetup;

    /** @param array<string, mixed> $data lines may be one line */
    protected function trade(string $kind, LivestockUnit|LivestockBatch|null $of, array $line, array $data = []): LivestockTrade
    {
        return Trades::write($this->business, $of, $data + [
            'form_key' => (string) Str::uuid(), 'kind' => $kind, 'what' => 'heads', 'done_on' => '2026-12-21', 'lines' => array_is_list($line) ? $line : [$line], 'pay' => 'now', 'payment_account_id' => $this->account('1010'),
        ], (string) $this->user->id);
    }

    /** The code of the refusal of these pages, or null. */
    protected function refusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (LivestockBooksException $e) {
            $this->assertStringNotContainsString('livestock_books.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
