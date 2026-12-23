<?php

namespace App\Modules\CityBus\Tests;

use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTicket;
use App\Modules\CityBus\Support\SheetMath;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\WrittenCosts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.03 Rounds with tickets by fare, ticket books, wages as a percent, and fuel that must count once. Added by hand (batch 26). */
class RoundTest extends TestCase
{
    use BusSetup, RefreshDatabase;

    private function draft(array $more = []): BusSheet
    {
        return $this->sheet($more + ['action' => 'draft', 'sum' => '', 'handed' => '', 'costs' => ['conductor_pay' => ['percent' => '10']]]);
    }

    private function roundForm(array $more = []): array
    {
        $route = $this->busRoute(['name' => 'রুট '.Str::random(5)]);

        return $more + ['form' => 'round', 'key' => (string) Str::uuid(), 'route_id' => (string) $route->id, 'out_at' => '০৭:৩০', 'in_at' => '10:15', 'fares' => [['name' => 'পুরো পথ', 'price' => '30.00', 'count' => '৪০'], ['name' => 'ছাত্র', 'price' => '15.00', 'count' => '']]];
    }

    private function bookForm(array $more = []): array
    {
        return $more + ['form' => 'book', 'key' => (string) Str::uuid(), 'book_fare' => '২০', 'first_no' => '১০১', 'last_no' => '২০০', 'returned' => '১০'];
    }

    private function sums(BusSheet $sheet): array
    {
        return SheetMath::of($sheet->fresh(['tickets', 'costs', 'rounds']));
    }

    public function test_rounds_add_up_and_the_wage_follows_the_tickets(): void
    {
        $sheet = $this->draft();
        $form = $this->roundForm();
        $this->post(route('panel.bus_sheets.rounds.store', $sheet), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.bus_sheets.rounds.store', $sheet), $form)->assertSessionHasNoErrors(); // sent twice
        $this->assertSame(['tickets' => 120000, 'count' => 40, 'rounds' => 1, 'costs' => 12000], array_slice($this->sums($sheet), 0, 4));

        $this->post(route('panel.bus_sheets.rounds.store', $sheet), $this->roundForm(['fares' => [], 'round_sum' => '৮০০', 'round_count' => '']))->assertSessionHasNoErrors();
        $this->assertSame([200000, 2, 20000], [($s = $this->sums($sheet))['tickets'], $s['rounds'], $s['costs']]);
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee('০৭:৩০')->assertSee('পুরো পথ');

        $round = $sheet->rounds()->first();
        $this->delete(route('panel.bus_sheets.rounds.destroy', [$sheet, $round]))->assertSessionHasNoErrors();
        $this->assertSame([80000, 1, 8000], [($s = $this->sums($sheet))['tickets'], $s['rounds'], $s['costs']]);

        // Closed with the rounds: the box of one sum stays empty.
        $this->put(route('panel.bus_sheets.update', $sheet), $this->sheetForm(['sum' => '', 'costs' => ['conductor_pay' => ['percent' => '10']], 'handed' => '720']))->assertSessionHasNoErrors();
        $this->assertSame(-80000, $this->balance('4953'));
        $this->post(route('panel.bus_sheets.rounds.store', $sheet), $this->roundForm())->assertSessionHasErrors('sheet');
    }

    public function test_tickets_out_of_a_book_less_what_came_back(): void
    {
        $sheet = $this->draft();
        $this->post(route('panel.bus_sheets.books.store', $sheet), $this->bookForm())->assertSessionHasNoErrors();
        $ticket = BusTicket::query()->sole();
        $this->assertSame([90, 180000], [$ticket->count, $ticket->amount_paisa]);

        $this->post(route('panel.bus_sheets.books.store', $sheet), $this->bookForm(['last_no' => '100']))->assertSessionHasErrors('last_no');
        $this->post(route('panel.bus_sheets.books.store', $sheet), $this->bookForm(['first_no' => '301', 'last_no' => '305', 'returned' => '6']))->assertSessionHasErrors('returned');

        // The same numbers at the same price are not sold twice, also on another day; those given back can be, and so can another series.
        $other = $this->draft(['day' => '2026-12-20']);
        $this->post(route('panel.bus_sheets.books.store', $other), $this->bookForm(['first_no' => '150', 'last_no' => '250']))->assertSessionHasErrors('first_no');
        $this->post(route('panel.bus_sheets.books.store', $other), $this->bookForm(['first_no' => '191', 'last_no' => '250', 'returned' => '0']))->assertSessionHasNoErrors();
        $this->post(route('panel.bus_sheets.books.store', $other), $this->bookForm(['series' => 'খ']))->assertSessionHasNoErrors();
        $this->get(route('panel.bus_sheets.show', $sheet))->assertOk()->assertSee('১০১')->assertSee('১০ ফেরত');

        $this->delete(route('panel.bus_sheets.tickets.destroy', [$other, $ticket]))->assertNotFound();
        $this->delete(route('panel.bus_sheets.tickets.destroy', [$sheet, $ticket]))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sums($sheet)['tickets']);
    }

