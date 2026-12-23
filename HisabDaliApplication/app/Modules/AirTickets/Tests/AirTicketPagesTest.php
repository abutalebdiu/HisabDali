<?php

namespace App\Modules\AirTickets\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\AirTickets\Database\Seeders\AirTicketDemoSeeder;
use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Support\TicketChanges;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\TravelPackages\Database\Seeders\TravelDemoSeeder;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.04 The pages of air tickets: selling, lists, one sale, refund, other days, suppliers, the report; who may do and see what. Added by hand (batch 27). */
class AirTicketPagesTest extends TestCase
{
    use RefreshDatabase;
    use TicketSetup;

    public function test_a_ticket_is_sold_with_bangla_digits(): void
    {
        $this->get(route('panel.air_tickets.create', ['party' => $this->rahim->id]))->assertOk()->assertSee(__('air_tickets.form.agency_rule'));
        $this->post(route('panel.air_tickets.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('panel.air_tickets.show', $sale = AirTicketSale::query()->firstOrFail()));

        $ticket = $sale->tickets->first();
        $this->assertSame(['ABDUL KARIM', '9971234567890', 5000000, 4700000], [$ticket->name, $ticket->ticket_number, $ticket->price_paisa, $ticket->cost_paisa]);
        $this->assertSame([20000, 30000], [$this->balance('1010'), $this->balance('1100', $this->rahim)]);
        $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee('9971234567890')->assertSee('৳৪৭,০০০')->assertSee('৳৩,০০০')->assertSee(__('air_tickets.one.take_money'));
        $this->get(route('panel.collections.create', ['party' => $this->rahim->id]))->assertOk();
    }

    public function test_a_family_new_names_and_parts_of_the_price(): void
    {
        $form = $this->form(['party_id' => null, 'new_name' => 'সুমন মিয়া', 'new_mobile' => '০১৭১১৯৯৯৮৮৮', 'supplier_id' => null, 'supplier_name' => 'নতুন ট্রাভেলস', 'airline_id' => null, 'airline_name' => 'Novoair', 'payments' => [['account_id' => $this->cash(), 'amount' => '0']],
            'tickets' => [['name' => 'SUMON', 'price' => '10000', 'fare' => '8000', 'tax' => '১৫০০', 'commission' => '400'], ['name' => 'RINA'], ['name' => '', 'price' => '', 'cost' => '']]]);
        $this->post(route('panel.air_tickets.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.air_tickets.store'), $form)->assertSessionHasNoErrors();

        $sale = AirTicketSale::query()->sole();
        $this->assertSame([[1000000, 910000, 800000], [1000000, 910000, 800000]], $sale->tickets->map(fn ($t) => [$t->price_paisa, $t->cost_paisa, $t->fare_paisa])->all());
        $this->assertSame(['সুমন মিয়া', 'নতুন ট্রাভেলস', 'Novoair'], [$sale->party->name, $sale->supplier->name, $sale->airline->name]);
        $this->assertContains('supplier', $sale->supplier->roleKeys());
        $this->assertSame(2, Airline::query()->count());

        // Fare and a buying price that do not agree.
        $this->post(route('panel.air_tickets.store'), $this->form(['tickets' => [['name' => 'SUMON', 'price' => '10000', 'cost' => '9000', 'fare' => '8000', 'tax' => '1500']]]))->assertSessionHasErrors('tickets.0.cost');
    }

    public function test_one_more_traveller_keeps_what_was_typed(): void
    {
        $this->post(route('panel.air_tickets.more'), $this->form())->assertRedirect();
        $this->get(route('panel.air_tickets.create'))->assertOk()->assertSee('ABDUL KARIM')->assertSee('tickets[1][name]', false)->assertDontSee('tickets[2][name]', false);
        $this->assertSame(0, AirTicketSale::query()->count());
    }

    public function test_what_the_form_refuses(): void
    {
        $post = fn (array $more) => $this->from(route('panel.air_tickets.create'))->post(route('panel.air_tickets.store'), $this->form($more));

        $post(['tickets' => []])->assertSessionHasErrors('tickets.0.name');
        $post(['issued_on' => '2026-12-24'])->assertSessionHasErrors('issued_on');
        $post(['kind' => 'return', 'returns_on' => '2026-12-29'])->assertSessionHasErrors('returns_on');
        $post(['supplier_id' => null])->assertSessionHasErrors('supplier_id');
        $post(['tickets' => array_fill(0, 10, ['name' => 'X'])])->assertSessionHasErrors('tickets');
        $post(['tickets' => [['name' => 'X', 'price' => '100', 'cost' => '200']]])->assertSessionHasErrors('below_ok');
        $this->followingRedirects()->from(route('panel.air_tickets.create'))->post(route('panel.air_tickets.store'), $this->form(['tickets' => [['name' => 'X', 'price' => '100', 'cost' => '200']]]))->assertOk()->assertSee(__('air_tickets.form.below_ok'));
        $this->followRedirects = false;
        $post(['tickets' => [['name' => 'X', 'price' => '100', 'cost' => '200']], 'below_ok' => '1'])->assertSessionHasNoErrors();
        // Nothing owed without a name in the books.
        $post(['party_id' => null])->assertSessionHas('error');
        $this->assertSame(1, AirTicketSale::query()->count());
    }

    public function test_the_lists(): void
    {
        $soon = $this->sell([['SOON PERSON', 50000, 47000, '111']]);
        $late = $this->sell([['LATE PERSON', 30000, 28000]], ['departs_on' => '2027-02-01', 'returns_on' => '2027-02-10', 'issued_on' => '2026-12-20', 'pnr' => 'ZZZ999', 'auto_pay' => true, 'payments' => [['account_id' => $this->cash()]]]);
        $see = fn (array $query, string $yes, ?string $no) => tap($this->get(route('panel.air_tickets.index', $query))->assertOk()->assertSee($yes), fn ($page) => $no === null ?: $page->assertDontSee($no));

        $see([], 'SOON PERSON', null)->assertSee('LATE PERSON');
        $see(['show' => 'day', 'day' => '2026-12-20'], 'LATE PERSON', 'SOON PERSON');
        $see(['show' => 'soon'], 'SOON PERSON', 'LATE PERSON');
        $see(['show' => 'unpaid'], 'SOON PERSON', 'LATE PERSON')->assertSee(__('air_tickets.due', ['sum' => '৳৫০,০০০']));
        $see(['q' => 'zzz9'], 'LATE PERSON', 'SOON PERSON');
        $see(['q' => '111'], 'SOON PERSON', 'LATE PERSON');
        $see(['show' => 'back'], __('air_tickets.none'), 'SOON PERSON');
        TicketChanges::refund($late->tickets->first(), $this->refundData(20000), $this->me());
        $see(['show' => 'back'], 'LATE PERSON', 'SOON PERSON');
        $this->travelClock('2027-01-10 09:00');
        // On the way back.
        $see(['show' => 'soon'], 'SOON PERSON', 'LATE PERSON');
        $this->assertNotNull($soon);
    }

    public function test_a_refund_is_shown_line_by_line_and_then_written(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]], ['auto_pay' => true, 'payments' => [['account_id' => $this->cash()]]]);
        $ticket = $sale->tickets->first();

