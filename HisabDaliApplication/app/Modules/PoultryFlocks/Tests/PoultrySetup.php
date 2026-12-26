<?php

namespace App\Modules\PoultryFlocks\Tests;

use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultryException;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M57 A poultry farm with a flock for the tests. Added by hand (batch 35). */
trait PoultrySetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'poultry';
    }

    /** @param array<string, mixed> $data */
    protected function flock(array $data = []): LivestockBatch
    {
        return Flocks::start($this->business, $data + $this->flockForm(), (string) $this->user->id);
    }

    /** 1,000 chicks of the first of December, one day old, ৳40 each, in cash. @return array<string, mixed> */
    protected function flockForm(): array
    {
        return ['form_key' => (string) Str::uuid(), 'shed' => 'উত্তর শেড '.Str::random(4), 'use' => 'broiler', 'starts_on' => '2026-12-01', 'age_days' => 1, 'bought' => 1000, 'free' => 20, 'dead' => 5, 'amount_paisa' => 4000000, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'plan_id' => 'none'];
    }

    /** Opens, and no word of the farm is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(poultry_flocks|poultry_daily|livestock|livestock_books)\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    protected function language(string $locale): void
    {
        $this->user->forceFill(['locale' => $locale])->save();
        $this->withSession(['locale' => $locale]);
    }

    protected function poultryRefusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (PoultryException $e) {
            $this->assertStringNotContainsString('poultry_flocks.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
