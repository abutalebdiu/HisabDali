<?php

namespace App\Modules\EduStudents\Tests;

use App\Models\Account;
use App\Models\BusinessModule;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Home\Tests\Ids;
use App\Modules\Home\Tests\WalksPages;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SchoolCosts\Support\Costs;
use App\Modules\SchoolGifts\Support\Gifts;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73 Every page of the panel, opened by somebody who may do everything but one thing: what must not be read there is read nowhere. Everything is invented. Privacy review of batch 43. */
class EduWalkPrivacyReviewTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;
    use WalksPages;

    /** The first page and the common pages that speak of single people and papers. */
    private const OWN = '#^panel(/(vouchers|parties|dues|expenses|incomes|documents|sms|audit-log).*)?$#';

    private EduGroup $five;

    private EduStudent $child;

    private EduReceipt $receipt;

    /** @var array<string, list<string>> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
        BusinessBooks::setUp($this->school);
        $this->modules(['M09', 'M11', 'M12', 'M34', 'M36', 'M41', 'M73']);
        $by = $this->eduUserId();
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->school->getKey())->where('code', '1010')->sole()->getKey();
        $this->five = $this->group('পঞ্চম', 'ক');
        $jamal = $this->guardian('অভিভাবকজামাল', '+8801711777321');
        $this->child = $this->admit($this->five, 'গোপনশিশু', 12, $jamal, on: '2026-12-01');
        $this->admit($this->five, 'আড়ালমণি', 13, $jamal, on: '2026-12-01');
        Heads::save($this->school, 'school', null, ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => true], ['' => 21357_00], '2026-12-01', $by);
        Charges::openMonth($this->school, 'school', '2027-01', $by);
        $row = collect(Charges::state($this->school, 'school', [(string) $this->child->id])[(string) $this->child->id]['rows'])->first();
        $this->receipt = Receipts::take($this->school, 'school', $jamal, [$row['id'] => 12913_00], ['account_id' => $cash, 'day' => '2027-01-12', 'key' => (string) Str::uuid()], $by);
        $fund = FundBook::add($this->school, ['name' => 'লিল্লাহ', 'kind' => Fund::LILLAH], $by);
        $gift = Gifts::take($this->school, ['kind' => 'gift', 'who' => 'new', 'name' => 'দাতাহাফিজ', 'mobile' => '+8801711888432', 'paisa' => 24681_00, 'account_id' => $cash, 'day' => '2027-01-11', 'fund_id' => '', 'words' => 'মনেরকথা', 'form_key' => (string) Str::uuid()], $by);
        $cost = Costs::write($this->school, ['kind' => 'food', 'paisa' => 3571_00, 'day' => '2027-01-11', 'pay' => 'now', 'account_id' => $cash, 'fund_id' => null, 'words' => 'চাল', 'form_key' => (string) Str::uuid()], $by);
        $teacher = Staff::add($this->school, ['name' => 'শিক্ষকরহমত', 'post' => 'teacher', 'from' => '2026-01-01', 'monthly' => 13579_00, 'rate_from' => '2026-01-01', 'pay_day' => 5], $by);
        Wages::write($this->school, '2026-12', [(string) $teacher->getKey() => ['seen' => (int) Wages::reckon($teacher->load('rates'), '2026-12')['pay']]], ['day' => '2026-12-31', 'key' => (string) Str::uuid()], $by);
        $run = Pays::pay($this->school, [(string) $teacher->getKey() => 8642_00], ['account_id' => $cash, 'day' => '2027-01-12', 'key' => (string) Str::uuid(), 'note' => null], $by);
        $all = fn (string $table) => DB::table($table)->where('business_id', $this->school->getKey())->pluck('id')->map(strval(...))->all();
        $this->ids = ['student' => $all('edu_students'), 'eduGroup' => $all('edu_groups'), 'group' => $all('edu_groups'), 'party' => $all('parties'), 'receipt' => $all('edu_receipts'), 'voucher' => $all('vouchers'), 'expense' => $all('vouchers'), 'gift' => $all('school_gifts'), 'staff' => $all('mosque_staff'), 'run' => $all('mosque_pay_runs'),
            'payment' => $all('mosque_payments'), 'fund' => [...$all('funds'), 'general'], 'account' => [...DB::table('ledger_lines')->where('business_id', $this->school->getKey())->distinct()->pluck('account_id')->map(strval(...))->all()], 'head' => $all('edu_fee_heads'), 'entry' => $all('ledger_entries'), 'journalEntry' => $all('ledger_entries')];
    }

    /** @param list<string> $modules */
    private function modules(array $modules): void
    {
        foreach ($modules as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->school->getKey(), 'module' => $module], ['enabled' => true]);
        }

        ModuleCatalog::flush();
        ModuleSwitch::flush();
        $this->openHouse('school');
    }

    /** @param list<string> $without @return array<string, string> */
    private function pagesWithout(array $without): array
    {
        $this->asEduStaff('manager', only: array_values(array_diff(Permissions::assignable(), $without)));

        $files = [];

        foreach (['school_students/print', 'school_fees/dues/print', 'school_report', 'school_costs/report', 'school_gifts/reports', 'school_gifts/reports/donors', 'school_pay/report', 'funds/report/school', 'parties/export', 'vouchers/export', 'expenses/export'] as $page) {
            $response = $this->get('/panel/'.$page.'?export=xlsx');
            $response->getStatusCode() === 200 && $files[$page.' (Excel)'] = self::text((string) (method_exists($response->baseResponse, 'getFile') || ! $response->getContent() ? $response->streamedContent() : $response->getContent()));
        }

        // Without ids: a random one may hold the figures of a sum.
        return array_map(Ids::without(...), $files + $this->walk($this->ids));
    }

    /** What an old phone would fetch: rows of the last moments wait for the next time. */
    private function later(): string
    {
        $this->travel(10)->minutes();

        return $this->phone();
    }

    public function test_who_may_do_everything_but_see_people_and_their_money_reads_neither(): void
    {
        $this->assertSame([], $this->readable(['গোপনশিশু', 'আড়ালমণি']));
        $area = fn (string ...$keys) => array_map(fn (string $k) => 'education.school.'.$k, $keys);
        $without = $area('student.view', 'fee.view', 'gift.view', 'pay.view');
        $pages = $this->pagesWithout($without);
        $this->assertGreaterThan(150, count($pages));
        $people = ['child' => ['গোপনশিশু', 'আড়ালমণি'], 'guardian' => ['অভিভাবকজামাল'], 'mobile of the guardian' => ['1711777321', '1711-777321', '১৭১১-৭৭৭৩২১', '১৭১১৭৭৭৩২১'], 'donor' => ['দাতাহাফিজ'], 'mobile of the donor' => ['1711888432', '1711-888432', '১৭১১-৮৮৮৪৩২', '১৭১১৮৮৮৪৩২'], 'words of a gift' => ['মনেরকথা']];
        // That somebody was put on the list of donors stands in the change log, as in a mosque (CommunityPeople); what he gave does not.
        $this->assertSame([], array_values(array_diff($this->leaks($pages, $people), ['donor on panel/audit-log'])));
        // The name of a teacher stands in the lists to pick from; what he earns is not beside it.
        $pay = [...$this->sums(13579), ...$this->sums(8642), ...$this->sums(4937)];
        $this->assertSame([], $this->leaks(array_filter($pages, fn (string $html) => str_contains($html, 'শিক্ষকরহমত')), ['pay' => $pay]));
        // The books keep their sums, without who; the first page and the lists of vouchers say nothing of them.
        $private = ['fee' => [...$this->sums(21357), ...$this->sums(12913), ...$this->sums(8444), ...$this->sums(29801)], 'gift' => $this->sums(24681), 'pay' => $pay];
        $this->assertSame([], $this->leaks(array_filter($pages, fn (string $at) => preg_match(self::OWN, $at) === 1, ARRAY_FILTER_USE_KEY), $private));
        // On the phone the same: sums of the books, and nowhere the id of one of them.
        $phone = $this->later();
        $this->assertSame([], $this->leaks(['phone' => $phone], $people));
        $who = Party::query()->withoutGlobalScope('business')->whereIn('name', ['অভিভাবকজামাল', 'দাতাহাফিজ'])->pluck('id')->map(strval(...))->all();
        $this->assertCount(2, $who);
        $this->assertSame([], $this->leaks(['phone' => $phone], ['id' => $who]));
        $teacher = (string) Party::query()->withoutGlobalScope('business')->where('name', 'শিক্ষকরহমত')->sole()->getKey();
        $rows = collect(preg_split('/(?<=\]\})(?=\{"[a-z_]+":\[)/', $phone) ?: [])->flatMap(fn (string $page) => (array) json_decode($page, true))->flatten(1)->map(fn ($row) => (string) json_encode($row));
        $this->assertGreaterThan(5, $rows->count());
        $this->assertSame([], $this->leaks($rows->filter(fn (string $row) => str_contains($row, $teacher))->all(), ['pay' => $pay]));

        // Not because the phone gets nothing at all; the name of a child it never gets.
        $this->openHouse('school');
        $phone = $this->later();
        $this->assertSame(['guardian on phone', 'donor on phone'], array_values(array_intersect($this->leaks(['phone' => $phone], $people), ['child on phone', 'guardian on phone', 'donor on phone'])));
    }

    /** Pages without an id that open for the reader. @return list<string> */
    private function opening(string $pattern): array
    {
        $out = [];

        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && $route->parameterNames() === [] && preg_match($pattern, $route->uri()) === 1) {
                $this->get('/'.$route->uri())->isOk() && $out[] = $route->uri();
            }
        }

        return $out;
    }

    public function test_who_works_in_the_office_or_only_looks(): void
    {
        $this->asEduStaff('data_entry');
        $this->assertSame([], $this->opening('#^panel/(school_pay|school_costs|funds|school_report|school_fee_heads|school_messages|school_fees/(month|ask|settings))#'));
        $this->assertNotSame([], $this->opening('#^panel/school_(students|fees|gifts)#'));
        $this->openHouse('school');
        $this->asEduStaff('viewer');
        $this->assertSame([], $this->opening('#^panel/school_#'));
        $this->assertSame([], $this->leaks(['first page' => (string) $this->get(route('panel.home'))->getContent(), 'vouchers' => (string) $this->get(route('panel.vouchers.index'))->getContent()],
            ['child' => ['গোপনশিশু'], 'guardian' => ['অভিভাবকজামাল'], 'donor' => ['দাতাহাফিজ'], 'pay' => [...$this->sums(13579), ...$this->sums(8642)], 'gift' => $this->sums(24681), 'fee' => [...$this->sums(21357), ...$this->sums(12913)]]));
    }

    /** Committees, meetings, members and works belong to a mosque, an association, a building and a club; the page of the other house to a coaching centre. */
    public function test_a_school_opens_nothing_of_a_mosque_or_a_club_and_no_worker(): void
    {
        $this->assertSame([], $this->opening('#^panel/(committees|meetings|mosque_|club_|coop_|building_|flats|flat_|workers|coaching_)#'));
        $this->assertNotContains('worker', Party::offeredRoles($this->school->fresh()));
        $this->assertStringNotContainsString('value="worker"', (string) $this->get(route('panel.parties.create'))->getContent());
        $this->post(route('panel.parties.store'), ['name' => 'নমুনা রহিম', 'roles' => ['worker']])->assertSessionHasErrors();
        $this->assertSame(0, DB::table('party_roles')->where('role_key', 'worker')->count());
    }

    /** The module is switched off: nothing of it opens, for the owner neither. */
    public function test_a_school_that_is_switched_off_opens_nothing(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->school->getKey())->where('module', 'M73')->update(['enabled' => false]);
        ModuleCatalog::flush();
        ModuleSwitch::flush();
        $this->openHouse('school');
        $this->assertSame([], $this->opening('#^panel/(school_|funds)#'));
        $this->get(route('panel.school_students.show', $this->child))->assertStatus($this->get(route('panel.school_students.index'))->getStatusCode())->assertDontSee('গোপনশিশু');
        $this->post(route('panel.school_students.leave.save', $this->child), ['day' => '2027-01-12', 'why' => 'other']);
        $this->assertTrue($this->child->fresh()->isHere());
    }
}
