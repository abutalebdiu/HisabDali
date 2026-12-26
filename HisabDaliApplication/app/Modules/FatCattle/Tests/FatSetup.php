<?php

namespace App\Modules\FatCattle\Tests;

use App\Modules\DairyCows\Tests\DairySetup;
use App\Modules\FatCattle\Models\FatBuy;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatException;
use App\Modules\FatWeights\Support\Weighings;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M59 A fattening farm for the tests: M59 on, no M30; its day is 2026-12-22. Added by hand (batch 36). */
trait FatSetup
{
    use DairySetup {
        clean as private cleanDairy;
    }

    protected function farmType(): string
    {
        return 'cattle';
    }

    protected function lotOf(string $name = 'কোরবানি ২০২৭', ?string $sellOn = '2027-05-10'): FatLot
    {
        $lot = new FatLot(['name' => $name, 'starts_on' => '2026-12-01', 'sell_on' => $sellOn]);
        $lot->forceFill(['business_id' => $this->business->id])->save();

        return $lot;
    }

    /** One that was there before. @param array<string, mixed> $data */
    protected function bull(string $name = 'রাজা', array $data = []): LivestockUnit
    {
        return FatCattle::add($this->business, $data + ['form_key' => (string) Str::uuid(), 'kind' => 'cow', 'sort' => 'bull', 'name' => $name, 'got' => 'had', 'got_on' => '2026-10-01'], (string) $this->user->id);
    }

    /** Bought at the haat; prices in taka. @param list<int|array<string, mixed>> $rows @param array<string, mixed> $data */
    protected function haat(array $rows, array $data = []): FatBuy
    {
        $rows = array_map(fn (int|array $r, int $i) => (is_int($r) ? ['price_paisa' => $r * 100] : $r) + ['name' => 'হাটের '.($i + 1), 'kind' => 'cow', 'sort' => 'bull'], $rows, array_keys($rows));

        return FatBuys::write($this->business, $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-10', 'place' => 'haat', 'place_name' => 'গাবতলী', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'rows' => $rows], (string) $this->user->id);
    }

    /** @return list<LivestockUnit> in the order of the form */
    protected function bought(FatBuy $buy): array
    {
        return LivestockUnit::query()->withoutGlobalScope('business')->whereIn('id', $buy->animals()->select('livestock_unit_id'))->with(['asset', 'fat'])->get()->sortBy(fn (LivestockUnit $u) => $u->asset->code)->values()->all();
    }

    protected function weigh(LivestockUnit $unit, float $kg, string $day, string $how = 'scale'): void
    {
        Weighings::write($this->business, $day, [(string) $unit->id => ['kg' => $kg, 'how' => $how, 'girth' => null, 'length' => null]], [(string) $unit->id => null], (string) $this->user->id);
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $this->cleanDairy($page);
        $this->assertSame(0, preg_match('/(?<![\w.\/-])(fat_cattle|fat_buys|fat_lots|fat_weights|fat_costs|fat_sales|fat_profit|buyer_advances)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/-])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    protected function fatRefusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (FatException $e) {
            $this->assertStringNotContainsString('fat_cattle.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