    private function fill(string $paidBy, string $day = '2026-12-21'): FuelFill
    {
        return Fills::write($this->bus, ['form_key' => (string) Str::uuid(), 'at' => CarbonImmutable::parse($day.' 09:00', 'Asia/Dhaka'), 'kind' => 'diesel', 'qty' => 20000, 'rate' => 10000, 'amount' => null, 'is_full' => true, 'meter_broken' => true, 'value' => null, 'paid_by' => $paidBy, 'payment_account_id' => $this->account('1010'), 'confirm' => true], (string) $this->user->id);
    }

    public function test_fuel_paid_elsewhere_is_asked_about_before_it_counts_again(): void
    {
        $this->fill('now');
        $form = $this->sheetForm(['costs' => ['fuel' => ['amount' => '2000']], 'handed' => '8000']);
        $this->get(route('panel.bus_sheets.create', ['vehicle' => $this->bus->id, 'day' => '2026-12-21']))->assertOk()->assertSee('আগেই খরচে লেখা আছে');
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasErrors('fuel_ok');
        $this->post(route('panel.bus_sheets.store'), $form + ['fuel_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(400000, $this->money($this->bus)['cost']);
    }

    public function test_fuel_the_driver_paid_is_linked_to_the_line_of_the_sheet(): void
    {
        $fill = $this->fill('driver');
        $form = $this->sheetForm(['costs' => ['fuel' => ['amount' => '2000'], 'toll' => ['amount' => '100']], 'handed' => '7900', 'fuel_fill_id' => (string) $fill->id]);
        $this->get(route('panel.bus_sheets.create', ['vehicle' => $this->bus->id, 'day' => '2026-12-21']))->assertOk()->assertSee((string) $fill->id);
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasNoErrors();
        $sheet = BusSheet::query()->firstOrFail();
        $fill->refresh();
        $this->assertSame((string) $sheet->voucher_id, (string) $fill->voucher_id);
        $this->assertTrue($fill->isInBooks());
        $this->assertSame(210000, $this->money($this->bus)['cost']);
        $this->get(route('panel.fuel_logs.show', $fill))->assertOk();
        $this->get(route('panel.vouchers.show', $sheet->voucher))->assertOk();

        // Opened again, the fuel is free and can be named once more.
        $this->reopenSheet($sheet);
        $this->assertTrue($fill->fresh('voucher')->mayLink());
        $this->put(route('panel.bus_sheets.update', $sheet), $form)->assertSessionHasNoErrors();
        $this->assertSame((string) $sheet->refresh()->voucher_id, (string) $fill->refresh()->voucher_id);
    }

    public function test_the_fuel_book_offers_the_fuel_of_a_sheet_but_not_its_toll(): void
    {
        $this->sheet(['costs' => ['fuel' => ['amount' => '2000'], 'terminal' => ['amount' => '300']], 'handed' => '7700']);
        $lines = WrittenCosts::near($this->business, $this->bus, '2026-12-21');
        $this->assertSame([[200000, 'bus_day']], $lines->map(fn ($l) => [$l->amount, $l->type])->all());
        $this->assertNotNull(WrittenCosts::twin($this->business, $this->bus, '2026-12-21', 'diesel', '20.000', 200000, true));
    }
}
