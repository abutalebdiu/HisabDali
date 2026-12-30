<?php

namespace App\Modules\FishDaily\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Units;
use App\Modules\Livestock\Tests\LivestockSetup;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M85.03 A fish farm (without M30) with two ponds for the tests of the daily pages. Added by hand (batch 47). */
trait FishDailySetup
{
    use LivestockSetup;

    protected string $today = '2026-12-22';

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

    protected function water(string $name, float $decimals = 0): LivestockUnit
    {
        return Units::create($this->business, ['form_key' => (string) Str::uuid(), 'form' => 'pond', 'kind' => 'fish', 'name' => $name, 'got' => 'had', 'got_on' => '2026-11-01', 'ownership' => 'own', 'water_area' => $decimals ?: null], (string) $this->user->id);
    }

    protected function fish(string $name = 'বড় পুকুর', float $decimals = 33, array $data = []): LivestockBatch
    {
        return $this->cycle($this->water($name, $decimals), $data);
    }

    /** @param array<string, array<string, mixed>> $rows @param array<string, mixed> $more */
    protected function sheet(array $rows, array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.fish_daily.index'))->post(route('panel.fish_daily.store'), $more + ['day' => $this->today, 'rows' => $rows]);
    }

    /** @return Collection<int, LivestockRecord> what stands of this kind */
    protected function there(string $kind, ?LivestockBatch $batch = null): Collection
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('kind', $kind)->when($batch, fn ($q) => $q->where('livestock_batch_id', $batch->getKey()))->orderBy('line_no')->get();
    }
}
