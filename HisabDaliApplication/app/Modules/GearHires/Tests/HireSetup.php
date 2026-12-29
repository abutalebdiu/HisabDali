<?php

namespace App\Modules\GearHires\Tests;

use App\Modules\EventBookings\Tests\EventSetup;
use App\Modules\EventGears\Models\EventGear;
use App\Modules\EventGears\Support\Gears;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Support\HireMoney;
use App\Modules\GearHires\Support\Hires;
use Illuminate\Support\Str;

/** M68.05 A decorator with 600 chairs (৳7 a day, ৳450 when one is missing), 40 tables (৳60 a day) and 3 pandals (৳12,000 for an event). On top of EventSetup: 29 December 2026. Added by hand (batch 41). */
trait HireSetup
{
    use EventSetup;

    protected EventGear $chair;

    protected EventGear $table;

    protected EventGear $pandal;

    protected function setUpGears(): void
    {
        $this->setUpEvents();
        $this->chair = Gears::save($this->centre, null, ['name' => 'চেয়ার', 'kind' => 'chair', 'unit' => 'piece', 'have' => 600, 'day_paisa' => 700, 'event_paisa' => null, 'worth_paisa' => 45000, 'sort' => 1], $this->by);
        $this->table = Gears::save($this->centre, null, ['name' => 'টেবিল', 'kind' => 'table', 'unit' => 'piece', 'have' => 40, 'day_paisa' => 6000, 'event_paisa' => null, 'worth_paisa' => null, 'sort' => 2], $this->by);
        $this->pandal = Gears::save($this->centre, null, ['name' => 'প্যান্ডেল', 'kind' => 'pandal', 'unit' => 'set', 'have' => 3, 'day_paisa' => null, 'event_paisa' => 1200000, 'worth_paisa' => null, 'sort' => 3], $this->by);
    }

    /** 200 chairs and 20 tables from 10 to 12 January, two days: ৳5,200. @param array<string, mixed> $more */
    protected function hire(array $more = []): GearHire
    {
        return Hires::create($this->centre, $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->hasan->id, 'out_on' => '2027-01-10', 'back_on' => '2027-01-12', 'own_price' => true, 'lines' => [(string) $this->chair->id => ['qty' => 200, 'rent_by' => 'day'], (string) $this->table->id => ['qty' => 20, 'rent_by' => 'day']]], $this->by);
    }

    /** @return array<string, mixed> */
    protected function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid()];
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }

    /** Out since 26 December, to come back on 28 December. @param array<string, mixed> $more */
    protected function gone(array $more = []): GearHire
    {
        $hire = $this->hire($more + ['out_on' => '2026-12-26', 'back_on' => '2026-12-28']);

        return Hires::giveOut($hire, [], '2026-12-26', $this->by);
    }

    /** The id of the line of a thing. */
    protected function lineOf(GearHire $hire, EventGear $gear): string
    {
        return (string) $hire->lines()->where('gear_id', $gear->id)->value('id');
    }

    /** What the pages say of all hires is what the books say: 1100 and 2140. */
    protected function assertBooks(): void
    {
        $sum = $held = 0;

        foreach (HireMoney::figuresOf($this->centre, Hires::query($this->centre)->get()) as $m) {
            $sum += $m['billed'] - $m['paid'];
            $held += $m['deposit'];
        }

        $this->assertSame([$this->owed(), -$this->balance('2140')], [$sum, $held]);
    }
}
