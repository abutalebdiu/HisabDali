<?php

namespace App\Modules\EventCosts\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\EventCosts\Models\EventBuyRow;
use App\Modules\EventCosts\Models\EventHire;
use App\Modules\EventTeams\Models\EventTeam;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\EventTeams\Support\Teams;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M68.04 The pages of costs and teams: Bangla digits, who sees what, another business, the English pages, the report on paper. Added by hand (batch 40). */
class EventCostPagesTest extends TestCase
{
    use CostSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'event' => (string) $this->wedding->id, 'kind' => 'van', 'words' => 'Van to the market', 'amount' => '500', 'paid' => 'all', 'account_id' => $this->cash, 'day' => '2026-12-28'];
    }

    public function test_costs_through_the_pages(): void
    {
        Storage::fake(config('filesystems.default'));
        $event = '/panel/event_costs/events/'.$this->wedding->id;
        $this->post('/panel/event_costs', $this->form(['kind' => 'bazar', 'amount' => '', 'rows' => [['words' => 'Rice', 'qty' => '50 kg', 'sum' => '৪,০০০'], ['words' => 'Oil', 'qty' => '', 'sum' => '৯৫০.৫০'], ['words' => '', 'qty' => '', 'sum' => '']], 'photo' => UploadedFile::fake()->image('receipt.jpg', 300, 300)]))->assertRedirect($event)->assertSessionHasNoErrors();
        $bazar = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame(4950_50, (int) $bazar->total_paisa);
        $this->clean($this->get('/panel/event_costs/'.$bazar->id))->assertSee(route('panel.event_costs.receipt', $bazar), false);
        $this->get('/panel/event_costs/'.$bazar->id.'/receipt')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->post('/panel/event_costs', $this->form(['kind' => 'hire', 'words' => 'Chairs', 'amount' => '১২০০', 'qty' => '২০০', 'days' => '২', 'back_on' => '2026-12-28', 'paid' => 'none', 'who' => 'Decor shop']))->assertSessionHasNoErrors();
        $hire = EventHire::query()->sole();
        $this->clean($this->get($event))->assertSee(__('event_costs.hire.back'))->assertSee(Money::show(1200_00));
        $this->post('/panel/event_costs/hires/'.$hire->id, ['back' => 1])->assertRedirect($event);
        $this->assertNotNull($hire->fresh()->returned_at);

        // Refusals come back to the form with their words.
        $from = fn () => $this->from('/panel/event_costs/create');
        $from()->post('/panel/event_costs', $this->form(['paid' => 'none']))->assertRedirect('/panel/event_costs/create')->assertSessionHasErrors('who');
        $from()->post('/panel/event_costs', $this->form(['paid' => 'part', 'paid_now' => '']))->assertSessionHasErrors('paid_now');
        $from()->post('/panel/event_costs', $this->form(['kind' => 'people', 'paid' => 'none']))->assertSessionHasErrors('paid');
        $from()->post('/panel/event_costs', $this->form(['day' => '2027-01-05']))->assertSessionHasErrors('day');
        $from()->post('/panel/event_costs', $this->form(['rows' => 'x']))->assertSessionHasErrors('rows');
        $this->clean($this->get('/panel/event_costs/create'));

        $this->post('/panel/event_costs/use', ['form_key' => (string) Str::uuid(), 'event' => (string) $this->wedding->id, 'day' => '2026-12-28', 'goods' => [['item_id' => (string) $this->rice->id, 'qty' => '১০', 'unit_id' => ''], ['item_id' => '', 'qty' => '']]])->assertRedirect($event)->assertSessionHasNoErrors();
        $use = Voucher::query()->where('voucher_type', 'event_use')->sole();
        $this->clean($this->get('/panel/event_costs/'.$use->id));
        $this->post('/panel/event_costs/'.$use->id.'/back', ['back' => [(string) $use->lines()->first()->id => '৪']])->assertRedirect($event)->assertSessionHasNoErrors();
        $this->assertSame(480_00, (int) Voucher::query()->where('voucher_type', 'event_use')->where('status', 'posted')->sole()->total_paisa);

        $this->post($event.'/buy', ['new' => [['words' => 'Salt', 'qty' => '2 kg'], ['words' => '', 'qty' => '']]])->assertSessionHasNoErrors();
        $row = EventBuyRow::query()->sole();
        $this->post($event.'/buy', ['list' => [(string) $row->id => ['words' => 'Salt', 'qty' => '3 kg', 'bought' => 1]]])->assertSessionHasNoErrors();
        $this->clean($this->get('/panel/event_costs/create?event='.$this->wedding->id.'&kind=bazar&list=1'))->assertSee('value="Salt"', false)->assertSee('value="3 kg"', false);

        $this->post('/panel/event_costs/'.$bazar->id.'/undo', ['reason' => 'Written wrongly'])->assertRedirect($event);
        $this->assertFalse($bazar->fresh()->isPosted());

        foreach (['/panel/event_costs', '/panel/event_costs?when=over', '/panel/event_costs?when=all', $event, $event.'/buy', '/panel/event_costs/create?event='.$this->wedding->id, '/panel/event_costs/use', '/panel/event_costs/'.$bazar->id, '/panel/event_costs/report', '/panel/event_costs/report?by=event'] as $page) {
            $this->clean($this->get($page));
            $this->english($page);
        }
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get('/panel/event_costs/report?by=event&export='.$format)->assertOk();
        }
    }

    public function test_teams_through_the_pages(): void
    {
        $this->post('/panel/event_teams', ['who' => 'Halim', 'trade' => 'cook', 'usual_rate' => 'By the pot'])->assertSessionHasNoErrors();
        $team = EventTeam::query()->sole();
        $event = '/panel/event_costs/events/'.$this->wedding->id;
        $this->from('/panel/event_teams/create')->post('/panel/event_teams', ['who' => '', 'trade' => 'cook'])->assertSessionHasErrors('who');
        $this->post('/panel/event_teams/jobs', ['event' => (string) $this->wedding->id, 'team_id' => (string) $team->id, 'words' => 'Cooking', 'agreed' => '৮০০০', 'state' => 'asked'])->assertRedirect($event)->assertSessionHasNoErrors();
        $job = EventTeamJob::query()->sole();
        $this->post('/panel/event_teams/jobs/'.$job->id, ['words' => 'Cooking', 'agreed' => '৮,৫০০', 'state' => 'sure'])->assertRedirect($event);
        $this->assertSame([8500_00, 'sure'], [$job->fresh()->agreed_paisa, $job->fresh()->state]);
        $this->clean($this->get('/panel/event_teams/jobs/'.$job->id.'/bill'));
        $this->english('/panel/event_teams/jobs/'.$job->id.'/bill');
        $this->withSession(['locale' => 'bn'])->post('/panel/event_teams/jobs/'.$job->id.'/bill', ['form_key' => (string) Str::uuid(), 'amount' => '৮৫০০', 'paid' => 'none', 'day' => '2026-12-28'])->assertRedirect($event)->assertSessionHasNoErrors();
        $this->assertTrue($job->fresh()->isBilled());
        $this->clean($this->get('/panel/event_teams/'.$team->id))->assertSee(route('panel.supplier_payments.create', ['party' => $team->party_id]), false);

        foreach (['/panel/event_teams', '/panel/event_teams?q=hal', '/panel/event_teams/create', '/panel/event_teams/'.$team->id, '/panel/event_teams/'.$team->id.'/edit', '/panel/event_teams/jobs/'.$job->id.'/bill', $event] as $page) {
            $this->english($page);
        }

        $this->put('/panel/event_teams/'.$team->id, ['trade' => 'cook', 'note' => 'Good'])->assertSessionHasNoErrors();
        $this->assertFalse($team->fresh()->is_active);
        $this->delete('/panel/event_teams/'.$team->id)->assertSessionHasErrors('form');
        $new = Teams::save($this->centre, null, ['who' => 'Sound man', 'trade' => 'sound', 'is_active' => true]);
        $this->delete('/panel/event_teams/'.$new->id)->assertRedirect('/panel/event_teams');
        $this->assertNull($new->fresh());
    }

    public function test_who_only_records_sees_his_own(): void
    {
        $owners = $this->cost('van', 777);
        Teams::job($this->wedding, null, ['team_id' => (string) $this->team()->id, 'words' => null, 'agreed_paisa' => 4321_00, 'state' => 'sure'], $this->by);
        $event = '/panel/event_costs/events/'.$this->wedding->id;
        $user = $this->only(['service.events.cost.record']);
        $this->post('/panel/event_costs', $this->form(['amount' => '55']))->assertRedirect($event);
        $mine = Voucher::query()->where('created_by', $user->id)->sole();
        $html = (string) $this->clean($this->get($event))->assertSee(__('event_costs.own_total'))->getContent().$this->clean($this->get('/panel/event_costs?when=all'))->getContent();

        foreach ([777, 4321, 832] as $secret) {
            $this->assertStringNotContainsString(Display::number($secret), $html);
            $this->assertStringNotContainsString((string) $secret, strip_tags($html));
        }

        $this->get('/panel/event_costs/'.$mine->id)->assertOk();
        $this->get('/panel/event_costs/'.$owners->id)->assertNotFound();
        $this->post('/panel/event_costs/'.$owners->id.'/undo', ['reason' => 'Written wrongly'])->assertNotFound();
        $this->post('/panel/event_costs/'.$mine->id.'/undo', ['reason' => 'Written wrongly'])->assertRedirect($event);
        foreach (['/panel/event_costs/report', '/panel/event_teams'] as $page) {
            $this->get($page)->assertForbidden();
        }

        $this->only(['service.events.cost.view']);
        $this->get($event)->assertOk()->assertDontSee('/panel/event_costs/create');
        $this->post('/panel/event_costs', $this->form())->assertForbidden();
        $this->post('/panel/event_teams', ['who' => 'X y', 'trade' => 'cook'])->assertForbidden();
        $this->only(['service.events.booking.view']);
        $this->get('/panel/event_costs')->assertForbidden();
        $this->get($event)->assertForbidden();
    }

    public function test_another_business_finds_nothing(): void
    {
        $cost = $this->cost('hire', 777);
        $team = $this->team();
        $job = Teams::job($this->wedding, null, ['team_id' => (string) $team->id, 'words' => null, 'agreed_paisa' => null, 'state' => 'sure'], $this->by);
        $hire = EventHire::query()->sole();
        ['business' => $other] = $this->signInOwner('catering');
        BusinessBooks::setUp($other);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $other->id, 'module' => 'M68'], ['enabled' => true]);
        $this->freshAccess();

        foreach (['/panel/event_costs/events/'.$this->wedding->id, '/panel/event_costs/events/'.$this->wedding->id.'/buy', '/panel/event_costs/'.$cost->id, '/panel/event_teams/'.$team->id, '/panel/event_teams/jobs/'.$job->id.'/bill'] as $page) {
            $this->get($page)->assertNotFound();
        }

        $this->post('/panel/event_costs/hires/'.$hire->id, ['back' => 1])->assertNotFound();
        $this->post('/panel/event_costs', $this->form())->assertNotFound();
        $this->get('/panel/event_costs')->assertOk()->assertDontSee('Wedding');
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $other->id)->where('module', 'M68')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get('/panel/event_costs')->getStatusCode());
    }
}
