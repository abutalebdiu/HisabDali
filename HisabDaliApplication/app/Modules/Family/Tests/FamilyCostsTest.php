<?php

namespace App\Modules\Family\Tests;

use App\Models\Voucher;
use App\Modules\Family\Models\FamilyMark;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Levels;
use App\Modules\Ledger\Support\Money;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** M53.02 Common and own costs, the own pocket, money given, correcting and sharing. Added by hand (batch 32). */
class FamilyCostsTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFamily();
        $this->as(null);
    }

    /** @return array<string, int> */
    private function sums(?FamilyRights $rights = null): array
    {
        return FamilyBook::byMember($this->home, $rights ?? new FamilyRights(FamilyRights::ALL, false, null), '2026-12-01', '2026-12-31');
    }

    private function newest(): Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->home->id)->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    // ------------------------------------------------------------- writing

    public function test_a_common_cost_with_bangla_digits_from_the_cash(): void
    {
        $form = $this->costForm(['sum' => '১২৫০.৫০']);
        $this->post(route('panel.family_costs.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.family_costs.index', ['month' => '2026-12']))->assertSessionHas('success');
        $this->post(route('panel.family_costs.store'), $form)->assertSessionHasNoErrors();

        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame([1250_50, 'চাল'], [(int) $voucher->total_paisa, $voucher->notes]);
        $this->assertNull(FamilyMark::query()->sole()->member_id);
        $this->assertSame(10000_00 - 1250_50, $this->homeBooks('1010'));
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('১,২৫০.৫০')->assertSee('চাল');
    }

    public function test_two_presses_of_one_form_wait_for_each_other(): void
    {
        $locks = fn () => (int) \Illuminate\Support\Facades\DB::selectOne("select count(*) as n from pg_locks where locktype = 'advisory' and pid = pg_backend_pid() and objid = (hashtext(?)::bigint & 4294967295)::oid", ['family.form.7b1c1f0e-5a0f-4c55-9a51-0c7a2f1f9d11'])->n;
        $this->assertSame(0, $locks());
        $form = $this->costForm(['form_key' => '7b1c1f0e-5a0f-4c55-9a51-0c7a2f1f9d11']);
        $this->post(route('panel.family_costs.store'), $form)->assertSessionHasNoErrors();
        // Held until the entry is written (the test itself is one transaction), so the second finds what the first wrote instead of a broken page.
        $this->assertSame(1, $locks());
        $this->post(route('panel.family_costs.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::query()->where('client_uuid', $form['form_key'])->count());
    }

    public function test_the_own_pocket_leaves_the_cash_of_the_family_alone(): void
    {
        $wife = $this->member[Levels::FULL];
        $this->post(route('panel.family_costs.store'), $this->costForm(['from' => 'pocket', 'pocket_of' => $wife->id, 'family_for' => $this->child->id, 'head' => $this->homeAccount('5190')]))->assertSessionHasNoErrors();

        $voucher = Voucher::query()->where('voucher_type', 'family_cost')->sole();
        $this->assertStringStartsWith('FA-', $voucher->number);
        $this->assertSame([500_00, 500_00], [(int) $voucher->total_paisa, (int) $voucher->paid_paisa]);
        $this->assertSame([10000_00, 500_00, -500_00], [$this->homeBooks('1010'), $this->homeBooks('5190'), $this->homeBooks('4988')]);
        $mark = FamilyMark::query()->sole();
        $this->assertSame([(string) $this->child->id, (string) $wife->id], [$mark->member_id, $mark->paid_by]);
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee('রাশেদা নিজের পকেট থেকে দিয়েছেন')->assertSee('খরচটি: ঝুমঝুমি');
    }

    public function test_money_given_to_the_family(): void
    {
        $this->post(route('panel.family_costs.give.store'), ['sum' => '৩০০০', 'account' => $this->homeAccount('1030'), 'by' => $this->member[Levels::OWN_SHARED]->id, 'day' => '2026-12-24', 'words' => 'বেতন পেয়ে', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'family_give')->sole();
        $this->assertStringStartsWith('FG-', $voucher->number);
        $this->assertSame([3000_00, -3000_00], [$this->homeBooks('1030'), $this->homeBooks('4988')]);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('সোহেল')->assertSee('৩,০০০')->assertSee('বেতন পেয়ে');
        $this->assertSame([(string) $this->member[Levels::OWN_SHARED]->id => 3000_00], FamilyBook::given($this->home, FamilyRights::mine(), '2026-12-01', '2026-12-31'));
    }

    public function test_what_a_form_refuses(): void
    {
        $n = Voucher::query()->count();

        foreach ([['sum' => ''], ['sum' => '0'], ['sum' => '-5']] as $bad) {
            $this->post(route('panel.family_costs.store'), $this->costForm($bad))->assertSessionHasErrors('sum');
        }
        $this->post(route('panel.family_costs.store'), $this->costForm(['day' => '2026-12-25']))->assertSessionHasErrors('day');
        $this->post(route('panel.family_costs.store'), $this->costForm(['head' => $this->homeAccount('4030')]))->assertSessionHasErrors('head');
        $this->post(route('panel.family_costs.store'), $this->costForm(['from' => $this->homeAccount('5130')]))->assertSessionHasErrors('from');
        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => (string) Str::uuid()]))->assertSessionHasErrors('family_for');
        $this->post(route('panel.family_costs.store'), $this->costForm(['from' => 'pocket', 'pocket_of' => (string) Str::uuid()]))->assertSessionHasErrors('pocket_of');
        $this->post(route('panel.family_costs.give.store'), ['sum' => '5', 'account' => $this->homeAccount('5130'), 'day' => '2026-12-24'])->assertSessionHasErrors('account');
        $this->assertSame($n, Voucher::query()->count());
    }

    // ------------------------------------------------------------- the lower levels

    public function test_the_lowest_level_writes_only_the_own_costs(): void
    {
        $me = $this->member[Levels::OWN];
        $this->as(Levels::OWN);
        $page = $this->get(route('panel.family_costs.create'))->assertOk()->assertSee('আমার নিজের')->assertDontSee('value="common"', false)->assertDontSee('সোহেল');
        // Only the name of the cash, no bank and no balance.
        $page->assertSee($this->homeAccount('1010'), false)->assertDontSee($this->homeAccount('1020'), false)->assertDontSee('১০,০০০');

        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $me->id, 'words' => 'খাতা']))->assertSessionHasNoErrors();
        $this->assertSame([(string) $me->id => 500_00], $this->sums(FamilyRights::mine()));
        // Nothing said counts as the own; the pocket is always the own one.
        $this->post(route('panel.family_costs.store'), array_diff_key($this->costForm(['from' => 'pocket']), ['family_for' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([(string) $me->id, (string) $me->id], [FamilyMark::query()->find($this->newest()->id)->member_id, FamilyMark::query()->find($this->newest()->id)->paid_by]);

        $n = Voucher::query()->count();
        foreach ([$this->head->id, $this->child->id] as $other) {
            $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $other]))->assertSessionHasErrors('family_for');
        }
        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $me->id, 'from' => $this->homeAccount('1020')]))->assertSessionHasErrors('from');
        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $me->id, 'from' => 'pocket', 'pocket_of' => $this->head->id]))->assertSessionHasErrors('pocket_of');
        $this->post(route('panel.family_costs.give.store'), ['sum' => '50', 'account' => $this->homeAccount('1010'), 'by' => $this->head->id, 'day' => '2026-12-24'])->assertSessionHasErrors('by');
        $this->post(route('panel.family_costs.give.store'), ['sum' => '50', 'account' => $this->homeAccount('1020'), 'day' => '2026-12-24'])->assertSessionHasErrors('account');
        $this->post(route('panel.family_costs.marks.store'), ['vouchers' => [$this->newest()->id], 'family_for' => 'common'])->assertForbidden();
        $this->assertSame($n, Voucher::query()->count());
    }

    /** A sum that is more than the cash holds must not tell what the cash holds. */
    public function test_the_answer_to_a_big_sum_tells_no_balance(): void
    {
        $this->as(Levels::OWN);
        $answer = $this->followingRedirects()->post(route('panel.family_costs.store'), $this->costForm(['sum' => '99000', 'family_for' => $this->member[Levels::OWN]->id]));
        $answer->assertDontSee('১০,০০০')->assertDontSee('৮৯,০০০');
    }

    public function test_the_common_level_writes_common_and_own_ones(): void
    {
        $this->as(Levels::OWN_SHARED);
        $this->post(route('panel.family_costs.store'), $this->costForm())->assertSessionHasNoErrors();
        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $this->member[Levels::OWN_SHARED]->id]))->assertSessionHasNoErrors();
        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $this->member[Levels::OWN]->id]))->assertSessionHasErrors('family_for');
        $this->assertEqualsCanonicalizing(['common' => 500_00, (string) $this->member[Levels::OWN_SHARED]->id => 500_00], $this->sums());
    }

    public function test_the_own_entry_of_the_same_day_is_corrected_and_undone_by_its_writer(): void
    {
        $me = $this->member[Levels::OWN];
        $this->as(Levels::OWN);
        $this->post(route('panel.family_costs.store'), $this->costForm(['family_for' => $me->id]))->assertSessionHasNoErrors();
        $first = $this->newest();
        $this->get(route('panel.family_costs.edit', $first))->assertOk()->assertSee('৫০০');
        $this->homeClock('2026-12-24 11:05');
        $this->put(route('panel.family_costs.update', $first), $this->costForm(['sum' => '৬৫০', 'family_for' => $me->id]))->assertSessionHasNoErrors();
        $second = $this->newest();
        $this->assertFalse($first->refresh()->isPosted());
        $this->assertSame([(string) $me->id => 650_00], array_filter($this->sums()));
        // The books keep both, and the change log says no word of it.
        $this->assertSame((string) $first->id, (string) $second->ref_voucher_id);

        // An entry of the head for this member can be read, not changed.
        $this->as(null);
        $gift = $this->familyCost('5200', 100_00, $me, 'জামা');
        $this->as(Levels::OWN);
        $this->post(route('panel.family_costs.undo', $gift), ['why' => 'wrong'])->assertRedirect(route('panel.family_costs.index'))->assertSessionHas('error');
        $this->assertTrue($gift->refresh()->isPosted());

        // The next day it is for who may change what others wrote.
        $this->homeClock('2026-12-25 00:05');
        $this->as(Levels::OWN);
        $this->post(route('panel.family_costs.undo', $second), ['why' => 'wrong'])->assertSessionHas('error');
        $this->assertTrue($second->refresh()->isPosted());
        $this->as(Levels::FULL);
        $this->post(route('panel.family_costs.undo', $second), ['why' => 'twice'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertFalse($second->refresh()->isPosted());
        $this->assertSame(100_00, array_sum($this->sums()));
    }

    // ------------------------------------------------------------- marks and corrections

    public function test_a_mark_follows_a_correction_and_the_way_it_was_paid_may_change(): void
    {
        $cost = $this->familyCost('5190', 700_00, $this->child, 'বেতন');
        $this->homeClock('2026-12-24 11:10');

        // Corrected on another page: the engine alone.
        $new = Vouchers::correct($cost, 'টাকার অঙ্ক ভুল ছিল', ['voucher_date' => '2026-12-24'], [['line_kind' => 'account', 'account_id' => $this->homeAccount('5190'), 'amount_paisa' => 800_00, 'side' => 'debit'], ['line_kind' => 'payment', 'account_id' => $this->homeAccount('1010'), 'amount_paisa' => 800_00, 'side' => 'credit']], $this->homeUserId);
        $this->assertSame((string) $this->child->id, FamilyMark::query()->find($new->id)->member_id);

        // Corrected here: it was the own pocket after all, and common.
        $this->homeClock('2026-12-24 11:20');
        $this->put(route('panel.family_costs.update', $new), $this->costForm(['sum' => '800', 'head' => $this->homeAccount('5190'), 'from' => 'pocket', 'pocket_of' => $this->member[Levels::FULL]->id]))->assertSessionHasNoErrors();
        $last = $this->newest();
        $this->assertSame(['family_cost', null, (string) $this->member[Levels::FULL]->id], [$last->voucher_type, FamilyMark::query()->find($last->id)->member_id, FamilyMark::query()->find($last->id)->paid_by]);
        $this->assertSame(['common' => 800_00], array_filter($this->sums()));
        $this->assertSame(10000_00, $this->homeBooks('1010'));

        // The picture of the receipt goes along, too.
        \App\Modules\HomeMoney\Support\Receipts::attach($last, 'businesses/x/home_receipts/2026/12/x.enc', $this->homeUserId);
        $this->put(route('panel.family_costs.update', $last), $this->costForm(['sum' => '800', 'head' => $this->homeAccount('5190'), 'from' => 'pocket', 'pocket_of' => $this->member[Levels::FULL]->id, 'words' => 'রসিদ আছে']))->assertSessionHasNoErrors();
        $last = Voucher::query()->where('status', 'posted')->where('voucher_type', 'family_cost')->sole();
        $this->assertTrue(\App\Modules\HomeMoney\Support\Receipts::has($last));

        // Undone on the page of the voucher: the costs know it, the mark hurts nobody.
        Vouchers::reverse($last, 'দুইবার লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame(0, array_sum($this->sums()));
        $this->assertSame([], FamilyBook::costs($this->home, FamilyRights::mine(), '2026-12-01', '2026-12-31'));
    }

    public function test_many_entries_are_marked_at_once(): void
    {
        $a = $this->homeEntry('expense', '5170', 100_00, words: 'ওষুধ');
        $b = $this->homeEntry('expense', '5170', 200_00, words: 'ডাক্তার');
        $income = $this->homeEntry('income', '4030', 900_00);
        $this->get(route('panel.family_costs.marks'))->assertOk()->assertSee('ওষুধ')->assertSee('ডাক্তার');
        $this->post(route('panel.family_costs.marks.store'), ['vouchers' => [$a->id, $b->id, $income->id], 'family_for' => $this->child->id])->assertSessionHasNoErrors();
        $this->assertSame([(string) $this->child->id => 300_00], array_filter($this->sums()));
        $this->assertNull(FamilyMark::query()->find($income->id));
        $this->get(route('panel.family_costs.marks'))->assertOk()->assertDontSee('ওষুধ');
        $this->post(route('panel.family_costs.marks.store'), ['family_for' => 'common'])->assertSessionHasErrors('vouchers');
    }

    /** A cost without a member opened its form with "common" as if that were the id of somebody. */
    public function test_the_form_of_a_common_cost_opens_and_odd_words_in_the_address_break_nothing(): void
    {
        $cost = $this->homeEntry('expense', '5130', 300_00);
        $this->as(null);
        $this->get(route('panel.family_costs.edit', $cost))->assertOk()->assertSee('value="common" checked', false);
        $this->get(route('panel.family_costs.create', ['head' => ['x' => 'y']]))->assertOk();
    }

    public function test_the_field_for_other_pages(): void
    {
        $html = view('family::partials.whose')->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
        $this->assertStringContainsString('name="family_for"', $html);
        $this->assertStringContainsString('ঝুমঝুমি', $html);

        $read = fn (array $said) => FamilyCosts::readFor(Request::create('/', 'POST', $said));
        $this->assertNull($read([]));
        $this->assertNull($read(['family_for' => 'common']));
        $this->assertSame((string) $this->child->id, $read(['family_for' => (string) $this->child->id]));
        $this->expectException(ValidationException::class);
        $read(['family_for' => (string) Str::uuid()]);
    }

    // ------------------------------------------------------------- the sums

    public function test_common_and_own_together_are_all_costs_of_the_books(): void
    {
        $this->familyCost('5130', 1000_00, null);
        $this->homeEntry('expense', '5110', 333_33, '2026-12-05', '1020');
        $this->familyCost('5190', 250_00, $this->child);
        $gone = $this->familyCost('5200', 99_00, $this->head);
        Vouchers::reverse($gone, 'ভুল লেখা হয়েছিল তাই', $this->homeUserId);
        FamilyCosts::cost($this->home, FamilyRights::mine(), ['head' => $this->homeAccount('5170'), 'paisa' => 77_77, 'day' => '2026-12-20', 'from' => 'pocket', 'for' => (string) $this->member[Levels::OWN]->id], $this->homeUserId);

        $books = ProfitService::totals((string) $this->home->id, '2026-12-01', '2026-12-31')['expense'];
        $rights = FamilyRights::mine();
        $this->assertSame(1000_00 + 333_33 + 250_00 + 77_77, $books);
        $this->assertSame($books, array_sum($this->sums($rights)));
        $this->assertSame($books, array_sum(array_column(FamilyBook::costs($this->home, $rights, '2026-12-01', '2026-12-31'), 'paisa')));
        $this->assertSame($books, array_sum(array_column(FamilyBook::byHeading($this->home, $rights, '2026-12-01', '2026-12-31'), 'paisa')));
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee(Money::show($books));
        $this->get(route('panel.family_costs.index', ['month' => '2026-11']))->assertOk()->assertSee('নভেম্বর')->assertSee('এখনও কিছু লেখা হয়নি');
        $this->get(route('panel.family_costs.print'))->assertOk()->assertSee(Money::show($books));
        $this->get(route('panel.family_costs.export'))->assertOk()->assertDownload('family_costs_2026-12.xlsx');
    }

    public function test_sharing_is_off_until_the_head_wants_it_and_is_only_information(): void
    {
        $brother = $this->member[Levels::OWN_SHARED];
        $this->familyCost('5130', 1000_01, null);
        $this->familyCost('5120', 200_00, $brother);
        FamilyCosts::give($this->home, FamilyRights::mine(), ['account' => $this->homeAccount('1010'), 'paisa' => 900_00, 'day' => '2026-12-24', 'by' => (string) $brother->id], $this->homeUserId);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertDontSee('ভাগের হিসাব</h2>', false);

        $this->put(route('panel.family_costs.shares.update'), ['on' => 1, 'parts' => []])->assertSessionHasErrors('on');
        $lines = \Illuminate\Support\Facades\DB::table('ledger_lines')->count();
        $this->put(route('panel.family_costs.shares.update'), ['on' => 1, 'parts' => [(string) $this->head->id => '১', (string) $brother->id => '1']])->assertSessionHasNoErrors();
        $this->assertTrue(Family::shares($this->home->refresh()));
        $this->as(null);
        $rows = collect(FamilyBook::shares($this->home, FamilyRights::mine(), '2026-12-01', '2026-12-31'))->keyBy('member_id');
        // The odd paisa goes to the first; together it is the whole.
        $this->assertSame([500_01, 500_00], [$rows[(string) $this->head->id]['part'], $rows[(string) $brother->id]['part']]);
        $this->assertSame([200_00, 900_00, 200_00], [$rows[(string) $brother->id]['own'], $rows[(string) $brother->id]['given'], $rows[(string) $brother->id]['more']]);
        $this->assertSame(-500_01, $rows[(string) $this->head->id]['more']);
        $this->assertSame($lines, \Illuminate\Support\Facades\DB::table('ledger_lines')->count());
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('কোনো দেনা-পাওনা নয়');

        // The brother reads the own line alone, the daughter nothing of it.
        $this->as(Levels::OWN_SHARED);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee(Money::show(500_00))->assertDontSee(Money::show(500_01));
        $this->as(Levels::OWN);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertDontSee('ভাগের হিসাব');
        $this->assertSame(['a' => 34, 'b' => 33, 'c' => 33], FamilyBook::divide(100, ['a' => 1, 'b' => 1, 'c' => 1]));
        $this->assertSame(['a' => -34, 'b' => -33, 'c' => -33], FamilyBook::divide(-100, ['a' => 1, 'b' => 1, 'c' => 1]));
    }

    public function test_an_own_book_beside_that_of_the_family_is_named_to_its_owner_only(): void
    {
        \App\Support\Business\BusinessSetup::create($this->homeOwner, ['name' => 'আমার নিজের খাতা', 'type' => 'personal', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('আমার নিজের খাতা');
        $this->as(Levels::FULL);
        $this->get(route('panel.family_costs.index'))->assertOk()->assertDontSee('আমার নিজের খাতা');
    }
}
