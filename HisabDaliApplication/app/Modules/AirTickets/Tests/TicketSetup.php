<?php

namespace App\Modules\AirTickets\Tests;

use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Support\TicketException;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\Parties\Models\Party;
use App\Modules\Travellers\Tests\TravelSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M44.04 A travel agency with an airline and a consolidator for the tests of air tickets. Added by hand (batch 27). */
trait TicketSetup
{
    use TravelSetup;

    protected Airline $biman;

    /** The consolidator tickets are bought from. */
    protected Party $portal;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpTravel();
        $this->biman = Airline::create(['name' => 'Biman Bangladesh Airlines', 'code' => 'BG']);
        $this->portal = $this->travelCustomer('স্কাই পোর্টাল', null, 'supplier');
    }

    /**
     * A sale: rows of [name, price, cost] in taka; by default to রহিম on account.
     *
     * @param  list<array{0: string, 1: int, 2: int, 3?: string}>  $rows  the fourth is a ticket number
     */
    protected function sell(array $rows, array $data = [], bool $walkIn = false): AirTicketSale
    {
        return Tickets::sell($this->agency, $walkIn ? null : $this->rahim, $data + $this->sale($rows), $this->me())['sale'];
    }

    /** @return array<string, mixed> */
    protected function sale(array $rows): array
    {
        return [
            'form_key' => (string) Str::uuid(), 'supplier_id' => (string) $this->portal->id, 'airline_id' => (string) $this->biman->id, 'kind' => 'return', 'from_place' => 'ঢাকা', 'to_place' => 'জেদ্দা', 'pnr' => 'ABC123',
            'issued_on' => '2026-12-23', 'departs_on' => '2026-12-28', 'returns_on' => '2027-01-15', 'payments' => [],
            'tickets' => array_map(fn (array $r) => ['name' => $r[0], 'price_paisa' => $r[1] * 100, 'cost_paisa' => $r[2] * 100, 'ticket_number' => $r[3] ?? null], $rows),
        ];
    }

    /** What the form of the page sends for one ticket. @return array<string, mixed> */
    protected function form(array $more = []): array
    {
        return array_replace(['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->rahim->id, 'supplier_id' => (string) $this->portal->id, 'airline_id' => (string) $this->biman->id, 'kind' => 'one_way', 'from_place' => 'ঢাকা', 'to_place' => 'দুবাই',
            'issued_on' => '2026-12-23', 'departs_on' => '2026-12-30', 'tickets' => [['name' => 'ABDUL KARIM', 'price' => '৫০,০০০', 'cost' => '৪৭০০০', 'ticket_number' => '৯৯৭-১২৩৪৫৬৭৮৯০']], 'payments' => [['account_id' => $this->cash(), 'amount' => '২০০০০']]], $more);
    }

    protected function me(): string
    {
        return (string) $this->agencyOwner->id;
    }

    protected function cash(): string
    {
        return (string) DB::table('accounts')->where('business_id', $this->agency->id)->where('code', '1010')->value('id');
    }

    /** Debit less credit of an account, in taka. */
    protected function balance(string $code, ?Party $party = null): int
    {
        return intdiv((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->agency->id)->where('a.code', $code)->when($party, fn ($q) => $q->where('l.party_id', $party->id))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as net')->value('net'), 100);
    }

    /** Refund of a ticket in taka. @return array<string, mixed> */
    protected function refundData(int $airline, int $charge = 0, int $own = 0, int $money = 0, array $more = []): array
    {
        return $more + ['airline' => $airline * 100, 'charge' => $charge * 100, 'own' => $own * 100, 'money' => $money * 100, 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid(), 'reason' => 'যাত্রা বাতিল'];
    }

    /** @return array<string, mixed> */
    protected function changeData(int $cost, int $price, array $more = []): array
    {
        return $more + ['departs_on' => '2027-01-05', 'returns_on' => '2027-01-20', 'ticket_number' => null, 'cost' => $cost * 100, 'price' => $price * 100, 'payments' => [], 'form_key' => (string) Str::uuid(), 'reason' => null];
    }

    protected function refused(\Closure $do): string
    {
        try {
            $do();
        } catch (TicketException $e) {
            $this->assertStringNotContainsString('air_tickets.', $e->userMessage());

            return $e->reason;
        }

        $this->fail('nothing was refused');
    }
}
