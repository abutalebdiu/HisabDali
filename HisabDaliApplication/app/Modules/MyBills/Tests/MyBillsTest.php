<?php

namespace App\Modules\MyBills\Tests;

use App\Models\Voucher;
use App\Modules\Loans\Support\Loans;
use App\Modules\MyBills\Database\Seeders\MyDemoSeeder;
use App\Modules\MyBills\Support\BillList;
use App\Modules\MyBills\Support\MyBills;
use App\Modules\MyBills\Support\Today;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M56.01 The simple front of the recurring bills. Added by hand (batch 34). */
class MyBillsTest extends TestCase
{
    use MySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
    }

    /** @param array<string, mixed> $with */
    private function bill(array $with = []): RecurringBill
    {
        return MyBills::save($this->home, null, $with + ['name' => 'রাফির স্কুল', 'kind' => 'school', 'amount_kind' => 'fixed', 'paisa' => 1500_00, 'day' => 27, 'remind' => 3, 'frequency' => 'monthly'], $this->homeUserId);
    }

    /** @return list<string> day, title, late and what of the list */
    private function rows(string $until): array
    {
        return array_map(fn (object $r) => $r->day.' '.$r->what.($r->late ? ' late' : ''), BillList::until($this->home, $until, true));
    }

    public function test_three_questions_make_a_bill(): void
    {
        $this->get(route('panel.my_bills.index'))->assertOk()->assertSee('স্কুলের বেতন')->assertSee('কার্ডের বিল');
        $this->get(route('panel.my_bills.create'))->assertOk()->assertSee(route('panel.my_bills.create', ['kind' => 'gas']));
        $this->get(route('panel.my_bills.create', ['kind' => 'school']))->assertOk()->assertSee('value="স্কুলের বেতন"', false);
        $this->post(route('panel.my_bills.store'), ['kind' => 'school', 'name' => 'রাফির স্কুল', 'amount_kind' => 'fixed', 'amount' => '১৫০০', 'day' => '২৭'])->assertRedirect(route('panel.my_bills.index'))->assertSessionHasNoErrors();
        $bill = RecurringBill::query()->sole();
        $this->assertSame([1500_00, 27, 3, 0, 0, $this->homeAccount('5190')], [$bill->amount_paisa, $bill->day_of_month, $bill->ahead_days, $bill->due_after_days, $bill->remind_before_days, (string) $bill->expense_account_id]);
        // Its day is three days away, so the bill is here already.
        $this->assertSame(['2026-12-27', '2026-12-24'], [($run = $bill->runs()->sole())->last_date->toDateString(), $run->remind_on->toDateString()]);
        $this->get(route('panel.my_bills.index'))->assertOk()->assertSee('রাফির স্কুল')->assertSee('২৭-১২-২০২৬')->assertSee('২৭-০১-২০২৭');
    }

    public function test_the_heading_goes_by_the_kind(): void
    {
        foreach (['instalment' => '5210', 'card' => '5290', 'electricity' => '5110', 'mobile' => '5150', 'rent' => '5100'] as $kind => $code) {
            $this->assertSame($this->homeAccount($code), (string) $this->bill(['kind' => $kind, 'name' => $kind])->expense_account_id, $kind);
        }
    }

    public function test_paying_writes_the_cost_once(): void
    {
        $run = $this->bill(['amount_kind' => 'variable', 'paisa' => null, 'kind' => 'electricity', 'name' => 'বিদ্যুৎ'])->runs()->sole();
        $this->get(route('panel.my_bills.runs.pay', $run))->assertOk()->assertDontSee('1010')->assertDontSee('১০১০');
        $pay = ['amount' => '৮৭৫.৫০', 'paid_on' => '2026-12-24', 'payment_account_id' => $this->homeAccount('1030')];
        $this->post(route('panel.my_bills.runs.pay.store', $run), $pay)->assertRedirect(route('panel.my_bills.index'))->assertSessionHasNoErrors();
        $this->assertSame([87550, -87550], [$this->homeBooks('5110'), $this->homeBooks('1030')]);
        $this->post(route('panel.my_bills.runs.pay.store', $run), $pay)->assertSessionHasErrors('amount');
        $this->assertSame(87550, $this->homeBooks('5110'));
        $this->get(route('panel.my_bills.index'))->assertOk()->assertSee('এই মাসে দিয়েছেন')->assertSee('এই মাসে আর কোনো বিল বাকি নেই');
        $this->assertSame(['2027-01-27 next'], $this->rows('2027-01-31'));
        // Undone on the page of the entry it is open again.
        $voucher = Voucher::query()->find($run->refresh()->paid_voucher_id);
        $this->get(route('panel.my_bills.show', $run->recurring_bill_id))->assertOk()->assertSee(route('panel.vouchers.show', $voucher));
        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertSame(['2026-12-27 run'], $this->rows('2026-12-31'));
    }

    public function test_none_this_time_stop_and_start_again(): void
    {
        $bill = $this->bill();
        $this->post(route('panel.my_bills.runs.skip', $bill->runs()->sole()))->assertRedirect(route('panel.my_bills.index'))->assertSessionHas('success');
        $this->assertSame(['2027-01-27 next'], $this->rows('2027-01-31'));
        $this->post(route('panel.my_bills.active', $bill), ['on' => '0'])->assertSessionHas('success');
        $this->assertSame([], $this->rows('2027-06-30'));
        $this->homeClock('2027-03-28 11:00');
        BillScheduler::run();
        $this->post(route('panel.my_bills.active', $bill), ['on' => '1'])->assertSessionHas('success');
        // What passed while it was stopped is not made up for.
        $this->assertSame(['2027-04-27 next'], $this->rows('2027-04-30'));
        $this->assertSame(1, $bill->runs()->count());
    }

    public function test_a_bill_can_be_paid_or_left_out_before_it_comes(): void
    {
        $bill = $this->bill(['day' => 20]);
        $this->assertSame(['2027-01-20 next'], $this->rows('2027-01-31'));
        $this->post(route('panel.my_bills.early', $bill), ['day' => '2027-02-20'])->assertSessionHas('error');
        $this->post(route('panel.my_bills.early', $bill), ['day' => '2027-01-20', 'skip' => '0'])->assertRedirect(route('panel.my_bills.runs.pay', $run = $bill->runs()->sole()));
        $this->post(route('panel.my_bills.runs.pay.store', $run), ['amount' => '1500', 'paid_on' => '2026-12-24', 'payment_account_id' => $this->homeAccount('1010')])->assertSessionHasNoErrors();
        $this->assertSame([RecurringBillRun::PAID, 1500_00], [$run->refresh()->status, $this->homeBooks('5190')]);
        $this->post(route('panel.my_bills.early', $bill), ['day' => '2027-02-20', 'skip' => '1'])->assertSessionHas('success');
        BillScheduler::run('2027-02-20');
        $this->assertSame(2, $bill->runs()->count());
        $this->assertSame(['2027-03-20 next'], $this->rows('2027-03-31'));
    }

    public function test_the_day_of_this_month_is_over(): void
    {
        $this->bill(['day' => 10, 'name' => 'গ্যাস']);
        $this->bill(['day' => 10, 'name' => 'পানি', 'this_month' => true]);
        $this->assertSame(['2026-12-10 run late'], $this->rows('2026-12-31'));
        $this->get(route('panel.my_bills.index'))->assertOk()->assertSee('তারিখ পেরিয়ে গেছে');
        $this->assertSame([true], array_column(Today::rows($this->home, $this->homeOwner, '2026-12-31'), 'late'));
    }

    public function test_another_day_brings_no_second_bill_in_the_month(): void
    {
        $bill = $this->bill(['day' => 25]);
        $this->get(route('panel.my_bills.edit', $bill))->assertOk()->assertSee('রাফির স্কুল');
        $this->put(route('panel.my_bills.update', $bill), ['kind' => 'school', 'name' => 'রাফির স্কুল', 'amount_kind' => 'fixed', 'amount' => '1700', 'day' => '28', 'remind' => '5'])->assertRedirect(route('panel.my_bills.show', $bill))->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-25 run', '2027-01-28 next'], $this->rows('2027-01-31'));
        $this->assertSame([1500_00, 1700_00], [$bill->runs()->sole()->amount_paisa, $bill->refresh()->amount_paisa]);
    }

    public function test_reminders_come_before_and_on_the_day_without_a_name(): void
    {
        // On the 2nd, so three days before is in the month before.
        $bill = $this->bill(['day' => 2, 'name' => 'কিডনি হাসপাতাল', 'kind' => 'other']);
        $this->assertSame(0, $bill->runs()->count());

        foreach (['2026-12-29' => 0, '2026-12-30' => 1, '2027-01-01' => 1, '2027-01-02' => 2, '2027-01-03' => 3, '2027-01-04' => 3] as $day => $n) {
            $this->homeClock($day.' 06:00');
            BillScheduler::run();
            $this->assertCount($n, $this->told('bill.due'), $day);
        }
        $rows = DB::table('notifications')->where('type', 'bill.due')->where('channel', 'in_app')->get();
        $this->assertStringNotContainsString('কিডনি', json_encode($rows, JSON_UNESCAPED_UNICODE));
        $this->assertSame(route('panel.my_bills.show', $bill, false), $rows[0]->url);
        $this->get(url($rows[0]->url))->assertOk()->assertSee('কিডনি হাসপাতাল');
    }

    public function test_an_instalment_of_a_loan_is_shown_and_paid_there(): void
    {
        $loan = Loans::create($this->home, ['loan_kind' => 'borrowing', 'party_id' => $this->homeParty()->id, 'name' => 'ফ্রিজের ঋণ', 'started_on' => '2026-12-01', 'amount_paisa' => 9000_00, 'account_id' => $this->homeAccount('1010'), 'due_on' => '2027-02-28',
            'plan' => ['freq' => 'monthly', 'first_due_on' => '2026-12-28', 'instalment_paisa' => 3000_00, 'count' => 3, 'remind_before_days' => 3]], $this->homeUserId);
        $this->assertSame(['2026-12-28 loan', '2027-01-28 loan'], $this->rows('2027-01-31'));
        $this->get(route('panel.my_bills.index'))->assertOk()->assertSee('ফ্রিজের ঋণ')->assertSee(route('panel.loans.show', $loan));
        $this->get(route('panel.my_bills.create', ['kind' => 'instalment']))->assertOk()->assertSee(route('panel.loans.index'));
        $this->assertSame(0, RecurringBill::query()->count());
        $this->asMyStaff(['home.assistant.bill.view']);
        $this->get(route('panel.my_bills.index'))->assertOk()->assertDontSee('ফ্রিজের ঋণ');
    }

    public function test_what_is_refused(): void
    {
        $post = fn (array $with) => $this->from(route('panel.my_bills.create', ['kind' => 'gas']))->post(route('panel.my_bills.store'), $with + ['kind' => 'gas', 'name' => 'গ্যাস', 'amount_kind' => 'fixed', 'amount' => '1080', 'day' => '5']);
        $post(['kind' => 'secret'])->assertSessionHasErrors('kind');
        $post(['amount' => ''])->assertSessionHasErrors('amount');
        $post(['amount' => '-5'])->assertSessionHasErrors('amount');
        $post(['day' => '৩১'])->assertSessionHasErrors('day');
        $post(['frequency' => 'yearly'])->assertSessionHasErrors('month_of_year');
        $post(['expense_account_id' => $this->homeAccount('1010')])->assertSessionHasErrors('expense_account_id');
        $post(['ends_on' => '2026-01-01'])->assertSessionHasErrors('ends_on');
        $post(['name' => ['x']])->assertSessionHasErrors('name');
        $post(['amount_kind' => 'variable', 'amount' => ''])->assertSessionHasNoErrors();
        $post([])->assertSessionHasErrors('name');
        $this->assertSame(1, RecurringBill::query()->count());
    }

    public function test_who_may_do_what(): void
    {
        $bill = $this->bill();
        $run = $bill->runs()->sole();
        $staff = $this->asMyStaff([]);
        $this->assertSame([], Today::rows($this->home, $staff, '2026-12-31'));
        $this->get(route('panel.my_bills.index'))->assertForbidden();
        $this->get(route('panel.my_bills.show', $bill))->assertForbidden();
        $this->asMyStaff(['home.assistant.bill.view']);
        $this->get(route('panel.my_bills.index'))->assertOk()->assertDontSee(route('panel.my_bills.runs.pay', $run));
        $this->get(route('panel.my_bills.show', $bill))->assertOk()->assertDontSee(route('panel.my_bills.edit', $bill));

        foreach ([['get', route('panel.my_bills.create')], ['get', route('panel.my_bills.runs.pay', $run)], ['post', route('panel.my_bills.runs.skip', $run)], ['post', route('panel.my_bills.runs.pay.store', $run)], ['post', route('panel.my_bills.early', $bill)], ['post', route('panel.my_bills.active', $bill)]] as [$how, $url]) {
            $this->{$how}($url)->assertForbidden();
        }
        // Another person's bill does not exist here.
        $this->signInOwner('assistant');
        $this->get(route('panel.my_bills.show', $bill))->assertNotFound();
        $this->get(route('panel.my_bills.runs.pay', $run))->assertNotFound();
    }

    public function test_a_bill_of_the_general_page_is_there_too(): void
    {
        $bill = Bills::save($this->home, null, ['name' => 'পুরোনো বিল', 'bill_kind' => 'service_charge', 'expense_account_id' => $this->homeAccount('5290'), 'frequency' => 'every_n_days', 'interval_days' => 30, 'starts_on' => '2026-12-20', 'amount_kind' => 'fixed', 'amount_paisa' => 500_00, 'due_after_days' => 7, 'remind_before_days' => 3, 'auto_create' => 'draft'], $this->homeUserId);
        BillScheduler::makeRuns($bill);
        $this->assertSame(['2026-12-27 run', '2027-01-26 next'], $this->rows('2027-01-31'));
        $this->get(route('panel.my_bills.show', $bill))->assertOk()->assertSee('সার্ভিস চার্জ');
        $this->get(route('panel.my_bills.edit', $bill))->assertRedirect(route('panel.recurring_bills.edit', $bill));
        $this->get(route('panel.recurring_bills.create'))->assertOk()->assertSee('স্কুলের বেতন');
    }

    public function test_the_demo_is_filled_once(): void
    {
        $this->homeOwner->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(MyDemoSeeder::class);
        $this->seed(MyDemoSeeder::class);
        $id = MyDemoSeeder::business()->getKey();

        foreach (['recurring_bills' => 4, 'my_papers' => 3, 'my_days' => 4] as $table => $n) {
            $this->assertSame($n, DB::table($table)->where('business_id', $id)->count(), $table);
        }
    }

    public function test_the_dashboard_and_the_privacy_page(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.my_bills.index'))->assertSee(route('panel.my_days.calendar'))->assertSee('একটা জন্মদিন লিখুন')->assertSee('জন্মদিন ও ক্যালেন্ডার')->assertSee(route('panel.my_papers.index'))->assertSee(route('panel.my_days.index'))->assertDontSee(route('panel.sales.create'));
        $this->get(route('panel.home_privacy.edit'))->assertOk()->assertSee('কাগজের ছবি, নম্বর (শেষ ৪ অঙ্ক দেখা যায়), কার কাগজ আর নোট');
        $this->assertEnglish(route('panel.home_privacy.edit'), 'home');
    }

    public function test_every_page_in_english(): void
    {
        $bill = $this->bill();
        $this->bill(['name' => 'Tax', 'kind' => 'other', 'frequency' => 'yearly', 'month_of_year' => 6, 'amount_kind' => 'variable']);

        foreach ([route('panel.my_bills.index'), route('panel.my_bills.create'), route('panel.my_bills.create', ['kind' => 'instalment']), route('panel.my_bills.show', $bill), route('panel.my_bills.edit', $bill), route('panel.my_bills.runs.pay', $bill->runs()->sole())] as $url) {
            $this->assertEnglish($url, '(my_bills|recurring_bills)');
        }
    }

    /** Batch 51: photos of the bill, encrypted on the disk, seen by who sees the bill. */
    public function test_photos_of_a_bill_are_kept_encrypted(): void
    {
        $bill = $this->bill(['amount_kind' => 'variable', 'paisa' => null, 'kind' => 'electricity', 'name' => 'বিদ্যুৎ']);
        $run = $bill->runs()->sole();
        $this->get(route('panel.my_bills.runs.pay', $run))->assertOk()->assertSee('name="photos[]"', false)->assertSee('multipart/form-data', false);
        $pay = ['amount' => '875', 'paid_on' => '2026-12-24', 'payment_account_id' => $this->homeAccount('1010')];
        $this->post(route('panel.my_bills.runs.pay.store', $run), $pay + ['photos' => [\Illuminate\Http\UploadedFile::fake()->create('x.txt', 5)]])->assertSessionHasErrors();
        $this->assertSame(0, $this->homeBooks('5110'));
        $this->post(route('panel.my_bills.runs.pay.store', $run), $pay + ['photos' => [\Illuminate\Http\UploadedFile::fake()->image('bill.jpg', 300, 200)]])->assertRedirect(route('panel.my_bills.index'))->assertSessionHasNoErrors();
        $photo = \App\Models\Document::query()->sole();
        $file = \Illuminate\Support\Facades\Storage::disk('local')->get($photo->file_path);
        $this->assertTrue($photo->sealed);
        $this->assertFalse(@getimagesizefromstring((string) $file));
        $url = route('panel.record_photos.show', $photo);
        $this->get(route('panel.my_bills.show', $bill))->assertOk()->assertSee($url);
        $this->get(route('panel.my_bills.index'))->assertOk()->assertDontSee('photo.jpg');
        $shown = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(300, getimagesizefromstring((string) $shown->getContent())[0]);

        // Who only looks sees it and adds nothing; who may write bills adds one; nobody else opens it.
        $more = ['photos' => [\Illuminate\Http\UploadedFile::fake()->image('two.jpg', 310, 200)]];
        $this->asMyStaff(['home.assistant.bill.view']);
        $this->get($url)->assertOk();
        $this->post(route('panel.record_photos.store', ['bill_run', $run]), $more)->assertForbidden();
        $this->asMyStaff(['home.assistant.bill.view', 'home.assistant.bill.manage']);
        $this->post(route('panel.record_photos.store', ['bill_run', $run]), $more)->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Models\Document::query()->count());
        $this->asMyStaff(['home.assistant.task.view']);
        $this->get($url)->assertNotFound();
    }

    /** "Not this time": no reminder and not on the list any more; the next month comes as ever. */
    public function test_a_month_without_a_bill_is_not_reminded_of(): void
    {
        $bill = $this->bill();
        $this->post(route('panel.my_bills.runs.skip', $bill->runs()->sole()))->assertSessionHas('success');
        \App\Modules\RecurringBills\Support\BillScheduler::run('2026-12-28');
        \App\Modules\RecurringBills\Support\BillScheduler::remind('2026-12-28');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('notifications')->count());
        $this->assertSame(['2027-01-27 next'], $this->rows('2027-01-31'));
        $this->get(route('panel.my_bills.show', $bill))->assertOk()->assertSee('এবার ছিল না');
    }
}