        $this->get(route('panel.air_tickets.refund', $ticket))->assertOk()->assertDontSee(__('air_tickets.refund.save'));
        $this->get(route('panel.air_tickets.refund', [$ticket, 'airline' => '৪০,০০০', 'charge' => '1000', 'own' => '3000']))->assertOk()->assertSee('৳৪২,০০০')->assertSee(__('air_tickets.refund.from_earned'))->assertSee(__('air_tickets.refund.save'));
        $this->get(route('panel.air_tickets.refund', [$ticket, 'airline' => '48000']))->assertOk()->assertSee(__('air_tickets.errors.airline_over'));
        $this->get(route('panel.air_tickets.refund', [$ticket, 'airline' => 'abc']))->assertOk()->assertSee(__('air_tickets.errors.typed'));

        $form = ['form_key' => (string) Str::uuid(), 'airline' => '40000.00', 'charge' => '1000', 'own' => '3000', 'money' => '৪২০০০', 'account_id' => $this->cash(), 'reason' => 'যাত্রা বাতিল'];
        $this->post(route('panel.air_tickets.refund.store', $ticket), ['account_id' => null] + $form)->assertSessionHasErrors('account_id');
        $this->post(route('panel.air_tickets.refund.store', $ticket), ['money' => '42001'] + $form)->assertSessionHasErrors('money');
        $this->post(route('panel.air_tickets.refund.store', $ticket), $form)->assertRedirect(route('panel.air_tickets.show', $sale))->assertSessionHas('success', __('air_tickets.done.refund', ['sum' => '৳৪২,০০০.০০']));
        $this->post(route('panel.air_tickets.refund.store', $ticket), $form)->assertSessionHasNoErrors();
        $this->assertSame(8000, $this->balance('1010'));

