<?php

namespace App\Modules\ClubGifts\Tests;

use App\Models\Account;
use App\Models\BusinessModule;
use App\Models\User;
use App\Models\VoucherLine;
use App\Modules\ClubGifts\Models\ClubForeignCheck;
use App\Modules\ClubGifts\Models\ClubForeignPaper;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubGrant;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubGifts\Support\ForeignChecks;
use App\Modules\ClubGifts\Support\ForeignPapers;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubGifts\Support\Things;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Tests\ClubSetup;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueDonations\Support\DonationException;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\Things as MosqueThings;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M51.02 Money and goods from abroad: shut at the start, by every door; open only with the opinion of a lawyer and the papers of the club. Added by hand (batch 31). */
class ForeignTest extends TestCase
{
    use ClubSetup;
    use RefreshDatabase;

    private Party $abroad;

    private CommunityWork $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClub();
        $this->abroad = People::add($this->club, People::DONOR, ['name' => 'হেল্প ফান্ড', 'donor_from' => 'organisation', 'donor_country' => 'যুক্তরাজ্য'], $this->clubUserId);
        $this->project = Works::save($this->club, Works::PROGRAM, null, ['name' => 'পাঠাগারের বই', 'starts_on' => '2026-11-01', 'started' => true], $this->clubUserId);
    }

    private function super(): User
    {
        return tap($this->signInAdmin(), fn () => $this->asClubOwner());
    }

    private function openPlatform(): ClubForeignCheck
    {
        return ForeignChecks::open(['given_by' => 'অ্যাডভোকেট নমুনা', 'number' => 'মত-৭', 'issued_on' => '2026-12-20', 'words' => 'নিবন্ধিত সংগঠন অনুমোদিত প্রকল্পে নিতে পারে।'], $this->super());
    }

    private function openClub(string $until = '2030-01-01'): ClubForeignPaper
    {
        return ForeignPapers::save($this->club, ['number' => '1234', 'registered_on' => '2026-06-01', 'valid_until' => $until, 'account_id' => $this->clubBank], $this->clubUserId);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function data(array $more = []): array
    {
        return $more + ['kind' => 'foreign', 'party_id' => (string) $this->abroad->getKey(), 'paisa' => 50000_00, 'account_id' => $this->clubBank, 'operation_id' => (string) $this->project->getKey(), 'day' => '2026-12-22', 'approval_no' => 'অনুমোদন-৯', 'approval_on' => '2026-12-01'];
    }

    /** @param array<string, mixed> $more @return array<string, mixed> what the form sends */
    private function form(array $more = []): array
    {
        return $more + ['party_id' => (string) $this->abroad->getKey(), 'operation_id' => (string) $this->project->getKey(), 'amount' => '৫০০০০', 'day' => '2026-12-22', 'approval_no' => 'অনুমোদন-৯', 'approval_on' => '2026-12-01', 'form_key' => (string) Str::uuid()];
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (ClubException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** @param array<string, mixed> $header @param array<string, mixed> $meta */
    private function voucher(array $header = [], array $meta = [], ?string $account = null): void
    {
        SystemAccounts::ensure($this->club, '4984');
        SystemAccounts::ensure($this->club, '4971');
        Vouchers::create($this->club, 'club_gift', $header + ['voucher_date' => '2026-12-22', 'party_id' => (string) $this->abroad->getKey(), 'operation_id' => (string) $this->project->getKey(), 'meta' => $meta + ['kind' => 'foreign', 'approval_no' => '9', 'approval_on' => '2026-12-01']], [['line_kind' => VoucherLine::PAYMENT, 'account_id' => $account ?? $this->clubBank, 'amount_paisa' => 100_00]], $this->clubUserId);
    }

    public function test_it_is_shut_for_everybody_at_the_start_by_every_door(): void
    {
        $this->assertSame('platform', Foreign::closed($this->club));
        $page = route('panel.club_gifts.foreign.index');
        $this->get($page)->assertOk()->assertSee('একজন আইনজীবী এই অংশটি দেখে মত না দেওয়া পর্যন্ত এটি সবার জন্য বন্ধ')->assertSee('বিদেশে থাকা বাংলাদেশির টাকাও এর মধ্যে পড়তে পারে')->assertDontSee(route('panel.club_gifts.foreign.create'));
        $this->get(route('panel.club_gifts.foreign.create'))->assertRedirect($page);
        $this->get(route('panel.club_gifts.foreign.paper'))->assertRedirect($page);
        $this->post(route('panel.club_gifts.foreign.store'), $this->form())->assertSessionHasErrors('form');
        $this->post(route('panel.club_gifts.foreign.paper.save'), ['number' => '1', 'registered_on' => '2026-06-01', 'valid_until' => '2030-01-01', 'account_id' => $this->clubBank])->assertSessionHasErrors('form');
        // The ordinary form knows no such kind and does not take the donor either.
        $form = $this->form(['who' => 'known', 'account_id' => $this->clubCash]);
        $this->post(route('panel.club_gifts.store'), ['kind' => 'foreign'] + $form)->assertSessionHasErrors('kind');
        $this->get(route('panel.club_gifts.create'))->assertDontSee('হেল্প ফান্ড');

        foreach (['donation', 'grant'] as $kind) {
            $this->post(route('panel.club_gifts.store'), ['kind' => $kind] + $form)->assertSessionHasErrors('party_id');
        }

        $this->post(route('panel.club_gifts.things.store'), ['who' => 'known', 'party_id' => (string) $this->abroad->getKey(), 'what' => 'বই', 'got_on' => '2026-12-20', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('party_id');
        $this->post(route('panel.club_grants.store'), ['party_id' => (string) $this->abroad->getKey(), 'name' => 'বই ২০২৭', 'agreed_on' => '2026-12-01', 'promised' => '1000', 'purpose' => 'বই কেনা', 'operation_id' => (string) $this->project->getKey(), 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('party_id');

        // The services themselves.
        $this->refused('shut', fn () => Gifts::take($this->club, $this->data(), $this->clubUserId));
        $this->refused('local', fn () => Gifts::take($this->club, $this->data(['kind' => 'donation']), $this->clubUserId));
        $this->refused('local', fn () => Gifts::take($this->club, $this->data(['kind' => 'grant']), $this->clubUserId));
        $this->refused('local', fn () => Things::take($this->club, ['who' => 'known', 'party_id' => (string) $this->abroad->getKey(), 'got_on' => '2026-12-20', 'what' => 'বই'], $this->clubUserId));
        $this->refused('shut', fn () => Grants::save($this->club, null, ['party_id' => (string) $this->abroad->getKey(), 'name' => 'বই', 'agreed_on' => '2026-12-01', 'promised_paisa' => 100_00, 'purpose' => 'বই', 'operation_id' => (string) $this->project->getKey()], $this->clubUserId));
        $this->refused('shut', fn () => $this->openClub());

        // And the voucher, whoever makes it.
        foreach (['foreign', 'donation', 'grant', 'subscription'] as $kind) {
            try {
                $this->voucher(meta: ['kind' => $kind]);
                $this->fail('Voucher taken: '.$kind);
            } catch (VoucherException $e) {
                $this->assertStringContainsString('আইনজীবী', (string) Vouchers::message($e));
            }
        }

        $this->assertSame([0, 0, 0, 0, 0], [ClubGift::query()->count(), ClubThing::query()->count(), ClubGrant::query()->count(), ClubForeignPaper::query()->count(), $this->clubBooks('4984')]);
    }

    public function test_the_income_form_does_not_offer_the_account(): void
    {
        $id = (string) SystemAccounts::ensure($this->club, '4984')->getKey();
        $this->get(route('panel.incomes.create'))->assertOk()->assertDontSee($id);

        try {
            \App\Modules\IncomeExpense\Support\CategoryVouchers::record($this->club, 'income', ['voucher_date' => '2026-12-22', 'lines' => [['account_id' => $id, 'amount_paisa' => 100_00]], 'payments' => [['account_id' => $this->clubCash, 'amount_paisa' => 100_00]]], $this->clubUserId);
            $this->fail('Taken as ordinary income.');
        } catch (VoucherException) {
            $this->assertSame(0, $this->clubBooks('4984'));
        }
    }

    public function test_a_member_abroad_is_told_too(): void
    {
        $member = $this->clubMember();
        ClubDues::set($this->club, [(string) $member->getKey()], 200_00, 'monthly', '2026-12-01', $this->clubUserId);
        People::add($this->club, People::DONOR, ['party_id' => (string) $member->getKey(), 'donor_from' => 'expatriate', 'donor_country' => 'কাতার'], $this->clubUserId);
        $out = ClubDues::collect($this->club, [(string) $member->getKey() => ['paisa' => 200_00, 'seen' => 0]], $this->clubCash, '2026-12-22', (string) Str::uuid(), $this->clubUserId);
        $this->assertSame([], $out['saved']);
        $this->assertStringContainsString('বিদেশ থেকে দেন', reset($out['errors']));
    }

    public function test_the_opinion_alone_opens_nobody_and_an_ended_registration_shuts_by_itself(): void
    {
        $this->openPlatform();
        $this->assertSame('none', Foreign::closed($this->club));
        $this->refused('shut', fn () => Gifts::take($this->club, $this->data(), $this->clubUserId));
        $this->get(route('panel.club_gifts.foreign.index'))->assertSee('এনজিও বিষয়ক ব্যুরোর নিবন্ধন');
        $this->openClub('2027-02-01');
        $this->assertTrue(Foreign::open($this->club));
        $this->get(route('panel.club_gifts.foreign.index'))->assertSee('৬ মাস আগে');
        $this->clubClock('2027-02-02 09:00');
        $this->assertSame('ended', Foreign::closed($this->club));
        $this->refused('shut', fn () => Gifts::take($this->club, $this->data(), $this->clubUserId));
        // The bank account is put away.
        $this->openClub('2031-01-01');
        Account::query()->whereKey($this->clubBank)->update(['status' => 'archived']);
        $this->assertSame('bank', Foreign::closed($this->club));
        // And the papers count only while the module is on.
        BusinessModule::query()->where('business_id', $this->club->getKey())->where('module', 'M51')->update(['enabled' => false]);
        $this->assertSame('module', Foreign::closed($this->club->refresh()));
    }

    public function test_when_open_everything_is_asked_and_it_goes_into_the_one_account(): void
    {
        $this->openPlatform();
        $this->post(route('panel.club_gifts.foreign.paper.save'), ['number' => '১২৩৪', 'registered_on' => '2026-06-01', 'valid_until' => '2030-01-01', 'account_id' => $this->clubCash])->assertSessionHasErrors('account_id');
        $this->post(route('panel.club_gifts.foreign.paper.save'), ['number' => '১২৩৪', 'registered_on' => '2026-06-01', 'valid_until' => '2030-01-01', 'account_id' => $this->clubBank])->assertSessionHasNoErrors();
        $here = $this->clubDonor();
        $take = fn (array $more) => fn () => Gifts::take($this->club, $this->data($more), $this->clubUserId);
        $this->refused('account', $take(['account_id' => $this->clubCash]));
        $this->refused('project', $take(['operation_id' => null]));
        $this->refused('approval', $take(['approval_no' => '']));
        $this->refused('approval', $take(['approval_on' => null]));
        $this->refused('approval_late', $take(['approval_on' => '2026-12-23']));
        $this->refused('before', $take(['day' => '2026-05-30', 'approval_on' => '2026-05-01']));
        $this->refused('not_foreign', $take(['party_id' => (string) $here->getKey()]));
        $this->refused('name_needed', $take(['who' => 'nameless']));
        // Open or not: never a gift of the country.
        $this->refused('local', $take(['kind' => 'donation']));

        foreach (['account' => fn () => $this->voucher(account: $this->clubCash), 'project' => fn () => $this->voucher(['operation_id' => null]), 'approval' => fn () => $this->voucher(meta: ['approval_no' => null])] as $what => $do) {
            try {
                $do();
                $this->fail('Voucher taken without '.$what);
            } catch (VoucherException $e) {
                $this->assertSame(0, ClubGift::query()->count());
            }
        }

        foreach (['party_id', 'operation_id', 'approval_no', 'approval_on', 'amount'] as $box) {
            $this->post(route('panel.club_gifts.foreign.store'), $this->form([$box => '']))->assertSessionHasErrors($box);
        }

        $form = $this->form();
        $this->get(route('panel.club_gifts.foreign.create'))->assertOk()->assertSee('হেল্প ফান্ড')->assertDontSee('শফিকুর রহমান');
        $this->post(route('panel.club_gifts.foreign.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.club_gifts.foreign.store'), $form)->assertSessionHasNoErrors();
        $gift = ClubGift::query()->sole();
        $this->assertSame(['organisation', 'যুক্তরাজ্য', 'অনুমোদন-৯', '2026-12-01'], [$gift->foreign_from, $gift->foreign_country, $gift->approval_no, $gift->approval_on->toDateString()]);
        $this->assertSame([50000_00, -50000_00], [$this->clubBooks('1020'), $this->clubBooks('4984', $this->abroad)]);
        $this->get(route('panel.club_gifts.reports.foreign'))->assertOk()->assertSee('হেল্প ফান্ড')->assertSee('যুক্তরাজ্য')->assertSee('পাঠাগারের বই');
        $this->get(route('panel.club_gifts.reports.foreign', ['export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        // The donor is not turned into one of the country afterwards.
        $this->put(route('panel.club_donors.update', $this->abroad), ['name' => 'হেল্প ফান্ড', 'donor_from' => ''])->assertSessionHasErrors('donor_from');
    }

    public function test_goods_and_terms_from_abroad_when_open(): void
    {
        $this->openPlatform();
        $this->openClub();
        $thing = ['who' => 'known', 'party_id' => (string) $this->abroad->getKey(), 'got_on' => '2026-12-20', 'what' => 'বই', 'how_much' => '৩ বাক্স'];
        $this->refused('project', fn () => Things::take($this->club, $thing, $this->clubUserId));
        $this->refused('approval', fn () => Things::take($this->club, $thing + ['operation_id' => (string) $this->project->getKey()], $this->clubUserId));
        $this->assertSame('যুক্তরাজ্য', Things::take($this->club, $thing + ['operation_id' => (string) $this->project->getKey(), 'approval_no' => '৯', 'approval_on' => '2026-12-01'], $this->clubUserId)->foreign_country);
        $this->get(route('panel.club_gifts.reports.foreign'))->assertSee('বই, ৩ বাক্স');

        $terms = ['party_id' => (string) $this->abroad->getKey(), 'name' => 'বই ২০২৭', 'agreed_on' => '2026-12-01', 'promised_paisa' => 80000_00, 'purpose' => 'বই কেনা'];
        $this->refused('project', fn () => Grants::save($this->club, null, $terms, $this->clubUserId));
        $grant = Grants::save($this->club, null, $terms + ['operation_id' => (string) $this->project->getKey()], $this->clubUserId);
        $this->refused('local', fn () => Gifts::take($this->club, ['kind' => 'grant', 'grant_id' => (string) $grant->getKey(), 'paisa' => 100_00, 'account_id' => $this->clubCash, 'day' => '2026-12-22'], $this->clubUserId));
        $this->post(route('panel.club_gifts.foreign.store'), ['grant_id' => (string) $grant->getKey(), 'party_id' => '', 'operation_id' => ''] + $this->form())->assertSessionHasNoErrors();
        $this->assertSame(50000_00, Grants::figures($this->club, [$grant])[(string) $grant->getKey()]['came']);
        $this->get(route('panel.club_grants.show', $grant))->assertOk()->assertSee(route('panel.club_gifts.foreign.create', ['grant' => $grant->getKey()]));
    }

    public function test_shut_again_nothing_new_is_taken_and_a_mistake_can_still_be_taken_back(): void
    {
        $check = $this->openPlatform();
        $this->openClub();
        $gift = Gifts::take($this->club, $this->data(), $this->clubUserId);
        ForeignChecks::shut($check, 'নিয়ম বদলেছে, আবার দেখা দরকার', $this->super());
        $this->refused('shut', fn () => Gifts::take($this->club, $this->data(), $this->clubUserId));
        $this->get(route('panel.club_gifts.show', $gift))->assertOk()->assertSee('যুক্তরাজ্য');
        $this->post(route('panel.club_gifts.reverse', $gift), ['reason' => 'ভুল করে লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->clubBooks('4984'));
    }

    public function test_only_a_super_admin_opens_it_with_the_whole_opinion_and_a_reason_to_shut(): void
    {
        $words = ['given_by' => 'অ্যাডভোকেট নমুনা', 'number' => 'মত-৭', 'issued_on' => '2026-12-20', 'words' => 'নিবন্ধিত সংগঠন অনুমোদিত প্রকল্পে নিতে পারে।'];
        $support = $this->signInAdmin(['support']);
        $this->get(route('admin.club_foreign.index'))->assertOk()->assertSee('তাই কেউ বিদেশি অনুদান লিখতে পারে না')->assertDontSee('আইনজীবীর মত লিখে চালু করুন');
        $this->post(route('admin.club_foreign.open'), $words)->assertForbidden();
        $this->refused('not_you', fn () => ForeignChecks::open($words, $support));

        $this->signInAdmin();
        $this->post(route('admin.club_foreign.open'), ['words' => ''] + $words)->assertSessionHasErrors('words');
        $this->post(route('admin.club_foreign.open'), ['issued_on' => '2026-12-24'] + $words)->assertSessionHasErrors('issued_on');
        $this->post(route('admin.club_foreign.open'), $words)->assertSessionHasNoErrors();
        $this->post(route('admin.club_foreign.open'), ['number' => 'মত-৮'] + $words)->assertSessionHasNoErrors();
        $this->assertSame([2, 'মত-৮'], [ClubForeignCheck::query()->count(), ForeignChecks::current()->number]);
        $check = ForeignChecks::current();
        $this->post(route('admin.club_foreign.shut', $check), ['reason' => 'না'])->assertSessionHasErrors('reason');

        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);
            $this->assertDoesNotMatchRegularExpression('/\bclub_foreign\.[a-z_]+/', strip_tags((string) $this->get(route('admin.club_foreign.index'))->assertOk()->getContent()));
        }

        $this->post(route('admin.club_foreign.shut', $check), ['reason' => 'আবার দেখা দরকার'])->assertSessionHasNoErrors();
        $this->assertNull(ForeignChecks::current());
        $this->assertSame(['admin.club_foreign.opened' => 2, 'admin.club_foreign.shut' => 1], DB::table('audit_logs')->where('event', 'like', 'admin.club_foreign.%')->groupBy('event')->orderBy('event')->selectRaw('event, count(*) as n')->pluck('n', 'event')->all());

        // The database keeps one open opinion.
        $row = fn () => DB::table('club_foreign_checks')->insert(['id' => (string) Str::uuid(), 'given_by' => 'ক', 'number' => '1', 'issued_on' => '2026-12-01', 'words' => 'ক']);
        $row();
        $this->expectException(QueryException::class);
        $row();
    }

    public function test_the_pages_of_the_papers_in_both_languages_and_for_staff(): void
    {
        $this->openPlatform();
        $this->openClub();
        $this->openClub('2031-01-01');
        Gifts::take($this->club, $this->data(), $this->clubUserId);

        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);

            foreach (['foreign.index', 'foreign.paper', 'foreign.create', 'reports.foreign'] as $page) {
                $this->assertDoesNotMatchRegularExpression('/\b(club_people|club_gifts|club_foreign|mosque_donations|reports)\.[a-z_]+/', strip_tags((string) $this->get(route('panel.club_gifts.'.$page))->assertOk()->getContent()), $lang.' '.$page);
            }
        }

        $this->assertSame([1, 2], [ClubForeignPaper::query()->running()->count(), ClubForeignPaper::query()->count()]);
        $this->asClubStaff('data_entry');
        $this->get(route('panel.club_gifts.foreign.paper'))->assertForbidden();
        $this->post(route('panel.club_gifts.foreign.paper.save'), [])->assertForbidden();
        $this->get(route('panel.club_gifts.foreign.create'))->assertOk();
    }

    public function test_nobody_writes_the_account_into_a_journal_by_hand(): void
    {
        // The account is there from a time when that part was open.
        $account = (string) SystemAccounts::ensure($this->club, '4984')->getKey();
        $other = (string) SystemAccounts::ensure($this->club, '4983')->getKey();
        $this->get(route('panel.journal.create'))->assertOk()->assertSee($other)->assertDontSee($account);
        $form = fn (string $income) => ['token' => (string) Str::uuid(), 'entry_date' => '2026-12-22', 'memo' => 'হাতে লেখা', 'lines' => [['account_id' => $this->clubCash, 'debit' => '500'], ['account_id' => $income, 'credit' => '500']]];
        $this->post(route('panel.journal.store'), $form($account))->assertSessionHasErrors('lines.1.account_id');
        $this->assertSame(0, $this->clubBooks('4984'));
        $this->post(route('panel.journal.store'), $form($other))->assertSessionHasNoErrors();
        $this->assertSame(-500_00, $this->clubBooks('4983'));
    }

    public function test_who_gives_from_abroad_stays_so_when_he_leaves_and_comes_back(): void
    {
        $again = ['name' => 'হেল্প ফান্ড', 'mobile' => '01711000733', 'donor_from' => '', 'donor_country' => ''];
        People::update($this->club, People::DONOR, $this->abroad, ['mobile' => '+8801711000733'], $this->clubUserId);
        People::end($this->club, People::DONOR, $this->abroad, '2026-12-23', null);
        $this->post(route('panel.club_donors.store'), $again)->assertSessionHasNoErrors();
        $this->assertTrue(People::isNow($this->abroad->fresh(), People::row($this->abroad), People::DONOR));
        $this->assertTrue(Foreign::isFrom($this->abroad));
        $this->refused('local', fn () => Gifts::take($this->club, $this->data(['kind' => 'donation']), $this->clubUserId));

        // Goods from abroad hold the donor as well as money does.
        $this->openPlatform();
        $this->openClub();
        $thing = Things::take($this->club, ['who' => 'known', 'party_id' => (string) $this->abroad->getKey(), 'got_on' => '2026-12-20', 'what' => 'বই', 'operation_id' => (string) $this->project->getKey(), 'approval_no' => '৯', 'approval_on' => '2026-12-01'], $this->clubUserId);
        $this->put(route('panel.club_donors.update', $this->abroad), $again)->assertSessionHasErrors('donor_from');
        Things::cancel($thing, 'ভুল করে লেখা');
        $this->put(route('panel.club_donors.update', $this->abroad), $again)->assertSessionHasNoErrors();
    }

    public function test_a_club_that_is_a_mosque_too_has_no_second_door(): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->club->getKey(), 'module' => 'M48'], ['enabled' => true]);
        $form = ['who' => 'known', 'party_id' => (string) $this->abroad->getKey(), 'day' => '2026-12-22', 'form_key' => (string) Str::uuid()];

        foreach ([fn () => Donations::take($this->club, $form + ['kind' => 'gift', 'paisa' => 100_00, 'account_id' => $this->clubCash], $this->clubUserId), fn () => MosqueThings::take($this->club, $form + ['got_on' => '2026-12-20', 'what' => 'বই'], $this->clubUserId)] as $do) {
            try {
                $do();
                $this->fail('Taken as a gift of the country.');
            } catch (DonationException $e) {
                $this->assertSame('abroad', $e->reason);
                $this->assertStringContainsString('বিদেশি অনুদান', $e->userMessage());
            }
        }

        $this->assertSame(0, $this->clubBooks('4971'));
    }

    public function test_the_form_names_nobody_of_a_list_that_may_not_be_seen(): void
    {
        $this->openPlatform();
        $this->openClub();
        $this->asClubStaff('data_entry', ['community.club.donor.view', 'community.club.donor.manage']);
        $this->get(route('panel.club_gifts.foreign.create'))->assertOk()->assertDontSee('হেল্প ফান্ড');
    }
}
