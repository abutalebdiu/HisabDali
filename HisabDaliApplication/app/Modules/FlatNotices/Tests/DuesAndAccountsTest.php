<?php

namespace App\Modules\FlatNotices\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatNotices\Models\FlatMessage;
use App\Modules\FlatNotices\Models\FlatMonthAccount;
use App\Modules\FlatNotices\Support\BuildingSms;
use App\Modules\FlatNotices\Support\MonthAccounts;
use App\Modules\FlatNotices\Support\Reminders;
use App\Modules\Flats\Support\FlatPeople;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Funds\Support\FundBook;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M50.05 A kind word about dues by SMS, and the account of a month for every member. Added by hand (batch 31). */
class DuesAndAccountsTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(flat_notices|flats|mosque_public)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    /** Asked from these flats in November, in taka. */
    private function owes(int $taka, string ...$numbers): void
    {
        $flats = array_map(fn (string $n) => $this->flats[$n], $numbers);
        Charges::extra($this->building, $flats, collect($flats)->mapWithKeys(fn ($f) => [(string) $f->getKey() => $taka * 100])->all(), '2026-11-05', 'পানি', null, $this->buildingUserId);
    }

    private function entry(string $type, int $taka, string $day, string $heading, ?string $fund = null): Voucher
    {
        $id = (string) Account::withoutGlobalScope('business')->where('business_id', $this->building->getKey())->where('code', $heading)->sole()->getKey();

        return CategoryVouchers::record($this->building, $type, ['voucher_date' => $day, 'lines' => [['account_id' => $id, 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->buildingCash, 'amount_paisa' => $taka * 100]], 'fund_id' => $fund], $this->buildingUserId);
    }

    private function switchOn(bool $monthly = false): void
    {
        $this->post(route('panel.flat_notices.dues.settings'), ['dues_sms' => '1', 'dues_monthly' => $monthly ? '1' : '0'])->assertSessionHas('success');
        $this->building->refresh();
    }

    public function test_one_kind_sms_for_all_flats_of_a_person_and_only_when_switched_on(): void
    {
        // The owner of A1 has A2 too now.
        FlatPeople::moveIn($this->flats['A2'], 'owner', ['party_id' => (string) $this->flatOwners['A1']->getKey(), 'from' => '2026-12-01', 'replace' => true, 'sms_ok' => true], $this->buildingUserId);
        $this->owes(1500, 'A1', 'A2', 'B1');
        SmsWallet::credit($this->building, 50, 'purchase');
        $who = (string) $this->flatOwners['A1']->getKey();
        $send = route('panel.flat_notices.dues.send');
        $this->complete($this->get(route('panel.flat_notices.dues')))->assertSee('A১, A২')->assertSee('৳৩,০০০.০০')->assertDontSee('name="pick[]"', false);
        $this->post($send, ['pick' => [$who], 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(0, SmsMessage::query()->count());

        $this->switchOn();
        $this->complete($this->get(route('panel.flat_notices.dues')))->assertSee('name="pick[]"', false);
        $words = 'নমুনা ফ্ল্যাট মালিক সমিতি: ফ্ল্যাট A১, A২ বাবদ ৩,০০০ টাকা জমা হওয়া বাকি আছে।';
        $this->complete($this->post($send, ['pick' => [$who]]))->assertSee($words)->assertSee('১ জনের কাছে');
        $this->post($send, ['pick' => [$who, (string) $this->flatOwners['B1']->getKey()], 'yes' => '1'])->assertSessionHas('success');
        // One a day.
        $this->post($send, ['pick' => [$who], 'yes' => '1'])->assertSessionHasErrors('pick');
        $message = SmsMessage::query()->sole();
        $this->assertSame(['flat_dues', '+8801711000701'], [$message->purpose, $message->mobile]);
        $this->assertStringStartsWith($words, $message->body);
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'community.building.notice.sms')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '')) ~ '৩,০০০|300000|1711|কামাল'")->count());

        // The list of SMS does not tell it to somebody who may not see charges.
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('৩,০০০ টাকা');
        $this->asBuildingStaff('manager', ['community.building.charge.view']);
        $this->get(route('panel.sms.index'))->assertOk()->assertDontSee('৩,০০০ টাকা')->assertSee('ফ্ল্যাটের বাকির কথা, দেখার অনুমতি নেই');
        $this->get(route('panel.sms.index', ['q' => 'বাবদ']))->assertOk()->assertDontSee('+8801711000701');
        $this->get(route('panel.flat_notices.dues'))->assertForbidden();
    }

    public function test_by_itself_only_when_switched_on_and_once_a_month(): void
    {
        $this->owes(500, 'A1', 'B2');
        SmsWallet::credit($this->building, 1, 'purchase');
        $this->buildingClock('2027-01-10 10:00');
        $this->assertSame(0, Reminders::run());
        $this->switchOn();
        $this->assertSame(0, Reminders::run());
        $this->switchOn(true);
        $this->buildingClock('2027-01-10 07:00');
        $this->assertSame(0, Reminders::run());
        $this->buildingClock('2027-01-10 10:00');
        $parts = BuildingSms::plan($this->building, FlatMessage::DUES, '', Reminders::rows($this->building))['preview']['segments'];
        SmsWallet::credit($this->building, intdiv($parts, 2) - 1, 'adjust');
        // Not enough for both: the rest waits and the owner is told once.
        $this->assertSame([1, 0], [Reminders::run(), Reminders::run()]);
        $this->assertSame(1, Notification::query()->where('type', 'building.sms_empty')->where('channel', Notification::IN_APP)->count());
        SmsWallet::credit($this->building, 50, 'purchase');
        $this->buildingClock('2027-01-11 10:00');
        $this->assertSame([1, 0], [Reminders::run(), Reminders::run()]);
        $this->buildingClock('2027-01-20 10:00');
        $this->assertSame(0, Reminders::run());
        $this->assertSame(2, FlatMessage::query()->where('monthly', true)->count());
        // Switched off together with the first box.
        $this->post(route('panel.flat_notices.dues.settings'), ['dues_monthly' => '1']);
        $this->buildingClock('2027-02-10 10:00');
        $this->assertSame(0, Reminders::run());
    }

    public function test_the_account_of_a_month_is_looked_at_published_and_frozen(): void
    {
        $this->complete($this->get(route('panel.flat_notices.accounts.month', '2026-11')));
        $reserve = FundBook::reserve($this->building, $this->buildingUserId);
        $this->entry('income', 6000, '2026-11-05', '4090');
        $this->entry('income', 2000, '2026-11-06', '4090', (string) $reserve->getKey());
        $this->entry('expense', 2500, '2026-11-10', '5110');
        $this->owes(1500, 'A1', 'B1');
        $this->complete($this->get(route('panel.flat_notices.accounts.index')))->assertSee('নভেম্বর ২০২৬')->assertDontSee('ডিসেম্বর ২০২৬');
        $page = $this->complete($this->get(route('panel.flat_notices.accounts.month', '2026-11')))->assertSee('৳১৫,৫০০')->assertSee('২ টা ফ্ল্যাটের কাছে মোট ৳৩,০০০ বাকি');
        $seal = $page->viewData('seal');
        $publish = route('panel.flat_notices.accounts.publish', '2026-11');
        $this->post(route('panel.flat_notices.accounts.publish', '2026-12'), ['seen' => $seal])->assertSessionHasErrors('month');
        $this->post($publish, ['seen' => $seal, 'words' => 'ফোন করুন 01711000701'])->assertSessionHasErrors('words');
        // The books moved while the page was open.
        $this->entry('expense', 100, '2026-11-20', '5110');
        $this->post($publish, ['seen' => $seal])->assertSessionHasErrors('form');
        $seal = $this->get(route('panel.flat_notices.accounts.month', '2026-11'))->viewData('seal');
        $this->post($publish, ['seen' => $seal, 'words' => 'সবাইকে ধন্যবাদ'])->assertSessionHasNoErrors();
        $account = FlatMonthAccount::query()->sole();
        $this->assertSame([1000000, 800000, 260000, 1540000, 200000, 2, 300000, []], [$account->figures['opening'], $account->figures['in_total'], $account->figures['out_total'], $account->figures['closing'], $account->owing['reserve'], $account->owing['flats'], $account->owing['paisa'], $account->owing['list']]);

        $text = $this->complete($this->get(route('panel.flat_notices.accounts.show', $account)))->assertDontSee('খাতার সঙ্গে')->viewData('text');
        $this->assertStringContainsString("নমুনা ফ্ল্যাট মালিক সমিতি\nনভেম্বর ২০২৬ মাসের হিসাব\n\nমাসের শুরুতে ছিল: ৳১০,০০০\nমাসে এসেছে: ৳৮,০০০", $text);
        $this->assertStringContainsString('সবাইকে ধন্যবাদ', $text);
        $this->assertStringNotContainsString('কামাল', $text);
        $this->complete($this->get(route('panel.flat_notices.accounts.print', $account)))->assertSee('৳১৫,৪০০');

        // Later the books move: the version stays as it was, and a new one replaces it, now with the list of flats.
        $this->entry('expense', 400, '2026-11-25', '5160');
        $this->assertSame([(string) $account->getKey()], MonthAccounts::stale($this->building, collect([$account])));
        $this->complete($this->get(route('panel.flat_notices.accounts.show', $account)))->assertSee('৳১৫,৪০০')->assertSee('খাতায় কিছু বদলেছে');
        $seal = $this->complete($this->get(route('panel.flat_notices.accounts.month', '2026-11')))->viewData('seal');
        $this->post($publish, ['seen' => $seal, 'show_flats' => '1'])->assertSessionHasNoErrors();
        $new = FlatMonthAccount::query()->where('state', 'published')->sole();
        $this->assertSame([2, 1500000, [['A1', 150000], ['B1', 150000]], 'replaced'], [$new->version, $new->figures['closing'], $new->owing['list'], $account->refresh()->state]);
        $this->complete($this->get(route('panel.flat_notices.accounts.show', $new)))->assertSee('- A১: ৳১,৫০০');
        $this->get(route('panel.flat_notices.accounts.print', $account))->assertNotFound();

        $this->post(route('panel.flat_notices.accounts.withdraw', $new), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.flat_notices.accounts.withdraw', $new), ['reason' => ['x' => 'y']])->assertSessionHasErrors('reason');
        $this->post(route('panel.flat_notices.accounts.withdraw', $new), ['reason' => 'ভুল মাস'])->assertSessionHasNoErrors();
        $this->complete($this->get(route('panel.flat_notices.accounts.index')))->assertSee('প্রকাশ করা হয়নি');
        $this->complete($this->get(route('panel.flat_notices.accounts.month', '2026-11')))->assertSee('তুলে নেওয়া');
    }

    public function test_the_account_goes_by_sms_to_who_agreed(): void
    {
        $this->entry('income', 6000, '2026-11-05', '4090');
        $account = MonthAccounts::publish($this->building, '2026-11', ['seen' => MonthAccounts::seal(MonthAccounts::read($this->building, '2026-11'))], $this->buildingUserId);
        $this->complete($this->get(route('panel.flat_notices.accounts.sms', $account)))->assertSee('নভেম্বর ২০২৬ মাসের হিসাব। এসেছে ৬,০০০, খরচ ০, হাতে আছে ১৬,০০০ টাকা।');
        SmsWallet::credit($this->building, 50, 'purchase');
        $pick = [(string) $this->flatTenant->getKey(), (string) $this->flatOwners['A1']->getKey()];
        $this->complete($this->post(route('panel.flat_notices.accounts.sms.send', $account), ['pick' => $pick]))->assertSee('২ জনের কাছে');
        $this->post(route('panel.flat_notices.accounts.sms.send', $account), ['pick' => $pick, 'yes' => '1'])->assertSessionHas('success');
        $this->assertSame(2, FlatMessage::query()->where('kind', 'account')->where('state', 'sent')->count());
        $this->complete($this->get(route('panel.flat_notices.accounts.show', $account)))->assertSee('২ জনের কাছে SMS গেছে');
        $this->asBuildingStaff('data_entry');
        $this->get(route('panel.flat_notices.accounts.show', $account))->assertOk()->assertDontSee(route('panel.flat_notices.accounts.sms', $account), false);
        $this->get(route('panel.flat_notices.accounts.sms', $account))->assertForbidden();
        $this->post(route('panel.flat_notices.accounts.withdraw', $account), ['reason' => 'চেষ্টা'])->assertForbidden();
        $this->signInOwner('apartment');
        $this->get(route('panel.flat_notices.accounts.show', $account))->assertNotFound();
    }

    public function test_english_export_and_what_goes_with_a_deleted_account(): void
    {
        $this->owes(700, 'A1');
        $this->entry('income', 6000, '2026-11-05', '4090');
        $account = MonthAccounts::publish($this->building, '2026-11', ['seen' => MonthAccounts::seal(MonthAccounts::read($this->building, '2026-11')), 'show_flats' => true], $this->buildingUserId);
        $this->withSession(['locale' => 'en']);

        foreach (['show', 'print', 'sms'] as $name) {
            $this->complete($this->get(route('panel.flat_notices.accounts.'.$name, $account)));
        }

        $this->complete($this->get(route('panel.flat_notices.accounts.month', '2026-11')));
        $this->complete($this->get(route('panel.flat_notices.dues')));
        $this->assertSame([], array_values(array_diff(['flat_notices', 'flat_messages', 'flat_month_accounts', 'flat_asks', 'flat_meter_dues', 'funds'], array_column(ExportSets::business($this->building)['sets'], 'table'))));

        DB::table('businesses')->where('id', $this->building->getKey())->update(['status' => 'closed']);
        BuildingSms::forget($this->buildingUserId);
        $this->assertSame([false, 600000], [array_key_exists('list', FlatMonthAccount::query()->sole()->owing), FlatMonthAccount::query()->sole()->figures['in_total']]);
    }
}
