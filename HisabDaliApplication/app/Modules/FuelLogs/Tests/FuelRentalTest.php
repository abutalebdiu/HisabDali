<?php

namespace App\Modules\FuelLogs\Tests;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Rentals\Support\Profit;
use App\Modules\Rentals\Tests\RentalTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.02 with M39.01: fuel of a rented vehicle that the owner pays is a cost of the rental once. Added by hand (batch 25). */
class FuelRentalTest extends TestCase
{
    use RefreshDatabase;
    use RentalTestSetup;

    public function test_fuel_of_a_rental_is_a_cost_of_it_once(): void
    {
        $this->switchOn($this->business, ['M40']);
        $rental = $this->wentAndCame($this->booking(['fuel_by' => 'owner']));
        $form = fn (array $more) => $more + ['form_key' => (string) Str::uuid(), 'asset_id' => (string) $this->car->getKey(), 'kind' => 'octane', 'full' => '1', 'meter_broken' => '1', 'filled_on' => '2026-12-25', 'filled_time' => '08:00', 'operation_id' => (string) $rental->getKey()];
        $this->get(route('panel.fuel_logs.create', ['asset' => $this->car->getKey()]))->assertOk()->assertSee('value="'.$rental->getKey().'"', false);
        $this->post(route('panel.fuel_logs.store'), $form(['qty' => '10', 'amount' => '1200', 'paid_by' => 'now', 'payment_account_id' => $this->cash()]))->assertSessionHasNoErrors();
        $this->assertSame(120000, Profit::of($rental)['cost']);
        // One written on the page of the rental is named, not written again.
        $heading = (string) VoucherLine::query()->where('line_kind', 'account')->value('account_id');
        Profit::cost($rental, $heading, 50000, $this->cash(), '2026-12-24', (string) Str::uuid(), (string) $this->user->getKey(), 'অকটেন');
        $line = VoucherLine::query()->where('line_kind', 'account')->where('amount_paisa', 50000)->value('id');
        $this->post(route('panel.fuel_logs.store'), ['operation_id' => 'auto', 'filled_on' => '2026-12-24'] + $form(['qty' => '4', 'paid_by' => 'written', 'voucher_line_id' => $line]))->assertSessionHasNoErrors();
        $this->assertSame([170000, 2, 2], [Profit::of($rental)['cost'], Voucher::query()->where('voucher_type', 'expense')->count(), FuelFill::query()->where('operation_id', $rental->getKey())->count()]);
        // One that has not gone out yet takes none.
        $next = $this->booking(['from_at' => $this->at('2026-12-28 09:00'), 'to_at' => $this->at('2026-12-29 09:00')]);
        $this->post(route('panel.fuel_logs.store'), ['operation_id' => (string) $next->getKey()] + $form(['qty' => '5', 'amount' => '600', 'paid_by' => 'now', 'payment_account_id' => $this->cash()]))->assertSessionHasErrors('operation_id');
    }
}
