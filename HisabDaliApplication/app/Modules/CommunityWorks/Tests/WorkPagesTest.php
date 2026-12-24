<?php

namespace App\Modules\CommunityWorks\Tests;

use App\Models\Voucher;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Support\WorkReport;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M51.03 Projects and events of a club, their costs and accounts. Added by hand (batch 31). */
class WorkPagesTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(community_works|club_gifts|funds|reports)\.[a-z_]+/', preg_replace('/(href|action|src|name|id|for|class)="[^"]*"/', '', (string) $page->getContent()), 'a word is missing');

        return $page;
    }

    private function work(array $more = []): CommunityWork
    {
        return Works::save($this->club, Works::PROGRAM, null, $more + ['name' => 'শীতবস্ত্র বিতরণ', 'budget_paisa' => 5000_00, 'starts_on' => '2026-12-01', 'started' => true, 'form_key' => (string) Str::uuid()], $this->clubUserId);
    }

    private function cost(CommunityWork $work, string $amount, array $more = []): TestResponse
    {
        $heading = (string) SystemAccounts::ensure($this->club, '5971')->getKey();

        return $this->post(route('panel.club_programs.cost.store', $work), $more + ['form_key' => (string) Str::uuid(), 'amount' => $amount, 'day' => '2026-12-20', 'heading_id' => $heading, 'account_id' => $this->clubCash, 'words' => 'কম্বল']);
    }

    public function test_an_event_from_plan_to_end_with_its_costs(): void
    {
        $this->complete($this->get(route('panel.club_programs.index')))->assertSee(__('community_works.types.club_program.none'));
        $this->complete($this->get(route('panel.club_programs.create')))->assertDontSee('name="fund_id"', false);
        $form = ['name' => 'বার্ষিক ক্রীড়া', 'is_event' => '1', 'place' => 'স্কুল মাঠ', 'budget' => '২০,০০০', 'starts_on' => '2026-12-20', 'ends_on' => '', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.club_programs.store'), ['ends_on' => '2026-12-01'] + $form)->assertSessionHasErrors('ends_on');
        $this->post(route('panel.club_programs.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.club_programs.store'), $form)->assertSessionHasNoErrors();
        $work = CommunityWork::query()->with('operation')->sole();
        $this->assertSame([true, 'স্কুল মাঠ', 2000000, 'planned', Works::PROGRAM], [$work->is_event, $work->place, $work->budget_paisa, $work->state(), $work->type]);
        $this->assertStringStartsWith('KP', $work->number());
        $this->assertDatabaseHas('audit_logs', ['event' => 'community.club.program.work_created']);

        $this->complete($this->get(route('panel.club_programs.cost', $work)));
        $this->cost($work, '১,২০০.৫০', ['form_key' => $key = (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->cost($work, '১,২০০.৫০', ['form_key' => $key]);
        $this->assertSame(['spent' => 120050, 'given' => 0], Works::figures($work));
        $this->complete($this->get(route('panel.club_programs.show', $work)))->assertSee('কম্বল')->assertSee('স্কুল মাঠ')->assertSee(__('community_works.event'));
        $this->complete($this->get(route('panel.club_programs.print', $work)));

        foreach (['active' => '2026-12-21', 'completed' => '2026-12-22'] as $to => $on) {
            $this->post(route('panel.club_programs.move', $work), ['to' => $to, 'on' => $on])->assertSessionHasNoErrors();
        }
        $this->assertSame('completed', $work->fresh('operation')->state());
        $this->get(route('panel.club_programs.edit', $work))->assertRedirect(route('panel.club_programs.show', $work));
        app()->setLocale('en');
        session(['locale' => 'en']);
        $this->complete($this->get(route('panel.club_programs.show', $work)));
        $this->complete($this->get(route('panel.club_programs.create')));
    }

    public function test_a_cost_is_taken_back_only_on_its_own_page_and_a_cancelled_work_takes_none(): void
    {
        [$work, $other] = [$this->work(), $this->work(['name' => 'বইমেলা'])];
        $this->cost($work, '500');
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->post(route('panel.club_programs.cost.undo', [$other, $voucher]), ['why' => 'ভুল'])->assertNotFound();
        $this->post(route('panel.club_programs.move', $work), ['to' => 'cancelled', 'reason' => 'এ বছর হচ্ছে না, টাকা নেই'])->assertSessionHasErrors('sure');
        $this->post(route('panel.club_programs.cost.undo', [$work, $voucher]), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(0, Works::figures($work)['spent']);
        $this->post(route('panel.club_programs.move', $work), ['to' => 'cancelled', 'reason' => 'এ বছর হচ্ছে না, টাকা নেই'])->assertSessionHasNoErrors();
        $this->cost($work, '500')->assertSessionHasErrors('form');
        $this->get(route('panel.club_programs.cost', $work))->assertRedirect();
        // One of the ordinary expense form is not taken back here.
        $heading = (string) DB::table('accounts')->where('business_id', $this->club->getKey())->where('code', '5290')->value('id');
        $plain = CategoryVouchers::record($this->club, 'expense', ['voucher_date' => '2026-12-22', 'operation_id' => (string) $other->getKey(), 'lines' => [['account_id' => $heading, 'amount_paisa' => 100_00]], 'payments' => [['account_id' => $this->clubCash, 'amount_paisa' => 100_00]]], $this->clubUserId);
        $this->assertSame(10000, Works::figures($other)['spent']);
        $this->post(route('panel.club_programs.cost.undo', [$other, $plain]), ['why' => 'ভুল করে লেখা হয়েছিল'])->assertNotFound();
    }

    public function test_the_report_adds_up_to_the_books_and_a_repair_is_no_project(): void
    {
        $work = $this->work();
        $this->cost($work, '700');
        Gifts::take($this->club, ['kind' => 'donation', 'party_id' => (string) $this->clubDonor()->getKey(), 'paisa' => 900_00, 'day' => '2026-12-21', 'account_id' => $this->clubCash, 'operation_id' => (string) $work->getKey(), 'form_key' => (string) Str::uuid()], $this->clubUserId);
        $heading = (string) DB::table('accounts')->where('business_id', $this->club->getKey())->where('code', '5290')->value('id');
        CategoryVouchers::record($this->club, 'expense', ['voucher_date' => '2026-12-22', 'lines' => [['account_id' => $heading, 'amount_paisa' => 50_00]], 'payments' => [['account_id' => $this->clubCash, 'amount_paisa' => 50_00]]], $this->clubUserId);

        $table = WorkReport::table($this->club, Works::PROGRAM, '2026-12-01', '2026-12-31');
        $this->assertSame([['শীতবস্ত্র বিতরণ', 90000, 70000], [__('community_works.types.club_program.no_work'), 0, 5000]], array_map(fn (array $r) => [$r['name'], $r['given'], $r['spent']], $table['rows']));
        $this->assertSame(75000, $table['spent']);
        $this->complete($this->get(route('panel.club_programs.report', ['preset' => 'this_month'])))->assertSee('শীতবস্ত্র বিতরণ');
        $this->get(route('panel.club_programs.report', ['export' => 'csv']))->assertOk();
        // The pages of a building are shut in a club, and one kind does not open through the other.
        $this->get(route('panel.building_works.index'))->assertRedirect(route('panel.home'));
        $work->forceFill(['type' => Works::BUILDING])->save();
        $this->get(route('panel.club_programs.show', $work))->assertNotFound();
    }

    public function test_who_may_write_and_who_may_only_look(): void
    {
        $work = $this->work();
        $this->asClubStaff('data_entry');
        $this->get(route('panel.club_programs.show', $work))->assertOk()->assertDontSee(route('panel.club_programs.edit', $work));
        $this->cost($work, '100')->assertSessionHasNoErrors();
        $this->get(route('panel.club_programs.create'))->assertForbidden();
        $this->post(route('panel.club_programs.move', $work), ['to' => 'completed'])->assertForbidden();
        $this->asClubStaff('data_entry', ['community.club.program.view', 'community.club.program.record']);
        $this->get(route('panel.club_programs.index'))->assertForbidden();
        $this->get(route('panel.club_programs.cost', $work))->assertForbidden();
    }
}
