<?php

namespace App\Modules\ClubYear\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubGifts\Support\Things;
use App\Modules\ClubPeople\Database\Seeders\ClubDemoSeeder;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\ClubYear\Models\ClubYear;
use App\Modules\ClubYear\Support\AuditBook;
use App\Modules\ClubYear\Support\YearFigures;
use App\Modules\ClubYear\Support\YearReports;
use App\Modules\ClubYear\Support\YearSections;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Meetings\Support\Decisions;
use App\Modules\Meetings\Support\Meetings;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\YearChecks;
use App\Modules\YearClose\Support\YearCloses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/** M51.05 The annual report of a club and the file for the audit. Added by hand (batch 32). */
class ClubYearTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    /** A year that is over: the clock of these tests stands in August 2027. */
    private const YEAR = ['name' => '2026-27', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30'];

    private Party $donor;

    private Fund $fund;

    private Voucher $cost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
        $this->clubClock('2027-08-10 11:00');
        $member = $this->clubMember(since: '2026-01-01');
        $this->clubMember('নতুন সদস্য', '+8801711000702', '2026-09-01');
        $gone = $this->clubMember('আগের সদস্য', '+8801711000703', '2026-02-01');
        People::end($this->club, People::MEMBER, $gone, '2026-12-31', 'চলে গেছেন');
        $this->donor = $this->clubDonor();
        $this->fund = FundBook::add($this->club, ['name' => 'শীতবস্ত্র', 'kind' => Fund::PURPOSE, 'what_for' => 'কম্বল'], $this->clubUserId);
        $work = Works::save($this->club, Works::PROGRAM, null, ['name' => 'কম্বল বিতরণ', 'starts_on' => '2026-11-01', 'budget_paisa' => 9000_00, 'started' => true], $this->clubUserId);
        $grant = Grants::save($this->club, null, ['party_id' => (string) $this->donor->getKey(), 'name' => 'শীত ২০২৬', 'agreed_on' => '2026-10-01', 'promised_paisa' => 20000_00, 'purpose' => 'কম্বল', 'operation_id' => (string) $work->getKey()], $this->clubUserId);
        ClubDues::set($this->club, [(string) $member->getKey()], 200_00, 'monthly', '2026-07-01', $this->clubUserId);
        $this->gives('subscription', 200, $member, '2026-08-05');
        $this->gives('grant', 8000, $this->donor, '2026-11-05', ['grant_id' => (string) $grant->getKey(), 'fund_id' => (string) $this->fund->getKey()]);
        // After the year: counts nowhere in it.
        $this->gives('grant', 5000, $this->donor, '2027-07-15', ['grant_id' => (string) $grant->getKey(), 'fund_id' => (string) $this->fund->getKey()]);
        $this->cost = $this->spends(3000, '2026-12-01', $this->fund, (string) $work->getKey());
        $this->spends(500, '2027-02-01');
        Things::take($this->club, ['who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'got_on' => '2026-12-05', 'what' => 'কম্বল', 'how_much' => '৪০টি'], $this->clubUserId);
    }

    /** @param array<string, mixed> $more */
    private function gives(string $kind, int $taka, Party $who, string $day, array $more = []): void
    {
        Gifts::take($this->club, $more + ['kind' => $kind, 'who' => 'known', 'party_id' => (string) $who->getKey(), 'paisa' => $taka * 100, 'account_id' => $this->clubCash, 'day' => $day], $this->clubUserId);
    }

    private function spends(int $taka, string $day, ?Fund $fund = null, ?string $work = null, string $words = 'দোকানের বিল'): Voucher
    {
        $id = (string) Account::withoutGlobalScope('business')->where('business_id', $this->club->getKey())->where('code', '5290')->sole()->getKey();

        return CategoryVouchers::record($this->club, 'expense', ['voucher_date' => $day, 'notes' => $words, 'operation_id' => $work, 'lines' => [['account_id' => $id, 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->clubCash, 'amount_paisa' => $taka * 100]], 'fund_id' => $fund?->getKey()], $this->clubUserId);
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(club_years|funds|reports|committees|meetings|community_works)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    /** The texts of every sheet of a file: name => XML. @return array<string, string> */
    private function sheets(TestResponse $answer): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($answer->baseResponse->getFile()->getPathname()));
        preg_match_all('/<sheet name="([^"]+)"/', (string) $zip->getFromName('xl/workbook.xml'), $names);

        return array_combine($names[1], array_map(fn (int $i) => (string) $zip->getFromName('xl/worksheets/sheet'.($i + 1).'.xml'), array_keys($names[1])));
    }

    public function test_the_figures_of_a_year_come_from_the_books_and_agree(): void
    {
        $f = YearFigures::read($this->club, self::YEAR);
        $this->assertSame(['start' => 2, 'joined' => 1, 'left' => 1, 'end' => 2], $f['members']);
        $sum = fn (string $side) => array_sum(array_column($f['heads'][$side], 'paisa'));
        $this->assertSame([8200_00, 3500_00], [$sum('income'), $sum('expense')]);
        $this->assertSame([['code' => '1010', 'opening' => 0, 'in' => 18200_00, 'out' => 3500_00, 'closing' => 14700_00]], $f['accounts']);
        $this->assertSame(14700_00, array_sum(array_column($f['receipts']['in'], 'paisa')) - array_sum(array_column($f['receipts']['out'], 'paisa')));
        $this->assertSame(14700_00, array_sum(array_column($f['funds'], 'closing')));
        $this->assertSame([$f['sheet']['debit'], 14700_00], [$f['sheet']['credit'], $f['sheet']['debit']]);
        $this->assertSame(['subscription' => 200_00, 'grant' => 8000_00], array_filter($f['gave']));
        // What came and was spent after the year is not told in it.
        $this->assertSame([['name' => 'শীত ২০২৬', 'promised' => 20000_00, 'came_year' => 8000_00, 'came' => 8000_00, 'spent' => 3000_00, 'left' => 5000_00]], $f['grants']);
        $this->assertSame([['name' => 'কম্বল বিতরণ', 'budget' => 9000_00, 'given' => 8000_00, 'spent' => 3000_00], ['name' => null, 'budget' => null, 'given' => 200_00, 'spent' => 500_00]], $f['works']);
        $this->assertFalse($f['closed']);
        $this->assertStringNotContainsString($this->donor->name, (string) json_encode($f, JSON_UNESCAPED_UNICODE));

        // A role that was only put away, without a last day: the day in Dhaka counts, not that of London (1 July, 2 at night).
        $away = $this->clubMember('রাতে বাদ পড়া সদস্য', '+8801711000704', '2026-01-01');
        DB::table('party_roles')->where('party_id', $away->getKey())->where('role_key', 'member')->update(['archived_at' => '2026-06-30 20:00:00']);
        $this->assertSame(['start' => 3, 'joined' => 1, 'left' => 2, 'end' => 2], YearFigures::read($this->club, self::YEAR)['members']);

        // The year after has this one beside it.
        $next = YearFigures::read($this->club, ['name' => '2027-28', 'starts_on' => '2027-07-01', 'ends_on' => '2028-06-30']);
        $this->assertSame(['2027-08-10', 8200_00], [$next['until'], array_sum(array_column($next['heads']['income'], 'before'))]);
        $this->assertSame([14700_00, 19700_00], [$next['accounts'][0]['opening'], $next['accounts'][0]['closing']]);
    }

    public function test_pages_words_final_and_open_again(): void
    {
        $this->complete($this->get(route('panel.club_year.index')))->assertSee('২০২৬-২৭')->assertSee('বছর চলছে')->assertSee(route('panel.funds.index'), false);
        $at = self::YEAR['starts_on'];
        $this->complete($this->get(route('panel.club_year.show', $at)))->assertSee('কম্বল বিতরণ')->assertSee('এই হিসাবের নিরীক্ষা (অডিট) হয়নি')->assertSee('এখনো বন্ধ করা হয়নি')->assertSee('নিজের জমানো তহবিল')->assertDontSee($this->donor->name)->assertDontSee('01711');
        $this->complete($this->get(route('panel.club_year.edit', $at)));
        $this->put(route('panel.club_year.update', $at), ['did' => 'শীতে ৪০ জনকে কম্বল দেওয়া হয়েছে।', 'plans' => 'পাঠাগার', 'thanks' => '', 'registration' => 'নিজের মতো লেখা'])->assertSessionHasNoErrors();
        $row = ClubYear::query()->sole();
        $this->assertSame(['draft', 'পাঠাগার', null, null], [$row->state, $row->plans, $row->thanks, $row->figures]);
        $paper = $this->complete($this->get(route('panel.club_year.paper', $at)))->assertSee('খসড়া, এখনো চূড়ান্ত নয়')->assertSee('শীতে ৪০ জনকে')->assertSee('কোষাধ্যক্ষ')->assertSee('নিজের মতো লেখা');
        $this->assertStringNotContainsString('class="stamp"', (string) $paper->getContent());

        // A draft follows the books, a final one does not.
        $this->spends(100, '2027-03-01');
        $this->get(route('panel.club_year.show', $at))->assertSee('৳৩,৬০০.০০');
        $this->post(route('panel.club_year.finish', $at))->assertSessionHasNoErrors();
        $this->post(route('panel.club_year.finish', $at))->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(['final', $this->clubUserId], [$row->state, (string) $row->final_by]);
        $this->assertFalse(YearReports::stale($this->club, $row));
        $this->put(route('panel.club_year.update', $at), ['did' => 'অন্য কথা'])->assertSessionHasErrors('form');
        $this->get(route('panel.club_year.edit', $at))->assertRedirect(route('panel.club_year.show', $at));

        $this->clubClock('2027-08-11 11:00');
        $this->spends(50, '2027-04-01');
        $this->assertTrue(YearReports::stale($this->club, $row));
        $this->complete($this->get(route('panel.club_year.show', $at)))->assertSee('৳৩,৬০০.০০')->assertDontSee('৳৩,৬৫০.০০')->assertSee('খাতায় কিছু বদলেছে');
        $this->get(route('panel.club_year.index'))->assertSee('চূড়ান্ত করার পর খাতার হিসাব বদলেছে');

        $this->post(route('panel.club_year.reopen', $at), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.club_year.reopen', $at), ['reason' => 'এপ্রিলের একটা বিল বাদ ছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', null, 'শীতে ৪০ জনকে কম্বল দেওয়া হয়েছে।'], [$row->refresh()->state, $row->figures, $row->did]);
        $this->get(route('panel.club_year.show', $at))->assertSee('৳৩,৬৫০.০০');
        $log = AuditLog::query()->where('event', 'like', 'community.club.report.%')->orderBy('id')->get();
        $this->assertSame(['community.club.report.saved', 'community.club.report.final', 'community.club.report.reopened'], $log->pluck('event')->all());
        $this->assertStringContainsString('এপ্রিলের একটা বিল বাদ ছিল', $log->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('৪০ জনকে', $log->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_a_running_year_can_be_looked_at_but_not_made_final(): void
    {
        $this->complete($this->get(route('panel.club_year.show', '2027-07-01')))->assertSee('বছর শেষ হলে');
        $this->post(route('panel.club_year.finish', '2027-07-01'))->assertSessionHasErrors('form');
        $this->assertSame(0, ClubYear::query()->count());
        $this->get(route('panel.club_year.show', '2028-07-01'))->assertNotFound();
        $this->get(route('panel.club_year.show', '2026-08-01'))->assertNotFound();
        $this->assertThrows(fn () => YearReports::reopen($this->club, self::YEAR, 'কোনো কারণ'), ClubException::class);
    }

    public function test_givers_are_named_only_when_ticked_and_when_they_agree(): void
    {
        $at = self::YEAR['starts_on'];
        $this->put(route('panel.club_year.update', $at), ['show_names' => '1'])->assertSessionHasNoErrors();
        $this->get(route('panel.club_year.show', $at))->assertOk()->assertDontSee($this->donor->name);
        CommunityPerson::query()->where('party_id', $this->donor->getKey())->update(['show_name' => true, 'show_name_on' => '2027-01-01']);
        $this->get(route('panel.club_year.show', $at))->assertOk()->assertSee('নাম দেখাতে রাজি আছেন: '.$this->donor->name);
        $this->post(route('panel.club_year.finish', $at))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($this->donor->name, (string) json_encode(ClubYear::query()->sole()->figures, JSON_UNESCAPED_UNICODE));
        // Taken back later: the frozen report names nobody any more.
        CommunityPerson::query()->where('party_id', $this->donor->getKey())->update(['show_name' => false]);
        $this->get(route('panel.club_year.paper', $at))->assertOk()->assertDontSee($this->donor->name);
    }

    public function test_committee_and_decisions_for_whoever_may_see_them(): void
    {
        $committee = Committees::save($this->club, null, ['name' => 'কমিটি ২০২৬', 'kind' => 'managing', 'from_on' => '2026-01-01'], $this->clubUserId);
        Seats::add($committee, ['post' => 'treasurer', 'who' => 'new', 'name' => 'হিসাব রক্ষক সাহেব', 'from_on' => '2026-01-01'], $this->clubUserId);
        $meeting = Meetings::save($this->club, null, ['kind' => 'annual', 'number' => 1, 'day' => '2026-10-10', 'invites' => 'nobody'], $this->clubUserId);
        Meetings::hold($meeting, ['came_count' => 12]);
        [$one, $two] = [Decisions::save($meeting->refresh(), null, ['words' => 'শীতে কম্বল দেওয়া হবে', 'all_agreed' => true], $this->clubUserId), Decisions::save($meeting->refresh(), null, ['words' => 'গোপন ঝগড়ার কথা', 'all_agreed' => true], $this->clubUserId)];
        $at = self::YEAR['starts_on'];
        $this->complete($this->get(route('panel.club_year.edit', $at)))->assertSee('গোপন ঝগড়ার কথা');
        $this->put(route('panel.club_year.update', $at), ['decisions' => [(string) $one->getKey(), (string) Str::uuid()]])->assertSessionHasNoErrors();
        $this->assertSame([(string) $one->getKey()], ClubYear::query()->sole()->decisions);
        $this->complete($this->get(route('panel.club_year.paper', $at)))->assertSee('হিসাব রক্ষক সাহেব')->assertSee('শীতে কম্বল দেওয়া হবে')->assertDontSee('গোপন ঝগড়ার কথা')->assertSee('সিদ্ধান্ত হয়েছে');

        $this->asClubStaff('manager', ['community.club.committee.view', 'community.club.meeting.view']);
        $this->get(route('panel.club_year.show', $at))->assertOk()->assertDontSee('হিসাব রক্ষক সাহেব')->assertDontSee('শীতে কম্বল দেওয়া হবে');
        $this->put(route('panel.club_year.update', $at), ['did' => 'কাজ'])->assertSessionHasNoErrors();
        $this->assertSame([(string) $one->getKey()], ClubYear::query()->sole()->decisions);
    }

    public function test_the_annual_report_in_excel_has_a_sheet_for_each_part(): void
    {
        $sheets = $this->sheets($this->get(route('panel.club_year.excel', self::YEAR['starts_on']))->assertOk());
        $this->assertSame(['বার্ষিক প্রতিবেদন', 'সদস্য', 'আয়', 'খরচ', 'টাকা আসা-যাওয়ার হিসাব', 'ফান্ড ধরে', 'প্রকল্প ও অনুষ্ঠান ধরে', 'শর্তসহ অনুদান', 'সদস্য ও দাতারা মোট যা দিয়েছেন', 'পাওয়া জিনিস', 'যা আছে আর যা দেনা'], array_keys($sheets));
        $this->assertStringContainsString('<v>14700.00</v>', $sheets['টাকা আসা-যাওয়ার হিসাব']);
        $this->assertStringNotContainsString($this->donor->name, implode('', $sheets));
        $this->assertSame(1, AuditLog::query()->where('event', 'community.club.report.exported')->count());
    }

    public function test_the_file_for_the_audit_agrees_with_itself(): void
    {
        Vouchers::reverse($this->cost, 'ভুল দোকানের নামে লেখা', $this->clubUserId);
        $this->spends(2500, '2026-12-02', $this->fund, words: 'কম্বলের বিল');
        $page = $this->complete($this->get(route('panel.club_year.audit', self::YEAR['starts_on'])))->assertSee('নিরীক্ষক')->assertSee('লেখা বাতিল করা হয়েছে');
        $this->assertStringContainsString('name="names"', (string) $page->getContent());

        // Read in one go and piece by piece: the same rows and sums.
        $rows = [];

        foreach ([2000, 3] as AuditBook::$chunk) {
            $book = AuditBook::write($this->club, self::YEAR, false);
            @unlink($book['path']);
            $this->assertSame([], array_filter($book['checks'], fn (array $c) => ! $c['ok']));
            $this->assertCount(8, $book['checks']);
            $rows[] = $book['rows'];
        }

        AuditBook::$chunk = 2000;
        $this->assertSame($rows[0], $rows[1]);

        $sheets = $this->sheets($this->get(route('panel.club_year.audit.file', self::YEAR['starts_on']))->assertOk());
        $this->assertSame('এই ফাইলে কী আছে', array_key_first($sheets));
        foreach (['রেওয়ামিল', 'বছরের সব লেখা', 'বাতিল করা লেখা', 'হিসাব বন্ধের পরে লেখা', 'চাঁদা, দান ও অনুদান', 'সম্পদের দাম', 'ব্যাংকের সঙ্গে মেলানো', 'খোলা চেক', 'কাগজের ছবি ছাড়া লেখা'] as $name) {
            $this->assertArrayHasKey($name, $sheets);
        }
        $this->assertStringContainsString('নিরীক্ষা (অডিট) হয়নি', $sheets['এই ফাইলে কী আছে']);
        $this->assertStringNotContainsString('মেলেনি', $sheets['এই ফাইলে কী আছে']);
        $this->assertStringContainsString('ভুল দোকানের নামে লেখা', $sheets['বাতিল করা লেখা']);
        $this->assertStringContainsString('কম্বলের বিল', $sheets['কাগজের ছবি ছাড়া লেখা']);
        $this->assertStringNotContainsString($this->donor->name, implode('', $sheets));
        // Debit and credit of every line of the sheet are those of the books.
        $lines = DB::table('ledger_lines')->where('business_id', $this->club->getKey())->whereBetween('entry_date', [self::YEAR['starts_on'], self::YEAR['ends_on']]);
        $this->assertSame((clone $lines)->count() + 1, substr_count($sheets['বছরের সব লেখা'], '<row>'));

        $with = $this->sheets($this->get(route('panel.club_year.audit.file', [self::YEAR['starts_on'], 'names' => 1]))->assertOk());
        $this->assertStringContainsString($this->donor->name, $with['চাঁদা, দান ও অনুদান']);
        $this->assertStringContainsString($this->donor->name, $with['বছরের সব লেখা']);
        $this->assertSame([false, true], AuditLog::query()->where('event', 'community.club.report.audit_file')->orderBy('id')->get()->map(fn ($l) => ((array) $l->meta)['names'])->all());
        $this->assertStringNotContainsString($this->donor->name, AuditLog::query()->where('event', 'community.club.report.audit_file')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_the_file_keeps_who_wants_no_name_and_reasons_that_name_somebody(): void
    {
        $shy = $this->clubDonor('লুকানো দাতা', '+8801711000722');
        $this->gives('donation', 700, $shy, '2027-01-05', ['hide_name' => true]);
        $wrong = Gifts::take($this->club, ['kind' => 'donation', 'who' => 'known', 'party_id' => (string) $this->donor->getKey(), 'paisa' => 900_00, 'account_id' => $this->clubCash, 'day' => '2027-01-06'], $this->clubUserId);
        Gifts::reverse($wrong, 'টাকাটা '.$this->donor->name.' দেননি', $this->clubUserId);
        $this->assertStringNotContainsString($this->donor->name, implode('', $this->sheets($this->get(route('panel.club_year.audit.file', self::YEAR['starts_on']))->assertOk())));

        $with = implode('', $this->sheets($this->get(route('panel.club_year.audit.file', [self::YEAR['starts_on'], 'names' => 1]))->assertOk()));
        $this->assertStringContainsString('টাকাটা '.$this->donor->name, $with);
        $this->assertStringNotContainsString('লুকানো দাতা', $with);
    }

    public function test_a_closed_year_still_shows_its_income_and_agrees(): void
    {
        $before = YearFigures::read($this->club, self::YEAR);
        $checks = YearChecks::run($this->club->refresh(), self::YEAR);
        YearCloses::close($this->club, self::YEAR['starts_on'], array_keys($checks['look']), null, null, $this->clubUserId);
        $f = YearFigures::read($this->club, self::YEAR);
        $this->assertTrue($f['closed']);
        $this->assertTrue(YearFigures::same($before, $f));
        $book = AuditBook::write($this->club, self::YEAR, false);
        @unlink($book['path']);
        $this->assertSame([], array_filter($book['checks'], fn (array $c) => ! $c['ok']));
        $this->complete($this->get(route('panel.club_year.show', self::YEAR['starts_on'])))->assertDontSee('এখনো বন্ধ করা হয়নি');
    }

    public function test_the_demo_club_has_a_fund_for_a_purpose_and_a_draft(): void
    {
        $this->clubOwner->forceFill(['mobile' => '+8801711000001'])->save();
        auth()->logout();

        foreach ([1, 2] as $time) {
            $this->seed(ClubDemoSeeder::class);
        }

        $club = ClubDemoSeeder::business();
        $fund = Fund::query()->withoutGlobalScope('business')->where('business_id', $club->getKey())->sole();
        $this->assertSame(3500_00, Funds::money((string) $club->getKey(), (string) $fund->getKey()));
        $this->assertSame('draft', ClubYear::query()->withoutGlobalScope('business')->where('business_id', $club->getKey())->sole()->state);
        $this->club = $club;
        $this->asClubOwner();
        $this->complete($this->get(route('panel.club_year.paper', '2027-07-01')))->assertSee('পাঠাগারের বই');
        $this->complete($this->get(route('panel.funds.index')))->assertSee('শিশুদের জন্য বই কেনা');
    }

    public function test_every_page_in_english_and_nobody_without_the_right(): void
    {
        $at = self::YEAR['starts_on'];

        foreach ([route('panel.club_year.index'), route('panel.club_year.show', $at), route('panel.club_year.edit', $at), route('panel.club_year.paper', $at), route('panel.club_year.audit', $at)] as $url) {
            app()->setLocale('en');
            $page = $this->complete($this->withSession(['locale' => 'en'])->get($url));
            $this->assertStringContainsString('ear', (string) $page->getContent());
        }

        app()->setLocale('bn');
        $this->asClubStaff('data_entry');
        $this->get(route('panel.club_year.index'))->assertForbidden();
        $this->get(route('panel.club_year.audit.file', $at))->assertForbidden();
        $this->asClubStaff('viewer');
        $this->get(route('panel.club_year.show', $at))->assertOk()->assertDontSee(route('panel.club_year.audit', $at), false);
        $this->get(route('panel.club_year.audit', $at))->assertForbidden();
        $this->post(route('panel.club_year.finish', $at))->assertForbidden();
    }

    public function test_the_file_names_nobody_for_whoever_may_not_see_donors(): void
    {
        $this->asClubStaff('manager', ['community.club.donor.view']);
        $page = $this->get(route('panel.club_year.audit', self::YEAR['starts_on']))->assertOk();
        $this->assertStringNotContainsString('name="names"', (string) $page->getContent());
        $sheets = $this->sheets($this->get(route('panel.club_year.audit.file', [self::YEAR['starts_on'], 'names' => 1]))->assertOk());
        $this->assertStringNotContainsString($this->donor->name, implode('', $sheets));
    }

    public function test_another_club_has_its_own_and_a_closed_club_forgets_the_words(): void
    {
        YearReports::save($this->club, self::YEAR, ['did' => 'আমাদের কথা'], $this->clubUserId);
        YearReports::finish($this->club, self::YEAR, $this->clubUserId);
        ['user' => $user, 'business' => $other] = $this->signInOwner('club');
        $this->openBusinessAs($user, $other);
        $this->get(route('panel.club_year.show', self::YEAR['starts_on']))->assertNotFound();
        $this->get(route('panel.club_year.show', '2027-07-01'))->assertOk()->assertDontSee('আমাদের কথা');

        YearReports::forget($this->clubUserId);
        $row = ClubYear::query()->withoutGlobalScope('business')->where('business_id', $this->club->getKey())->sole();
        $this->assertSame('আমাদের কথা', $row->did);
        $this->club->forceFill(['status' => 'closed'])->save();
        YearReports::forget($this->clubUserId);
        $this->assertNull($row->refresh()->did);
        $this->assertArrayNotHasKey('committees', $row->figures);
        $this->assertArrayHasKey('heads', $row->figures);
        $this->assertNotSame([], YearSections::of($row->figures));
    }
}