        $page = $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee(__('air_tickets.states.refunded'))->assertSee(__('air_tickets.undo.save'));
        $page->assertSee('৳১,০০০');
        $this->post(route('panel.air_tickets.undo', $ticket->events()->first()), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.air_tickets.undo', $ticket->events()->first()), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(50000, $this->balance('1010'));
    }

    public function test_void_and_other_days_from_the_pages(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]], ['payments' => [['account_id' => $this->cash(), 'amount' => '5000']]]);
        $ticket = $sale->tickets->first();

        $this->get(route('panel.air_tickets.change', $ticket))->assertOk();
        $this->post(route('panel.air_tickets.change.store', $ticket), ['form_key' => (string) Str::uuid(), 'departs_on' => '2027-01-02', 'returns_on' => '2027-01-15', 'cost' => '৫০০', 'price' => '৭০০', 'payments' => [['account_id' => $this->cash(), 'amount' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([5700, '2027-01-02'], [$this->balance('1010'), $ticket->refresh()->departs_on->toDateString()]);
        $this->post(route('panel.air_tickets.void', $ticket), ['reason' => 'গ্রাহক যাবেন না বললেন'])->assertSessionHas('error', __('air_tickets.errors.events_first'));
        $this->post(route('panel.air_tickets.undo', $ticket->events()->first()), ['reason' => 'তারিখ আগেরটাই থাকবে'])->assertSessionHasNoErrors();

        $this->travelClock('2026-12-25 09:00');
        $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee(__('air_tickets.void.mistake_title'));
        $this->post(route('panel.air_tickets.void', $ticket), ['reason' => 'গ্রাহক যাবেন না বললেন'])->assertSessionHasErrors('mistake');
        $this->post(route('panel.air_tickets.void', $ticket), ['reason' => 'ভুল গ্রাহকের নামে লেখা', 'mistake' => '1'])->assertSessionHas('success', __('air_tickets.done.void').' '.__('air_tickets.done.hand_back', ['sum' => '৳৫,০০০.০০']));
        $this->assertSame(0, $this->balance('1010'));
        $this->get(route('panel.air_tickets.refund', $ticket))->assertNotFound();
        $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee(__('air_tickets.states.void'));
        $this->get(route('panel.air_tickets.print', $sale))->assertOk();
    }

    /** Numbers of one ticket that nobody without the right may meet: buying price, its parts, profit, and what the airline gave back. */
    public function test_the_buying_price_is_nowhere_without_the_right(): void
    {
        // The receipt carries the owner's mobile: a random one may hold one of the sums below.
        $this->agencyOwner->forceFill(['mobile' => '+8801700000000'])->save();
        $data = $this->sale([['A A', 50123, 47045]]);
        $data['tickets'][0] += ['fare_paisa' => 4000000, 'tax_paisa' => 704500, 'commission_paisa' => 0];
        $sale = Tickets::sell($this->agency, $this->rahim, $data, $this->me())['sale'];
        TicketChanges::change($sale->tickets->first(), $this->changeData(611, 822), $this->me());
        $secret = ['৪৭,০৪৫', '47045', '৩,০৭৮', '৪০,০০০', '৭,০৪৫', '৬১১', '৪৭,৬৫৬', $sale->voucher->number, __('air_tickets.one.cost'), __('air_tickets.one.profit')];

        $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee('৳৪৭,৬৫৬')->assertSee($secret[9]);

        foreach (['data_entry', 'viewer'] as $role) {
            $this->asAgencyStaff($role);
            foreach ([route('panel.air_tickets.index'), route('panel.air_tickets.show', $sale), route('panel.air_tickets.print', $sale)] as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                foreach ($secret as $i => $word) {
                    // The receipt carries the number of its voucher, nothing else.
                    $i === 7 ?: $this->assertStringNotContainsString($word, $html, "$role $page");
                }
            }
            foreach (['panel.air_tickets.suppliers', 'panel.air_tickets.report'] as $page) {
                $this->get(route($page))->assertForbidden();
            }
            $this->get(route('panel.air_tickets.supplier', $this->portal))->assertForbidden();
            $this->get(route('panel.vouchers.show', $sale->voucher_id))->assertStatus($this->get(route('panel.vouchers.show', $sale->voucher_id))->status() === 404 ? 404 : 403);
            $this->post(route('panel.air_tickets.void', $sale->tickets->first()), ['reason' => 'গ্রাহক যাবেন না বললেন'])->assertForbidden();
            $this->get(route('panel.air_tickets.refund', $sale->tickets->first()))->assertForbidden();
        }

        // Who enters tickets types the buying price and does not meet it again.
        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.air_tickets.create'))->assertOk()->assertSee(__('air_tickets.form.cost_hidden'));
        $this->followingRedirects()->post(route('panel.air_tickets.store'), $this->form(['tickets' => [['name' => 'B B', 'price' => '9000', 'cost' => '8765']]]))->assertOk()->assertSee('৳৯,০০০')->assertDontSee('৮,৭৬৫')->assertDontSee('8765');
        // The viewer does not sell.
        $this->asAgencyStaff('viewer');
        $this->get(route('panel.air_tickets.create'))->assertForbidden();
        $this->post(route('panel.air_tickets.store'), $this->form())->assertForbidden();
    }

    public function test_who_refunds_without_the_cost_right_sees_no_profit(): void
    {
        $sale = $this->sell([['A A', 50123, 47045]]);
        $role = Role::query()->where('business_id', $this->agency->id)->where('key', 'data_entry')->firstOrFail();
        $user = $this->asAgencyStaff('data_entry');
        $role->permissions()->create(['permission' => 'service.travel.ticket.manage']);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->agency);

        $this->get(route('panel.air_tickets.refund', [$sale->tickets->first(), 'airline' => '40000', 'own' => '3500']))->assertOk()->assertSee('৳৪৩,৫০০')->assertDontSee('৩,০৭৮')->assertDontSee('৪৭,০৪৫')->assertDontSee(__('air_tickets.refund.from_loss'));
    }

    public function test_the_receipt_has_the_agency_its_registration_and_the_real_price(): void
    {
        $sale = $this->sell([['A A', 50000, 47000, '111']]);
        $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee(TravelSettings::warnings($this->agency)[0]);
        $this->get(route('panel.air_tickets.print', $sale))->assertOk()->assertDontSee(TravelSettings::warnings($this->agency)[0]);

        TravelSettings::save($this->agency, ['agency_no' => 'TA-778', 'agency_until' => '2029-01-01']);
        $this->get(route('panel.air_tickets.print', $sale))->assertOk()->assertSee('TA-778')->assertSee($this->agency->name)->assertSee('৳৫০,০০০')->assertDontSee('৪৭,০০০');
        $page = $this->get(route('panel.air_tickets.show', $sale))->assertOk()->assertSee('TA-778');
        $this->assertSame([], TravelSettings::warnings($this->agency->refresh()));
        $page->assertSee(__('air_tickets.receipt.price').': ৳৫০,০০০');
    }

    public function test_a_supplier_his_tickets_ticks_and_excel(): void
    {
        $sale = $this->sell([['A A', 50000, 47000, '111'], ['B B', 50000, 47000, '222']]);
        $ids = $sale->tickets->map(fn ($t) => (string) $t->id)->all();
        $url = route('panel.air_tickets.supplier', [$this->portal, 'period' => 'this_month']);

        $this->get(route('panel.air_tickets.suppliers'))->assertOk()->assertSee('স্কাই পোর্টাল')->assertSee('৳৯৪,০০০');
        $this->get($url)->assertOk()->assertSee('111')->assertSee('222')->assertSee(route('panel.supplier_payments.create', ['party' => $this->portal->id]));
        $this->get(route('panel.supplier_payments.create', ['party' => $this->portal->id]))->assertOk();
        $this->post(route('panel.air_tickets.match', $this->portal), ['shown' => $ids, 'matched' => [$ids[0]]])->assertSessionHas('success');
        $this->assertNotNull(AirTicket::query()->find($ids[0])->matched_at);
        $this->get($url.'&open=1')->assertOk()->assertSee('222')->assertDontSee('>111<', false);
        $this->get($url.'&export=csv')->assertOk();
        $this->get($url.'&export=xlsx')->assertOk();
        $this->get($url.'&export=pdf')->assertOk()->assertSee('111')->assertSee('স্কাই পোর্টাল');
        // Nobody tickets were bought from.
        $this->get(route('panel.air_tickets.supplier', $this->rahim))->assertNotFound();

        foreach (['month', 'airline', 'seller'] as $by) {
            $this->get(route('panel.air_tickets.report', ['by' => $by, 'period' => 'this_month']))->assertOk()->assertSee('৳৬,০০০');
        }
        $this->get(route('panel.air_tickets.report', ['period' => 'this_month', 'export' => 'csv']))->assertOk();
    }

    public function test_another_agency_sees_nothing_of_it(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]]);
        $ticket = $sale->tickets->first();
        $event = TicketChanges::change($ticket, $this->changeData(0, 0), $this->me())['event'];
        ['user' => $user, 'business' => $other] = $this->signInOwner('travel');
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $other->id]);

        foreach ([['show', $sale], ['print', $sale], ['refund', $ticket], ['change', $ticket], ['supplier', $this->portal]] as [$page, $of]) {
            $this->get(route('panel.air_tickets.'.$page, $of))->assertNotFound();
        }
        $this->post(route('panel.air_tickets.void', $ticket), ['reason' => 'গ্রাহক যাবেন না বললেন'])->assertNotFound();
        $this->post(route('panel.air_tickets.undo', $event), ['reason' => 'গ্রাহক যাবেন না বললেন'])->assertNotFound();
        $this->get(route('panel.air_tickets.index'))->assertOk()->assertDontSee('A A');
        $this->assertSame('issued', AirTicket::query()->withoutGlobalScope('business')->find($ticket->id)->state);
    }

    public function test_the_pages_stand_only_behind_the_module(): void
    {
        $this->travelModule('M44', false);
        $this->asAgencyOwner();
        $status = $this->get(route('panel.air_tickets.index'))->status();
        $this->assertContains($status, [302, 403, 404]);
    }

    public function test_the_voucher_page_leads_to_the_ticket(): void
    {
        $sale = $this->sell([['A A', 50000, 47000]]);
        $this->get(route('panel.vouchers.show', $sale->voucher_id))->assertOk()->assertSee(route('panel.air_tickets.show', $sale));
        $this->post(route('panel.vouchers.reverse', $sale->voucher_id), ['reason' => 'পুরোটা ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame('void', $sale->tickets()->first()->state);
    }

    public function test_every_page_in_english_has_all_its_words(): void
    {
        $sale = $this->sell([['A A', 50000, 47000, '111']]);
        TicketChanges::refund($sale->tickets->first(), $this->refundData(1000, 100, 50, 0, ['part' => true]), $this->me());
        $ticket = $sale->tickets->first();
        $this->withSession(['locale' => 'en']);
        $pages = [route('panel.air_tickets.index'), route('panel.air_tickets.index', ['show' => 'unpaid']), route('panel.air_tickets.create'), route('panel.air_tickets.show', $sale), route('panel.air_tickets.print', $sale), route('panel.air_tickets.refund', [$ticket, 'airline' => '100', 'own' => '50']),
            route('panel.air_tickets.change', $ticket), route('panel.air_tickets.suppliers'), route('panel.air_tickets.supplier', $this->portal), route('panel.air_tickets.report'), route('panel.airlines.index'), route('panel.airlines.create')];

        foreach ($pages as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(air_tickets|airlines|salon_packages|travel_packages)\.[a-z_]+(\.[a-z_]+)*\b(?!\s*=)/', preg_replace('/(name|id|for|href|action)="[^"]*"/', '', $html), $page);
        }

        $flat = fn (string $lang) => array_keys(Arr::dot(require __DIR__."/../lang/$lang/air_tickets.php"));
        $this->assertSame($flat('bn'), $flat('en'));
    }

    public function test_the_demo_rows_come_once(): void
    {
        $this->seed(AirTicketDemoSeeder::class);
        $this->seed(AirTicketDemoSeeder::class);

        $this->assertSame(3, AirTicketSale::query()->count());
        $this->get(route('panel.air_tickets.index'))->assertOk()->assertSee('NOMUNA JAMAL');
    }

    /** The way a developer gets them: nobody signed in. */
    public function test_the_demo_agency_has_tickets(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(TravelDemoSeeder::class);

        $this->assertSame(3, AirTicketSale::query()->withoutGlobalScope('business')->count());
        $this->assertTrue(Business::query()->where('name', 'নূর ট্রাভেলস')->exists());
    }
}
