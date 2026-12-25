<?php

namespace App\Modules\MyVoice\Tests;

use App\Models\Voucher;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\Home\Support\HomeAi;
use App\Modules\MyBills\Tests\MySetup;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\MyVoice\Support\AiHelp;
use App\Modules\MyVoice\Support\Mic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M56.05 Writing by speaking: the sentence, the page to check, saving. Thursday 24 December 2026, 11:00 in Dhaka (MySetup). Added by hand (batch 34). */
class MyVoiceTest extends TestCase
{
    use AiTestSetup, MySetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
    }

    private function say(string $text, string $query = ''): TestResponse
    {
        $this->post('/panel/my_voice', ['text' => $text])->assertRedirect('/panel/my_voice/check')->assertSessionHasNoErrors();

        return $this->get('/panel/my_voice/check'.$query);
    }

    /** @return array<string, mixed> */
    private function cost(array $change = []): array
    {
        return $change + ['kind' => 'expense', 'amount' => '৫০০', 'heading' => $this->homeAccount('5130'), 'account_id' => $this->homeAccount('1010'), 'on' => '2026-12-24', 'note' => 'বাজারে'];
    }

    public function test_a_sentence_with_two_costs_is_shown_and_saved_once(): void
    {
        $page = $this->say('বাজারে ৫০০ আর রিকশায় ৬০')->assertOk()->assertSee('বাজারে ৫০০ আর রিকশায় ৬০')->assertSee('items[1][amount]', false)->assertDontSee('AI দিয়ে বুঝে নিন');
        $html = (string) $page->getContent();
        $this->assertStringContainsString('<option value="'.$this->homeAccount('5130').'" selected', $html);
        $this->assertStringContainsString('<option value="'.$this->homeAccount('5120').'" selected', $html);
        $this->assertSame(0, Voucher::query()->whereIn('voucher_type', ['expense', 'income'])->count(), 'nothing before the press');
        $sent = ['form_key' => (string) Str::uuid(), 'items' => [$this->cost(), $this->cost(['amount' => '60', 'heading' => $this->homeAccount('5120'), 'note' => ''])]];
        $this->post('/panel/my_voice/confirm', $sent)->assertRedirect('/panel/my_voice')->assertSessionHas('success', '২টা টাকার হিসাব লেখা হলো।');
        $this->post('/panel/my_voice/confirm', $sent)->assertRedirect('/panel/my_voice')->assertSessionHasNoErrors();
        $this->assertSame([2, 500_00, 60_00, 10000_00 - 560_00], [Voucher::query()->where('voucher_type', 'expense')->count(), $this->homeBooks('5130'), $this->homeBooks('5120'), $this->homeBooks('1010')]);
        $this->get('/panel/my_voice/check')->assertRedirect('/panel/my_voice');
    }

    public function test_a_task_is_written_with_its_day_time_and_repeating(): void
    {
        $this->say('প্রতি শুক্রবার বিকাল ৫টায় গাছে পানি')->assertOk()->assertSee('value="17:00"', false)->assertSee('value="weekly" checked', false);
        $this->post('/panel/my_voice/confirm', ['form_key' => (string) Str::uuid(), 'items' => [['kind' => 'task', 'title' => 'গাছে পানি', 'when' => 'tomorrow', 'time' => '১৭:০০', 'remind' => 'at', 'repeat' => 'weekly', 'every' => '১', 'days' => ['fri']]]])
            ->assertRedirect('/panel/my_voice')->assertSessionHas('success', '১টা কাজ লেখা হলো।');
        $t = MyTask::query()->sole();
        $this->assertSame(['গাছে পানি', '2026-12-25', '17:00', ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => ['fri']]], [$t->title(), $t->day->toDateString(), $t->time, array_replace(['freq' => null, 'interval' => null, 'by_weekday' => null], $t->rule)]);
        $this->assertNotNull($t->schedule_id);
    }

    public function test_the_sentence_is_kept_nowhere(): void
    {
        $lines = [];
        Log::listen(function ($m) use (&$lines) {
            $lines[] = $m->message.json_encode($m->context, JSON_UNESCAPED_UNICODE);
        });
        $this->say('বাজারে ৫০০ টাকা বেগুনভাজাওয়ালা');
        $this->assertStringNotContainsString('বেগুনভাজাওয়ালা', json_encode(session()->all(), JSON_UNESCAPED_UNICODE), 'encrypted while it waits');
        // Refused once, then saved without the odd word.
        $this->post('/panel/my_voice/confirm', ['form_key' => $key = (string) Str::uuid(), 'items' => [$this->cost(['amount' => ''])]])->assertRedirect('/panel/my_voice/check?as%5B0%5D=expense');
        $this->get('/panel/my_voice/check?as[0]=expense')->assertOk()->assertSee('কত টাকা, লিখুন।');
        $this->post('/panel/my_voice/confirm', ['form_key' => $key, 'items' => [$this->cost()]])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('বেগুনভাজাওয়ালা', json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->assertNull(session('my_voice'));
        $all = '';

        foreach (DB::select("select table_name from information_schema.tables where table_schema = current_schema() and table_type = 'BASE TABLE'") as $table) {
            DB::table($table->table_name)->count() < 300 && $all .= json_encode(DB::table($table->table_name)->get(), JSON_UNESCAPED_UNICODE);
        }

        $this->assertStringNotContainsString('বেগুনভাজাওয়ালা', $all.implode('', $lines));
        // The note of the cost is kept hidden like all words of a home.
        $this->assertStringStartsWith('hw1:', DB::table('vouchers')->where('voucher_type', 'expense')->value('notes'));
    }

    public function test_kinds_can_be_changed_and_left_out(): void
    {
        $this->say('ফুস্কি ৮০ টাকা')->assertSee('কোন খাতের, বুঝিনি')->assertSee('নিশ্চিত হতে পারিনি');
        $this->get('/panel/my_voice/check?as[0]=task')->assertOk()->assertSee('items[0][when]', false)->assertDontSee('কোন খাতের, বুঝিনি');
        $this->get('/panel/my_voice/check?as[0]=income')->assertOk()->assertSee('কোথায় জমা হলো');
        $this->get('/panel/my_voice/check?as[0]=skip')->assertOk()->assertSee('এটা লেখা হবে না।');
        $this->get('/panel/my_voice/check?as[0]=rubbish')->assertOk();
        $this->get('/panel/my_voice/check?as=rubbish')->assertOk();
        $this->get('/panel/my_voice/check?as[0][]=x')->assertOk();
        $this->post('/panel/my_voice/confirm', ['form_key' => (string) Str::uuid(), 'items' => [['kind' => 'skip']]])->assertSessionHas('success', 'কিছু লেখা হয়নি।');
        $this->say('রহিমকে ৫০০ টাকা ধার দিলাম')->assertSee('ধার খরচ বা আয় নয়');
        $this->post('/panel/my_voice/discard')->assertRedirect('/panel/my_voice');
        $this->get('/panel/my_voice/check')->assertRedirect('/panel/my_voice');
        $this->assertSame(0, Voucher::query()->whereIn('voucher_type', ['expense', 'income'])->count());
    }

    public function test_an_income_and_a_mixed_sentence(): void
    {
        $this->say('বেতন পেলাম ৩০ হাজার টাকা')->assertSee('কোথায় জমা হলো');
        $this->post('/panel/my_voice/confirm', ['form_key' => (string) Str::uuid(), 'items' => [$this->cost(['kind' => 'income', 'amount' => '৩০,০০০', 'heading' => $this->homeAccount('4030'), 'account_id' => $this->homeAccount('1020')]), ['kind' => 'task', 'title' => 'ডাক্তার', 'when' => 'none']]])
            ->assertSessionHas('success', '১টা কাজ লেখা হলো। ১টা টাকার হিসাব লেখা হলো।');
        $this->assertSame([80000_00, 1], [$this->homeBooks('1020'), MyTask::query()->count()]);
    }

    public function test_what_is_refused_saves_nothing_at_all(): void
    {
        $post = fn (array ...$items) => $this->post('/panel/my_voice/confirm', ['form_key' => (string) Str::uuid(), 'items' => $items]);
        $post($this->cost(), $this->cost(['heading' => (string) Str::uuid()]))->assertSessionHasErrors('items.1.heading');
        $post($this->cost(['heading' => $this->homeAccount('1010')]))->assertSessionHasErrors('items.0.heading');
        $post($this->cost(['account_id' => $this->homeAccount('5130')]))->assertSessionHasErrors('items.0.account_id');
        $post($this->cost(['on' => '2026-12-25']))->assertSessionHasErrors(['items.0.on' => 'টাকা দেওয়া বা পাওয়ার দিন আজকের পরে হতে পারে না।']);
        $post($this->cost(['kind' => 'transfer']))->assertSessionHasErrors('items.0.kind');
        $post(['kind' => 'task', 'title' => ''])->assertSessionHasErrors('items.0.title');
        $post(['kind' => ['x']], ['amount' => ['x']])->assertSessionHasErrors('items.0.kind');
        $this->post('/panel/my_voice/confirm', ['items' => 'x'])->assertSessionHasErrors(['form_key', 'items']);
        $this->post('/panel/my_voice', ['text' => '  '])->assertSessionHasErrors('text');
        $this->post('/panel/my_voice', ['text' => ['x']])->assertSessionHasErrors('text');
        $this->post('/panel/my_voice', ['text' => str_repeat('ক', 501)])->assertSessionHasErrors('text');
        $this->get('/panel/my_voice')->assertOk();
        // The task of the same page does not stay either when a cost is refused later.
        config(['hisabdali.my_tasks.open_max' => 0]);
        $post($this->cost(), ['kind' => 'task', 'title' => 'কাজ'])->assertSessionHasErrors('form');
        $this->assertSame([0, 0], [Voucher::query()->whereIn('voucher_type', ['expense', 'income'])->count(), MyTask::query()->count()]);
    }

    public function test_who_may_write_what(): void
    {
        $this->asMyStaff(['home.assistant.task.view', 'home.assistant.task.manage']);
        $this->get('/panel/my_voice')->assertForbidden();
        $this->post('/panel/my_voice/confirm', [])->assertForbidden();
        $this->get('/panel/my_day')->assertOk()->assertDontSee('/panel/my_voice"', false);
        $this->asMyStaff(['home.assistant.task.view', 'home.assistant.task.manage', 'home.assistant.voice.use']);
        $this->get('/panel/my_day')->assertOk()->assertSee('/panel/my_voice"', false);
        $this->say('বাজারে ৫০০ টাকা')->assertOk()->assertDontSee('as%5B0%5D=expense', false);
        $this->post('/panel/my_voice/confirm', ['form_key' => (string) Str::uuid(), 'items' => [$this->cost()]])->assertSessionHasErrors('items.0.kind');
        $this->asMyStaff(['home.assistant.voice.use']);
        $this->get('/panel/my_voice')->assertOk()->assertSee('অনুমতি নেই');
        $this->signInOwner('shop');
        $this->assertNotSame(200, $this->get('/panel/my_voice')->status());
    }

    public function test_the_microphone_is_off_until_it_is_switched_on(): void
    {
        $this->get('/panel/my_voice')->assertOk()->assertDontSee('SpeechRecognition', false)->assertSee('আপনার ব্রাউজারের কোম্পানির');
        $this->post('/panel/my_voice/mic', ['on' => 1])->assertRedirect('/panel/my_voice');
        $this->assertNotNull(Mic::since($this->home->fresh(), $this->homeOwner));
        $this->get('/panel/my_voice')->assertSee('SpeechRecognition', false)->assertSee('bn-BD', false);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'home.assistant.voice.mic')->count());
        // Another person of the same book has to say so himself.
        $user = $this->asMyStaff(['home.assistant.voice.use', 'home.assistant.task.manage']);
        $this->assertNull(Mic::since($this->home->fresh(), $user));
        $this->get('/panel/my_voice')->assertDontSee('SpeechRecognition', false);
        $this->asMe();
        $this->post('/panel/my_voice/mic', ['on' => 0]);
        $this->assertNull(Mic::since($this->home->fresh(), $this->homeOwner));
        $this->get('/panel/my_voice')->assertDontSee('SpeechRecognition', false);
    }

    public function test_ai_is_only_offered_when_the_owner_let_it_read(): void
    {
        $this->assertFalse(AiHelp::offered($this->home, $this->homeOwner));
        $this->say('ফুস্কি ৮০ টাকা')->assertDontSee('AI দিয়ে বুঝে নিন');
        $this->post('/panel/my_voice/ai')->assertRedirect('/panel/my_voice/check')->assertSessionHas('error');
        HomeAi::set($this->home, true, $this->homeOwner);
        // The owner's switch alone is not enough: the person has to agree to AI too.
        $this->assertFalse(AiHelp::offered($this->home->fresh(), $this->homeOwner));
        $this->assertSame(0, AiDraft::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_persons_press_hands_the_sentence_to_the_ai_page(): void
    {
        $this->aiSetUp();
        $this->enableAi($this->home);
        $this->consentAi($this->homeOwner);
        $this->say('ফুস্কি ৮০ টাকা')->assertDontSee('AI দিয়ে বুঝে নিন');
        HomeAi::set($this->home, true, $this->homeOwner);
        // Sure of itself, or a task: no need for AI.
        $this->say('বাজারে ৫০০ টাকা')->assertDontSee('AI দিয়ে বুঝে নিন');
        $this->say('ফুস্কি ৮০ টাকা')->assertSee('AI দিয়ে বুঝে নিন')->assertSee('আপনার AI ক্রেডিট থেকে কাটবে');
        $this->assertSame(0, AiDraft::query()->withoutGlobalScope('business')->count(), 'never by itself');
        $this->post('/panel/my_voice/ai')->assertRedirect(route('panel.ai_drafts.show', $draft = AiDraft::query()->withoutGlobalScope('business')->sole()));
        $this->assertSame((string) $this->homeOwner->getKey(), (string) $draft->user_id);
        $this->assertNull(session('my_voice'));
        $this->aiTearDown();
    }

    public function test_the_pages_in_english(): void
    {
        $this->assertEnglish('/panel/my_voice', '(my_voice|my_tasks)');
        $this->say('কাল ৫টায় ফুস্কি আর ফুস্কি ৮০ টাকা আর বেতন পেলাম ৫০০০ টাকা')->assertOk();
        $this->assertEnglish('/panel/my_voice/check', '(my_voice|my_tasks)');
        $this->assertEnglish('/panel/my_voice/check?as[0]=task&as[1]=skip', '(my_voice|my_tasks)');
    }
}
