<?php

namespace App\Modules\BrickDadons\Tests;

use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\WorkWages\Tests\CountsQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72 A kiln with many sardars, rounds, costs and money given ahead. Added by hand (batch 42). */
class KilnManyRowsTest extends TestCase
{
    use CountsQueries;
    use DadonSetup;
    use RefreshDatabase;

    private int $n = 0;

    private function rows(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->n++;
            $party = (string) $this->sardar('Team '.$this->n)->party_id;
            $this->give($party, 1000);
            $this->give((string) $this->kalam->party_id, 100);
            $key = fn () => ['form_key' => (string) Str::uuid(), 'day' => '2027-01-10', 'party_id' => $party];
            KilnWork::made($this->season, $key() + ['qty' => 1000], $this->by);
            $lot = KilnWork::load($this->season, $key() + ['qty' => 500], $this->by);
            KilnWork::out($lot, $key() + ['good' => 200, 'broken' => 0], $this->by);
            $this->earn($party, 500);
            $this->settle($party, ['off' => 100]);
            Costs::write($this->business, $this->season, ['form_key' => (string) Str::uuid(), 'kind' => 'soil', 'paisa' => 1000, 'day' => '2027-01-10', 'pay' => 'owed', 'who' => 'Soil '.$this->n, 'lot' => (string) $lot->id], $this->by);
        }
    }

    public function test_lists_of_a_kiln(): void
    {
        $this->rows(2);
        $season = fn (?string $tab) => route('panel.brick_seasons.show', array_filter(['season' => $this->season, 'tab' => $tab]));
        $kalam = (string) $this->kalam->party_id;
        $this->asksNoMoreWith([
            route('panel.brick_seasons.index'), ...array_map($season, [null, 'months', 'lots', 'people', 'raws']), ...array_map(fn (string $n) => route('panel.brick_seasons.'.$n), ['raw', 'load', 'out']),
            route('panel.brick_costs.index'), route('panel.brick_costs.report'), route('panel.brick_costs.report', ['by' => 'lots']), route('panel.brick_costs.create'), route('panel.brick_dadons.index'), route('panel.brick_dadons.report'), route('panel.brick_dadons.give'),
            route('panel.brick_dadons.person', $kalam), route('panel.brick_dadons.settle', $kalam), route('panel.brick_sardars.index'), route('panel.brick_sardars.show', $this->kalam), route('panel.brick_deals.create'),
            ...array_map(fn (string $n) => route('panel.brick_wages.'.$n), ['index', 'work', 'attendance', 'reckon', 'pay', 'report']), route('panel.loans.index'), route('panel.vouchers.index'), route('panel.home'),
        ], fn () => $this->rows(8));
    }
}
