<?php

namespace App\Modules\BrickDadons\Tests;

use App\Modules\BrickDadons\Database\Seeders\BrickDadonDemo;
use App\Modules\BrickDadons\Models\BrickDeal;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\BrickDadons\Models\BrickSettling;
use App\Modules\BrickDadons\Support\DadonBook;
use App\Modules\BrickDadons\Support\DadonReport;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\Loans\Models\Loan;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.03 The pages of sardars and of money given ahead. Added by hand (batch 42). */
class DadonPagesTest extends TestCase
{
    use DadonSetup;
    use RefreshDatabase;

    private const VIEW = 'commerce.brick.dadon.view';

    private const MANAGE = 'commerce.brick.dadon.manage';

    private const WAGES = 'commerce.brick.wage.view';

    public function test_a_sardar_is_written_changed_and_deleted_on_the_pages(): void
    {
        $send = ['who' => 'Hasem', 'who_mobile' => '০১৭১১০০০০৫৫', 'works' => ['fire', 'raw'], 'people' => '২৪', 'from_where' => 'Khulna', 'note' => 'Good work'];
        $this->clean($this->get(route('panel.brick_sardars.create')));
        $this->post(route('panel.brick_sardars.store'), ['who' => ''] + $send)->assertSessionHasErrors('who');
        $this->post(route('panel.brick_sardars.store'), ['works' => ['jump']] + $send)->assertSessionHasErrors('works.0');
        $this->post(route('panel.brick_sardars.store'), ['works' => 'raw'] + $send)->assertSessionHasErrors('works');
        $this->post(route('panel.brick_sardars.store'), $send)->assertSessionHasNoErrors()->assertRedirect();
        $hasem = BrickSardar::query()->whereHas('party', fn ($q) => $q->where('name', 'Hasem'))->sole();
        $this->assertSame([24, ['raw', 'fire'], '+8801711000055', true], [$hasem->people, $hasem->works, $hasem->party->mobile, $hasem->is_active]);
        $this->clean($this->get(route('panel.brick_sardars.show', $hasem)))->assertSee('Hasem')->assertDontSee('1711000055');
        $this->clean($this->get(route('panel.brick_sardars.index', ['q' => 'hase'])))->assertSee('Hasem')->assertDontSee('Kalam');
        $this->clean($this->get(route('panel.brick_sardars.edit', $hasem)));
        $this->put(route('panel.brick_sardars.update', $hasem), ['works' => ['unload'], 'people' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, ['unload'], false], [$hasem->fresh()->people, $hasem->fresh()->works, $hasem->fresh()->is_active]);
        $this->delete(route('panel.brick_sardars.destroy', $hasem))->assertRedirect(route('panel.brick_sardars.index'));
        $this->assertNull($hasem->fresh());
        // One of the suppliers taken as a sardar.
        $there = Suppliers::quickAdd($this->business, 'Coal house');
        $this->clean($this->get(route('panel.brick_sardars.create')))->assertSee('Coal house');
        $this->post(route('panel.brick_sardars.store'), ['party_id' => (string) $there->id, 'works' => ['load']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('brick_sardars', ['party_id' => $there->id]);
    }

    public function test_giving_and_settling_with_bangla_digits(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->clean($this->get(route('panel.brick_dadons.index')))->assertSee('bdlaws')->assertSee(__('brick_dadons.which.title', [], 'bn'));
        $this->clean($this->get(route('panel.brick_dadons.give', ['party' => $id])));
        $send = ['form_key' => (string) Str::uuid(), 'operation_id' => (string) $this->season->operation_id, 'party_id' => $id, 'day' => '2026-11-05', 'amount' => '২০,০০০', 'account_id' => $this->cash, 'words' => 'For the start'];
        $this->post(route('panel.brick_dadons.store'), ['amount' => '০'] + $send)->assertSessionHasErrors('amount');
        $this->post(route('panel.brick_dadons.store'), ['day' => '2027-02-01'] + $send)->assertSessionHasErrors('day');
        $this->post(route('panel.brick_dadons.store'), ['party_id' => (string) Suppliers::quickAdd($this->business, 'Coal house')->id] + $send)->assertSessionHasErrors();
        $this->post(route('panel.brick_dadons.store'), $send)->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_dadons.person', $id));
        $this->post(route('panel.brick_dadons.store'), $send);
        $this->assertSame(20000_00, $this->net('1120'));
        $this->earn($id, 26000);
        $this->clean($this->get(route('panel.brick_dadons.person', $id)))->assertSee('For the start');
        // The common page of loans asks for no interest and refuses it.
        $loan = Loan::query()->sole();
        $this->get(route('panel.loans.money', $loan))->assertOk()->assertDontSee('name="interest"', false);
        $this->post(route('panel.loans.money.store', $loan), ['action' => 'back', 'voucher_date' => '2027-01-14', 'account_id' => $this->cash, 'principal' => '100', 'interest' => '5'])->assertSessionHasErrors('interest');
        $this->clean($this->get(route('panel.brick_dadons.settle', $id)))->assertSee('value="২০০০০"', false)->assertSee('value="৬০০০"', false);
        $form = ['form_key' => (string) Str::uuid(), 'operation_id' => (string) $this->season->operation_id, 'seen' => '2600000:2000000', 'day' => '2027-01-14', 'off' => '১৫,০০০', 'pay' => '৬০০০', 'account_id' => $this->cash, 'rest' => 'back', 'back' => '২০০০', 'back_account_id' => $this->cash, 'words' => 'Both agreed'];
        $this->post(route('panel.brick_dadons.settle.store', $id), ['off' => '২৬০০১'] + $form)->assertSessionHasErrors('off');
        $this->post(route('panel.brick_dadons.settle.store', $id), ['seen' => '1:1'] + $form)->assertSessionHasErrors('form');
        $this->post(route('panel.brick_dadons.settle.store', $id), ['rest' => ['x']] + $form)->assertSessionHasErrors('rest');
        $this->post(route('panel.brick_dadons.settle.store', $id), $form)->assertSessionHasNoErrors();
        $settling = BrickSettling::query()->sole();
        $this->assertSame([3000_00, 5000_00], [$this->left($id), $this->owed($id)]);
        $this->clean($this->get(route('panel.brick_dadons.settling', $settling)))->assertSee('Both agreed');
        $this->clean($this->get(route('panel.brick_dadons.settling.print', $settling)))->assertSee('Kalam')->assertDontSee('1711000042');
        // A voucher of it on the page of vouchers shows the way back.
        $off = $settling->vouchers()->firstWhere('voucher_type', 'brick_dadon_off');
        $this->clean($this->get(route('panel.vouchers.show', $off)))->assertSee(route('panel.brick_dadons.person', $id), false);
        $this->post(route('panel.brick_dadons.settling.undo', $settling), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.brick_dadons.settling.undo', $settling), ['reason' => 'counted wrong'])->assertSessionHasNoErrors();
        $this->assertSame([20000_00, 26000_00], [$this->left($id), $this->owed($id)]);
        $this->clean($this->get(route('panel.brick_dadons.settling', $settling)));
    }

    public function test_let_off_opens_for_the_owner_and_can_go_back_from_the_vouchers(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 3000);
        $settling = $this->settle($id, ['rest' => 'let_off']);
        $this->clean($this->get(route('panel.brick_dadons.settling', $settling)));
        $this->clean($this->get(route('panel.brick_dadons.person', $id)));
        $this->assertSame(0, $this->left($id));
        // Back from the page of vouchers, where the owner may open it.
        $let = $settling->vouchers()->sole();
        $this->assertSame('loan_let_off', $let->voucher_type);
        $this->clean($this->get(route('panel.vouchers.show', $let)));
        Vouchers::reverse($let, 'he works on with us', $this->by);
        $this->assertSame(3000_00, $this->left($id));
        $this->clean($this->get(route('panel.brick_dadons.settling', $settling)))->assertSee(__('brick_dadons.settling.undone', [], 'bn'));
    }

    public function test_an_agreement_and_its_paper(): void
    {
        $this->clean($this->get(route('panel.brick_deals.create', ['sardar' => $this->kalam->id])));
        $send = ['operation_id' => (string) $this->season->operation_id, 'sardar_id' => (string) $this->kalam->id, 'work' => 'raw', 'rate' => '৭৭৭.৫০', 'people' => '১৮', 'agreed_on' => '2026-10-30', 'words' => 'A room at the kiln'];
        $this->post(route('panel.brick_deals.store'), $send)->assertSessionHasNoErrors()->assertRedirect(route('panel.brick_sardars.show', $this->kalam));
        $deal = BrickDeal::query()->sole();
        $this->assertSame([777_50, 18], [$deal->rate_paisa, $deal->people]);
        $this->give((string) $this->kalam->party_id, 4321);
        $paper = route('panel.brick_deals.paper', [$this->kalam, $this->season->operation_id]);
        $this->clean($this->withSession(['locale' => 'en'])->get($paper))->assertSee('A room at the kiln')->assertSee('৪,৩২১')->assertSee('৭৭৭')->assertDontSee('1711000042');
        $this->clean($this->get(route('panel.brick_sardars.show', $this->kalam)));
        $this->clean($this->get(route('panel.brick_deals.edit', $deal)));
        $this->put(route('panel.brick_deals.update', $deal), ['rate' => '৮০০', 'people' => '', 'agreed_on' => '2026-10-30'])->assertSessionHasNoErrors();
        $this->assertSame(800_00, $deal->fresh()->rate_paisa);
        // Who may not see wages: no rate on any page, and none goes away by saving.
        $this->only([self::VIEW, self::MANAGE]);
        foreach ([$paper, route('panel.brick_sardars.show', $this->kalam), route('panel.brick_deals.edit', $deal)] as $url) {
            $this->clean($this->get($url))->assertDontSee('৮০০')->assertDontSee('value="800"', false);
        }
        $this->put(route('panel.brick_deals.update', $deal), ['rate' => '1', 'people' => '9', 'agreed_on' => '2026-10-30'])->assertSessionHasNoErrors();
        $this->assertSame([800_00, 9], [$deal->fresh()->rate_paisa, $deal->fresh()->people]);
        $this->delete(route('panel.brick_deals.destroy', $deal))->assertForbidden();
    }

    public function test_who_may_see_what(): void
    {
        $id = (string) $this->kalam->party_id;
        $dadon = $this->give($id, 7654);
        $this->earn($id, 9876);
        $settling = $this->settle($id, ['off' => 1000]);
        $this->only([self::VIEW]);
        $this->clean($this->get(route('panel.brick_dadons.index')))->assertSee('৬,৬৫৪')->assertDontSee('৮,৮৭৬');
        $this->clean($this->get(route('panel.brick_dadons.person', $id)))->assertDontSee('৮,৮৭৬')->assertDontSee('৯,৮৭৬');
        $this->get(route('panel.brick_dadons.settling', $settling))->assertForbidden();
        $this->get(route('panel.brick_dadons.settle', $id))->assertForbidden();
        $this->get(route('panel.brick_dadons.give'))->assertForbidden();
        $this->post(route('panel.brick_dadons.undo', $dadon), ['reason' => 'why not'])->assertForbidden();
        // Taking off is allowed without the right to pay, paying is not.
        $this->only([self::VIEW, self::MANAGE, self::WAGES]);
        $this->clean($this->get(route('panel.brick_dadons.settle', $id)))->assertDontSee('name="pay"', false);
        $seen = Settling::plan($this->business, $id, $this->season)['seen'];
        $form = ['form_key' => (string) Str::uuid(), 'operation_id' => (string) $this->season->operation_id, 'seen' => $seen, 'day' => '2027-01-14', 'off' => '10', 'account_id' => $this->cash];
        $this->post(route('panel.brick_dadons.settle.store', $id), ['pay' => '5'] + $form)->assertSessionHasErrors('pay');
        $this->post(route('panel.brick_dadons.settle.store', $id), $form)->assertSessionHasNoErrors();
        // Common pages of loans and vouchers keep it back from others.
        $this->only(['core.ledger.loan.view', 'core.ledger.loan.create', 'core.ledger.account.view', 'core.ledger.voucher.view']);
        $this->get(route('panel.brick_dadons.index'))->assertForbidden();
        $this->get(route('panel.loans.index', ['tab' => 'given', 'status' => 'all']))->assertOk()->assertDontSee('Kalam');
        $this->get(route('panel.loans.show', $dadon->loan_id))->assertNotFound();
        $this->get(route('panel.vouchers.show', $dadon->loan->first_voucher_id))->assertForbidden();
    }

    public function test_another_kiln_sees_nothing_of_it(): void
    {
        $id = (string) $this->kalam->party_id;
        $dadon = $this->give($id, 5000);
        $this->earn($id, 1000);
        $settling = $this->settle($id, ['off' => 1000]);
        [, $other] = $this->owner('brick');
        $this->kilnOn($other);
        foreach ([route('panel.brick_dadons.person', $id), route('panel.brick_dadons.settle', $id), route('panel.brick_dadons.settling', $settling), route('panel.brick_sardars.show', $this->kalam), route('panel.brick_deals.paper', [$this->kalam, $this->season->operation_id])] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('panel.brick_dadons.undo', $dadon), ['reason' => 'not mine'])->assertNotFound();
        // A new kiln without anything: every page opens and says what to do first.
        $this->clean($this->get(route('panel.brick_dadons.index')))->assertDontSee('Kalam');
        foreach (['panel.brick_dadons.give', 'panel.brick_dadons.report', 'panel.brick_sardars.index', 'panel.brick_sardars.create', 'panel.brick_deals.create'] as $name) {
            $this->clean($this->get(route($name)));
        }
    }

    public function test_a_party_that_is_no_sardar_has_no_page_here(): void
    {
        $this->get(route('panel.brick_dadons.person', Suppliers::quickAdd($this->business, 'Coal house')->id))->assertNotFound();
        $this->clean($this->get(route('panel.brick_dadons.person', $this->jobbar->party_id)));
        $this->clean($this->get(route('panel.brick_dadons.settle', $this->jobbar->party_id)))->assertSee(__('brick_dadons.settle.nothing', [], 'bn'));
    }

    public function test_the_report_says_what_the_books_say(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 10000, '2026-11-05');
        $this->give((string) $this->jobbar->party_id, 4000, '2026-12-05');
        $this->earn($id, 6000);
        $this->settle($id, ['off' => 6000, 'rest' => 'back', 'back' => 1000]);
        $period = new Request(['period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-01-14']);
        $report = fn (string $by) => DadonReport::report($this->business, ReportPeriod::fromRequest($period), $by);
        foreach (['person', 'season', 'month'] as $by) {
            $r = $report($by);
            $this->assertSame(['given' => 4000_00, 'off' => 6000_00, 'back' => 1000_00, 'let' => 0, 'left' => 7000_00], $r['sums'], $by);
            $this->clean($this->withSession(['locale' => 'en'])->get(route('panel.brick_dadons.report', ['by' => $by])));
        }
        $this->assertSame([14000_00, 7000_00], array_column($report('month')['rows'], 'left'));
        $this->assertSame($this->net('1120'), $r['sums']['left']);
        $this->get(route('panel.brick_dadons.report', ['export' => 'xlsx', 'by' => 'person']))->assertOk();
    }

    public function test_every_page_in_english_without_a_bangla_word(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 5000);
        $this->earn($id, 1000);
        $this->earn($id, 100, reckon: false);
        $settling = $this->settle($id, ['off' => 500, 'rest' => 'back', 'back' => 100]);
        $pages = [route('panel.brick_dadons.index'), route('panel.brick_dadons.give'), route('panel.brick_dadons.person', $id), route('panel.brick_dadons.settle', $id), route('panel.brick_dadons.settling', $settling), route('panel.brick_sardars.index'), route('panel.brick_sardars.show', $this->kalam), route('panel.brick_sardars.create'), route('panel.brick_deals.create')];

        foreach ($pages as $url) {
            $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
            $html = str_replace([$this->business->name, $this->user->name, '345গ', '307খ'], '', (string) preg_replace('/<(script|style|header|aside|footer|select)\b.*?<\/\1>/su', '', $html));
            $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
        }
    }

    public function test_the_demo_fits_the_books_and_runs_once(): void
    {
        BrickDadonDemo::fill($this->business, $this->by);
        BrickDadonDemo::fill($this->business, $this->by);
        $people = DadonBook::people(DadonBook::rows($this->business));
        $this->assertSame([5, 3], [DB::table('brick_sardars')->count(), $people->count()]);
        $this->assertSame([20000_00, 15000_00, 7000_00], $people->pluck('left')->values()->all());
        $this->assertSame([42000_00, 0], [$this->net('1120'), $this->net('2010')]);
        $this->clean($this->get(route('panel.brick_dadons.index')));
    }
}
