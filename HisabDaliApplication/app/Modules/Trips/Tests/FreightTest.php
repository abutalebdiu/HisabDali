<?php

namespace App\Modules\Trips\Tests;

use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Support\Freight;
use Tests\TestCase;

/** M39.04 The freight of a load to the paisa. Added by hand (batch 24). */
class FreightTest extends TestCase
{
    public function test_weight_times_rate_is_rounded_once(): void
    {
        foreach ([
            ['trip', 4500000, null, null, 4500000],
            ['trip', 4500000, 'ton', '12.5', 4500000],
            ['ton', 120050, 'ton', '12.345', 1482017], // 12.345 x 1200.50 = 14820.1725
            ['ton', 120000, 'kg', '12345', 1481400],
            ['kg', 255, 'ton', '1.001', 255255],
            ['maund', 5000, 'ton', '10', 1250000], // 250 maund
            ['ton', 100000, 'maund', '25', 100000],
            ['maund', 3333, 'kg', '60', 5000], // 1.5 maund x 33.33 = 49.995
            ['kg', 1, 'kg', '0.499', 0],
            ['kg', 1, 'kg', '0.5', 1],
            ['ton', 10000000000, 'kg', '99999.999', 999999990000],
            ['ton', 120000, 'ton', null, null],
        ] as [$rateUnit, $rate, $unit, $weight, $want]) {
            $this->assertSame($want, Freight::sum($rateUnit, $rate, $unit, $weight), implode(' ', [$rateUnit, $rate, $unit, $weight]));
        }
    }

    public function test_which_weight_is_paid_for_and_what_is_short(): void
    {
        $load = new TripLoad;
        $load->forceFill(['rate_unit' => 'ton', 'rate_paisa' => 100000, 'weight_unit' => 'ton', 'weight_loaded' => '10', 'weight_unloaded' => null, 'weigh_by' => 'unloaded']);
        $this->assertSame([null, 1000000, 10.0, null], [Freight::of($load), Freight::guess($load), Freight::tons($load), Freight::short($load)]);
        $load->forceFill(['weight_unloaded' => '9.75']);
        $this->assertSame([975000, 9.75, '0.250'], [Freight::of($load), Freight::tons($load), Freight::short($load)]);
        $load->forceFill(['weigh_by' => 'loaded']);
        $this->assertSame([1000000, 10.0], [Freight::of($load), Freight::tons($load)]);
    }
}
