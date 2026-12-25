<?php

namespace App\Modules\MyBills\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Home\Tests\Ids;
use App\Modules\Home\Tests\WalksPages;
use App\Modules\MyDays\Models\MyDay;
use App\Modules\MyDays\Support\DayNews;
use App\Modules\MyPapers\Models\MyPaper;
use App\Modules\MyPapers\Support\PaperNews;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Support\BillScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M56 Who sees what of a personal assistant: every page of the panel opened by others in the same book and by somebody else, and what stands in the database. Everything is invented. Added by hand (batch 34). */
class MyWallsTest extends TestCase
{
    use MySetup;
    use RefreshDatabase;
    use WalksPages;

    private const WORDS = [
        'paper' => ['কাগজলোক', 'কাগজনোট', 'AB1234567', 'AB-১২৩৪৫৬৭'],
        'day' => ['দিনমানুষ', 'দিননোট'],
        'task' => ['কাজনাম', 'কাজনোট', 'কাজতালিকা', 'কাজধাপ'],
        'bill' => ['বিলনাম'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
        $key = fn () => (string) Str::uuid();
        $this->post(route('panel.my_bills.store'), ['kind' => 'school', 'name' => 'বিলনাম', 'amount_kind' => 'fixed', 'amount' => '7531', 'day' => '24'])->assertSessionHasNoErrors();
        $this->post(route('panel.my_papers.store'), ['kind' => 'passport', 'whose' => 'কাগজলোক', 'expires_on' => '2027-01-23', 'number' => 'AB1234567', 'words' => 'কাগজনোট', 'pictures' => [UploadedFile::fake()->image('a.jpg', 300, 300)], 'form_key' => $key()])->assertSessionHasNoErrors();
        $this->post(route('panel.my_days.store'), ['kind' => 'birthday', 'name' => 'দিনমানুষ', 'day' => '25', 'month' => '12', 'year' => '1987', 'words' => 'দিননোট', 'remind' => ['0', '1'], 'form_key' => $key()])->assertSessionHasNoErrors();
        $this->post(route('panel.my_tasks.store'), ['title' => 'কাজনাম', 'when' => 'today', 'time' => '11:30', 'remind' => 'hour', 'repeat' => 'none', 'list' => 'কাজতালিকা', 'words' => 'কাজনোট', 'steps' => 'কাজধাপ', 'form_key' => $key()])->assertSessionHasNoErrors();
        $this->post(route('panel.my_tasks.store'), ['title' => 'কাজনাম', 'when' => 'today', 'time' => '18:30', 'remind' => 'at', 'repeat' => 'daily', 'form_key' => $key()])->assertSessionHasNoErrors();
    }

    /** @return array<string, list<string>> */
    private function ids(): array
    {
        $id = fn (string $table) => DB::table($table)->where('business_id', $this->home->getKey())->pluck('id')->map(strval(...))->all();
        $bills = $id('recurring_bills');
        $all = ['myPaper' => $id('my_papers'), 'myDay' => $id('my_days'), 'myTask' => $id('my_tasks'), 'recurringBill' => $bills, 'bill' => $bills, 'run' => $id('recurring_bill_runs'), 'document' => $id('documents'), 'picture' => $id('documents'), 'schedule' => $id('schedules'),
            'reminder' => $id('schedules'), 'task' => [...$id('my_tasks'), ...$id('schedules')], 'party' => $id('parties'), 'voucher' => $id('vouchers'), 'account' => DB::table('ledger_lines')->where('business_id', $this->home->getKey())->distinct()->pluck('account_id')->map(strval(...))->all(), 'notification' => $id('notifications'), 'auditLog' => $id('audit_logs')];

        // The names of the routes in camel and snake.
        foreach ($all as $name => $ids) {
            $all[Str::snake($name)] = $ids;
        }

        return $all;
    }

    /** @param list<string> $keys */
    private function lookAs(array $keys, string $mine): void
    {
        $this->asMyStaff($keys);
        $pages = $this->walk($this->ids());
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], array_diff_key(self::WORDS, [$mine => 1])), $mine);
        $mine === '' || $this->assertNotSame([], $this->leaks($pages, array_intersect_key(self::WORDS, [$mine => 1])), $mine);
    }

    public function test_one_key_opens_one_thing(): void
    {
        $common = ['core.document.document.view', 'core.party.party.view'];
        $this->lookAs([...$common, 'home.assistant.paper.view'], 'paper');
    }

    public function test_the_key_of_tasks_opens_no_paper_and_no_day(): void
    {
        $this->lookAs(['core.document.document.view', 'home.assistant.task.view'], 'task');
    }

    public function test_a_manager_sees_nothing_of_it_until_the_owner_gives_a_key(): void
    {
        $user = $this->signInStaff($this->home, 'manager');
        $this->openBusinessAs($user, $this->home);
        $pages = $this->walk($this->ids());
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], array_diff_key(self::WORDS, ['bill' => 1])));
    }

    public function test_somebody_else_finds_nothing_by_an_address(): void
    {
        $ids = $this->ids();
        $this->signInOwner('assistant');
        $pages = $this->walk($ids);
        $this->assertSame([], $this->leaks($pages + ['phone' => $this->phone()], self::WORDS));
        $this->assertSame([], array_values(array_filter(array_keys($pages), fn (string $a) => preg_match('#^panel/my_[a-z_]+/.*[0-9a-f]{8}-#', $a) === 1)));
    }

    public function test_a_deleted_account_leaves_nothing_of_it(): void
    {
        $sets = collect(ExportSets::business($this->home->fresh())['sets'])->keyBy('key');
        $text = $sets->only(['my_papers', 'my_days', 'my_tasks', 'recurring_bills'])->map(fn (array $set) => $set['query']->get()->map(fn ($row) => ExportSets::clean($set, (array) $row, 'business'))->all())->toJson(JSON_UNESCAPED_UNICODE);
        foreach (['কাজনাম', 'কাজনোট', 'দিনমানুষ', 'বিলনাম', 'passport'] as $word) {
            $this->assertStringContainsString($word, $text);
        }

        $this->home->forceFill(['status' => 'closed'])->save();
        $request = AccountDeletion::request($this->homeOwner->fresh(), 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([0, 0, 0, 0], [DB::table('my_papers')->count(), DB::table('my_days')->count(), DB::table('my_tasks')->whereNotNull('data_enc')->count(), DB::table('documents')->where('documentable_type', 'my_paper')->whereNull('purged_at')->count()]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** What the privacy page promises (Home, privacy_assistant). */
    public function test_nothing_that_is_promised_to_be_hidden_stands_in_the_database(): void
    {
        $this->homeEntry('expense', '5130', 611_00, words: 'খরচকথা');
        $paper = MyPaper::query()->sole();
        $this->put(route('panel.my_papers.update', $paper), ['kind' => 'passport', 'whose' => 'কাগজলোক', 'expires_on' => '2027-01-23', 'words' => 'কাগজনোট বদল'])->assertSessionHasNoErrors();
        MyTask::query()->orderBy('id')->each(fn (MyTask $t) => $this->post(route('panel.my_tasks.done', $t)));
        BillScheduler::run('2026-12-24');
        BillScheduler::remind('2026-12-24');
        PaperNews::run();
        DayNews::run();
        ScheduleJob::run();
        ReminderJob::run();
        $this->post(route('panel.my_voice.store'), ['text' => 'কাল বিকেল পাঁচটায় বলাকথা']);

        $this->assertSame([], $this->readable([...array_merge(...array_values(array_diff_key(self::WORDS, ['bill' => 1]))), '1987', 'খরচকথা', 'বলাকথা']));
        $this->assertNotSame([], $this->told('my.paper'));
        $this->assertNotSame([], $this->told('my.day'));

        foreach (['audit_logs', 'notifications', 'schedules', 'sms_messages'] as $table) {
            $rows = Ids::without(json_encode(DB::table($table)->where('business_id', $this->home->getKey())->get(), JSON_UNESCAPED_UNICODE));
            foreach (['বিলনাম', '7531', '৭,৫৩১', 'পাসপোর্ট'] as $word) {
                $this->assertStringNotContainsString($word, preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27}/', '#', $rows), $table);
            }
        }
        foreach (Storage::disk('local')->allFiles() as $file) {
            $this->assertFalse(@getimagesizefromstring((string) Storage::disk('local')->get($file)), $file);
        }

        $this->assertStringNotContainsString('বলাকথা', serialize(session()->all()));
        $this->assertSame([1, 1], [MyDay::query()->count(), RecurringBill::query()->count()]);
    }
}
