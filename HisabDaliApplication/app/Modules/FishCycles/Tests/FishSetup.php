<?php

namespace App\Modules\FishCycles\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\FishCycles\Support\CycleException;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishPonds\Support\PondException;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M85 A fish farm (without M30, M11 and M12) for the tests of ponds, leases and cycles. Today is 22 December 2026. Added by hand (batch 47). */
trait FishSetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'fish';
    }

    protected function livestockOn(Business $business): void
    {
        foreach (['M85', 'M05', 'M09', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }
    }

    /** @param array<string, mixed> $data */
    protected function water(string $name = 'উত্তর পুকুর', float|int|null $size = 33, array $data = []): LivestockUnit
    {
        return Ponds::create($this->business, $data + ['form_key' => (string) Str::uuid(), 'name' => $name, 'size' => $size, 'size_unit' => 'decimal'], (string) $this->user->id);
    }

    /** Rui 1,000 for ৳3,000 and catla, 5 kilos of 80 to a kilo, for ৳2,000, on the first of December, in cash. @param array<string, mixed> $data */
    protected function stocked(?LivestockUnit $pond = null, array $data = []): LivestockBatch
    {
        return Cycles::start($this->business, $data + [
            'form_key' => (string) Str::uuid(), 'unit_id' => (string) ($pond ?? $this->water())->getKey(), 'starts_on' => '2026-12-01', 'origin' => 'bought', 'source' => 'নমুনা হ্যাচারি', 'pay' => 'now', 'payment_account_id' => $this->account('1010'),
            'rows' => [['name' => 'রুই', 'heads' => 1000, 'amount_paisa' => 300000], ['name' => 'কাতলা', 'kg' => 5, 'per_kg' => 80, 'amount_paisa' => 200000]],
        ], (string) $this->user->id);
    }

    protected function kind(LivestockBatch $batch, string $name): string
    {
        return (string) $batch->kinds()->where('name', $name)->value('id');
    }

    /** Opens, and no word of the farm is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(fish_ponds|fish_leases|fish_cycles|livestock|livestock_books|plots)\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    protected function language(string $locale): void
    {
        $this->user->forceFill(['locale' => $locale])->save();
        $this->withSession(['locale' => $locale]);
    }

    protected function fishRefusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (PondException|CycleException $e) {
            $this->assertDoesNotMatchRegularExpression('/fish_(ponds|cycles)\./', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
