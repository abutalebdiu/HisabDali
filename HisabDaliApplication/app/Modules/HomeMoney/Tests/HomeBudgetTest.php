<?php

namespace App\Modules\HomeMoney\Tests;

use App\Models\BusinessModule;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Budgets\Support\Alerts;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Home\Database\Seeders\HomeDemoSeeder;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeMoney\Support\BudgetWords;
use App\Modules\HomeMoney\Support\Entries;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\HomeMoney\Support\SoonList;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M52.02 The budget of a home: made in two minutes, told right after an expense and by a notice that names no sum; a family's; what is coming up; the demo. Added by hand (batch 32). */
class HomeBudgetTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    private function spend(string $code, string $taka): TestResponse
    {
        return $this->post(route('panel.home_money.store'), ['kind' => 'expense', 'amount' => $taka, 'heading' => $this->homeAccount($code), 'account_id' => $this->homeAccount('1010'), 'day' => 'today', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    }

    public function test_a_first_budget_is_proposed_from_what_was_spent_and_saved_in_one_press(): void
    {
        $this->setUpHome();
        $this->homeEntry('expense', '5130', 6120_00, '2026-11-10');
        $this->homeEntry('expense', '5120', 730_00, '2026-11-12');
        $rows = array_column(BudgetWords::first($this->home), 'paisa', 'id');
        $this->assertSame([6500_00, 800_00], [$rows[$this->homeAccount('5130')], $rows[$this->homeAccount('5120')]]);
        $this->get(route('panel.budgets.index'))->assertOk()->assertSee('দুই মিনিটে বানান')->assertDontSee('ভাউচারের তারিখ')->assertSee('মুছে দেওয়া লেখা ধরা হয় না');
        $this->get(route('panel.home_money.first_budget'))->assertOk()->assertSee('value="৬৫০০"', false);

        $this->put(route('panel.home_money.first_budget.save'), ['month' => '2026-12', 'amounts' => ['whole' => '']])->assertSessionHasErrors('amounts');
        $this->put(route('panel.home_money.first_budget.save'), ['month' => '2026-12', 'amounts' => [$this->homeAccount('5130') => '৭,০০০', 'whole' => '20000', $this->homeAccount('5120') => '']])->assertSessionHasNoErrors()->assertRedirect(route('panel.budgets.index', ['month' => '2026-12']));
        $this->assertEqualsCanonicalizing(['whole' => 20000_00, $this->homeAccount('5130') => 7000_00], Budgets::lines((string) $this->home->id, '2026-12'));
        $this->get(route('panel.home_money.first_budget'))->assertRedirect(route('panel.budgets.edit', ['month' => '2026-12']));
        $this->get(route('panel.budgets.index'))->assertSee(route('panel.home_money.expenses', ['month' => '2026-12', 'heading' => $this->homeAccount('5130')]));
        // The pages of the budget speak the words of a home.
        foreach (['panel.budgets.edit', 'panel.budgets.index', 'panel.budgets.months', 'panel.budgets.settings'] as $name) {
            $text = strip_tags((string) strstr((string) $this->get(route($name))->assertOk()->getContent(), '<main'));
            foreach (['ব্যবসা', 'ভাউচার', 'মূলধন', 'বিক্রি'] as $word) {
                $this->assertStringNotContainsString($word, $text, $name);
            }
        }
        // How much is nobody else's business: not in the change log.
        $log = DB::table('audit_logs')->where('event', 'core.report.budget.updated')->sole();
        $this->assertStringNotContainsString('7000', $log->changes.$log->summary.$log->meta);
    }

    public function test_after_an_expense_the_page_says_what_is_left_and_a_notice_comes_without_a_sum(): void
    {
        $this->setUpHome();
        Budgets::save($this->home, '2026-12', null, [$this->homeAccount('5130') => 1000_00], null, $this->homeUserId);
        $this->get($this->spend('5130', '৭০০')->headers->get('Location'))->assertSee('বাজেটের ৭০% হয়েছে, আর ৳৩০০.০০ বাকি');
        $this->assertSame(0, DB::table('notifications')->where('type', 'budget.over')->count());

        $this->get($this->spend('5130', '৪৫০')->headers->get('Location'))->assertSee('বাজেট পার হয়ে ৳১৫০.০০ বেশি হয়েছে');
        $rows = DB::table('notifications')->where('type', 'budget.over')->get();
        $this->assertTrue($rows->contains('channel', 'in_app'));
        $said = $rows->toJson(JSON_UNESCAPED_UNICODE);
        foreach (['৳', '1,000', '১,০০০', '১৫০', '1150', '100000', '115000'] as $sum) {
            $this->assertStringNotContainsString($sum, $said);
        }
        $this->assertStringContainsString('ডিসেম্বর ২০২৬', $said);
        // Batch 51: nor which budget it was, nor how much of it.
        $this->assertStringContainsString('একটা বাজেট পার হয়েছে', $said);
        foreach (['বাজার', '১১৫', '115%'] as $which) {
            $this->assertStringNotContainsString($which, $said);
        }
        $push = $rows->firstWhere('channel', 'push');
        $push === null || $this->assertStringNotContainsString('বাজার', (string) $push->body);
        $this->assertDatabaseCount('sms_messages', 0);
        $this->assertSame(0, Alerts::run());

        $this->get(route('panel.home_money.index'))->assertSee('এই মাসের বাজেট')->assertSee('৳১৫০.০০ বেশি');
        // An expense of a heading without a budget says nothing.
        $this->get($this->spend('5170', '50')->headers->get('Location'))->assertDontSee('চিকিৎসা: বাজেট')->assertOk();
    }

    public function test_the_limit_of_a_family_counts_common_costs_and_what_a_member_paid(): void
    {
        $this->setUpHome('family');
        Budgets::save($this->home, '2026-12', null, [$this->homeAccount('5130') => 1000_00], null, $this->homeUserId);
        $this->homeEntry('expense', '5130', 400_00);
        // A member paid from the own pocket (M53.02): no money of the family moved, but it was spent for it.
        SystemAccounts::ensure($this->home, '4988');
        Posting::post($this->home, '2026-12-20', ['5130' => ['debit' => 500_00], '4988' => ['credit' => 500_00]], $this->home, event: 'family');
        $this->assertSame([900_00, 90], [Sheet::of($this->home, '2026-12')->top()['used'], Sheet::of($this->home, '2026-12')->top()['percent']]);
        $this->assertSame(1, Alerts::run());
        $this->get(route('panel.home_money.create'))->assertOk()->assertSee('বাজেট শেষের দিকে');
    }

    public function test_in_a_family_the_form_asks_whose_cost_it_is_and_a_correction_keeps_it(): void
    {
        $this->setUpHome('family');
        BusinessModule::query()->updateOrCreate(['business_id' => $this->home->id, 'module' => 'M53'], ['enabled' => true]);
        $son = new FamilyMember;
        $son->forceFill(['business_id' => $this->home->getKey(), 'name' => 'তানভীর', 'relation' => 'son'])->save();
        $this->get(route('panel.home_money.create'))->assertOk()->assertSee('family_for', false)->assertSee('তানভীর');
        $form = ['kind' => 'expense', 'amount' => '90', 'heading' => $this->homeAccount('5190'), 'account_id' => $this->homeAccount('1010'), 'day' => 'today'];
        $this->post(route('panel.home_money.store'), $form + ['family_for' => (string) $son->id, 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $v = Voucher::query()->ofType('expense')->sole();
        $this->assertSame((string) $son->id, Entries::memberOf($v));
        $this->assertMatchesRegularExpression('/name="family_for" value="'.$son->id.'"\s+checked/', (string) $this->get(route('panel.home_money.edit', $v))->assertOk()->getContent());
        $this->put(route('panel.home_money.update', $v), ['amount' => '95', 'family_for' => 'common', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasNoErrors();
        $new = Voucher::query()->ofType('expense')->posted()->sole();
        $this->assertSame([95_00, null], [$new->total_paisa, Entries::memberOf($new)]);
        $this->post(route('panel.home_money.store'), $form + ['family_for' => (string) Str::uuid(), 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('family_for');
    }

    public function test_bills_and_reminders_of_the_next_days_stand_on_the_first_page(): void
    {
        $this->setUpHome();
        Bills::save($this->home, null, ['name' => 'বাসাভাড়া', 'bill_kind' => 'rent', 'frequency' => 'monthly', 'day_of_month' => 20, 'starts_on' => '2026-12-01', 'due_after_days' => 7, 'remind_before_days' => 3, 'amount_kind' => 'fixed', 'amount_paisa' => 12000_00,
            'auto_create' => 'draft', 'active' => true, 'expense_account_id' => $this->homeAccount('5100'), 'payment_account_id' => $this->homeAccount('1010')], $this->homeUserId);
        BillScheduler::run();
        $soon = SoonList::of($this->home);
        $this->assertSame(['বাসাভাড়া', '2026-12-27', false], [$soon[0]['title'], $soon[0]['day'], $soon[0]['late']]);
        $this->homeEntry('expense', '5130', 1_00);
        $this->get(route('panel.home_money.index'))->assertOk()->assertSee('সামনে যা আছে')->assertSee('বাসাভাড়া');
    }

    public function test_the_demo_book_fills_itself_once(): void
    {
        $this->setUpHome();
        User::factory()->create(['mobile' => '+8801711000001']);
        (new HomeDemoSeeder)->run();
        $demo = HomeDemoSeeder::business();
        $n = DB::table('vouchers')->where('business_id', $demo->id)->count();
        $this->assertGreaterThan(30, $n);
        $this->assertGreaterThan(0, Sheet::of($demo, '2026-12')->top()['limit']);
        foreach (HomeBook::accounts($demo) as $a) {
            $this->assertGreaterThanOrEqual(0, $a['balance'], (string) $a['account']->name_bn);
        }
        (new HomeDemoSeeder)->run();
        $this->assertSame($n, DB::table('vouchers')->where('business_id', $demo->id)->count());
    }

    public function test_the_account_goes_and_the_pictures_with_it(): void
    {
        $this->setUpHome();
        Storage::fake((string) config('filesystems.default'));
        [$v] = Entries::record($this->home, 'expense', ['day' => '2026-12-24', 'account_id' => $this->homeAccount('1010'), 'words' => null, 'form_key' => (string) Str::uuid(), 'lines' => [['heading' => $this->homeAccount('5130'), 'paisa' => 100]]],
            $this->homeUserId, UploadedFile::fake()->image('a.jpg', 40, 40));
        $path = (string) DB::table('home_receipts')->value('path');
        $this->home->forceFill(['status' => 'closed'])->save();
        Receipts::forget($this->homeUserId);
        $this->assertSame(0, DB::table('home_receipts')->count());
        Receipts::disk()->assertMissing($path);
    }
}
