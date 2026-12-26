<?php

namespace App\Modules\PoultryEggs\Tests;

use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\PoultryEggs\Support\EggSheet;
use App\Modules\PoultryEggs\Support\PoultryException;
use App\Modules\PoultryFlocks\Models\PoultryFlock;

/** M57 A poultry farm with flocks for the tests of eggs, sales and profit. Added by hand (batch 35). */
trait PoultrySetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'poultry';
    }

    /** @param array<string, mixed> $data as LivestockSetup::hens() */
    protected function flock(string $use, int $heads = 100, array $data = []): LivestockBatch
    {
        $batch = $this->hens($heads, $data + ['name' => $use === 'broiler' ? '১ নং শেড' : '২ নং শেড', 'title' => $use === 'broiler' ? 'ব্রয়লার ডিসেম্বর' : 'লেয়ার শীত']);
        $row = new PoultryFlock;
        $row->forceFill(['business_id' => $this->business->id, 'livestock_batch_id' => $batch->id, 'use' => $use])->save();

        return $batch->load(['flock', 'unit.asset', 'operation']);
    }

    /** Eggs of one flock on one day through the sheet; what is there already counts as seen. */
    protected function eggs(LivestockBatch $flock, string $day, ?int $morning, ?int $evening = null, int $broken = 0): int
    {
        $there = EggSheet::rows($this->business, $day)[(string) $flock->id]->times ?? ['morning' => null, 'evening' => null];
        $row = fn (?int $good, string $time, int $broken = 0) => ['good' => $good, 'broken' => $broken, 'small' => 0, 'seen' => (string) $there[$time]?->id];

        return EggSheet::save($this->business, $day, [(string) $flock->id => ['morning' => $row($morning, 'morning', $broken), 'evening' => $row($evening, 'evening')]], (string) $this->user->id);
    }

    /** The code of the refusal of these pages, or null. */
    protected function no(\Closure $do): ?string
    {
        try {
            $do();
        } catch (PoultryException $e) {
            $this->assertNotSame($e->reason, $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** Every page in English: opened, and no word is missing. @param list<string> $urls */
    protected function english(array $urls): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);

        foreach ($urls as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(poultry_[a-z]+|livestock_books|livestock|ui|reports)\.[a-z_]+[a-z_.]*(?=[<"\s])/', (string) preg_replace('#(route|href|action|src|name|id|for)="[^"]*"#', '', $html), $url);
            $this->assertStringContainsString('lang="en"', $html);
        }
    }
}
