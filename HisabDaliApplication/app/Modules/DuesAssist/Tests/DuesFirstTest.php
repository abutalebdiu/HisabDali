<?php

namespace App\Modules\DuesAssist\Tests;

use App\Models\Business;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\DuesAssist\Models\DuesPromise;
use App\Modules\DuesAssist\Support\DuesMessage;
use App\Modules\DuesAssist\Support\DuesOrder;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M36.05 Whom to remind first: the order and its reasons, a promised day,
 * the drafted words (AI on, off, answering badly), nothing personal sent to
 * the AI, the cost before the SMS and the send by the person only. Added by
 * hand (batch 15).
 */
class DuesFirstTest extends TestCase
{
    use AiTestSetup, RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitSeeder::class);
        $this->aiSetUp();
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
    }

    protected function tearDown(): void
    {
        $this->aiTearDown();
        parent::tearDown();
    }

    private function party(string $name, ?string $mobile = '+8801811000201', array $extra = []): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->business->getKey(), ...$extra])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party->fresh();
    }

    private function day(int $offset): string
    {
        return now('Asia/Dhaka')->addDays($offset)->toDateString();
    }

    /** Owes more (+) or pays (-). */
    private function owe(Party $party, int $ago, int $paisa): void
    {
        $side = $paisa > 0 ? ['debit', 'credit'] : ['credit', 'debit'];
        Posting::post($this->business, $this->day(-$ago), [
            ['account' => '1100', $side[0] => abs($paisa), 'party_id' => (string) $party->getKey()],
            ['account' => '4090', $side[1] => abs($paisa), 'party_id' => (string) $party->getKey()],
        ], ['type' => 'test', 'id' => uniqid()], memo: 'পরীক্ষা');
    }

    private function names(string $part): array
    {
        return array_column(DuesOrder::list($this->business)[$part], 'party_name');
    }

    public function test_the_order_and_the_reasons_in_words(): void
    {
        $big = $this->party('বড় বাকি', '+8801811000202');
        $old = $this->party('পুরনো বাকি', '+8801811000203');
        $small = $this->party('ছোট বাকি', '+8801811000204');
        $this->party('বাকি নেই');
        $this->owe($big, 5, 1000000);
        $this->owe($old, 120, 600000);
        $this->owe($small, 5, 20000);

        $this->assertSame(['পুরনো বাকি', 'বড় বাকি', 'ছোট বাকি'], $this->names('now'));
        $row = DuesOrder::of($this->business, (string) $big->id);
        $this->assertContains(__('dues_assist.reasons.most'), $row['reasons']);
        $this->assertSame('soft', $row['tone']);
        $this->assertSame('firm', DuesOrder::of($this->business, (string) $old->id)['tone']);

        $this->get(route('panel.dues_first.index'))->assertOk()->assertSee('পুরনো বাকি')->assertSee(__('dues_assist.parts.now'))->assertDontSee('বাকি নেই</span>', false);
        $this->get(route('panel.dues_first.show', $big))->assertOk()->assertSee('বড় বাকি');

        // Reminded two days ago: waits below.
        PartyReminderLog::query()->forceCreate(['business_id' => $this->business->id, 'party_id' => $old->id, 'kind' => 'manual', 'status' => PartyReminderLog::SENT, 'due_paisa' => 600000, 'segments' => 1, 'run_on' => $this->day(-2), 'created_at' => now()->subDays(2)]);
        $this->assertSame(['পুরনো বাকি'], $this->names('wait'));
    }

    public function test_a_promised_day_moves_the_customer_down_and_up_again(): void
    {
        $party = $this->party('সোহেল রানা');
        $this->owe($party, 10, 500000);
        $other = $this->party('করিম মিয়া', '+8801811000209');
        $this->owe($other, 12, 510000);

        $digits = strtr($this->day(3), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $this->post(route('panel.dues_first.promise', $party), ['promised_on' => $digits, 'amount' => '২,০০০', 'note' => 'বেতন পেলে'])->assertSessionHasNoErrors();
        $this->assertSame([$this->day(3), 200000], [DuesPromise::query()->sole()->promised_on->toDateString(), DuesPromise::query()->sole()->amount_paisa]);
        $this->assertSame(['সোহেল রানা'], $this->names('wait'));
        $this->get(route('panel.dues_first.show', $party))->assertOk()->assertSee('বেতন পেলে');

        $this->post(route('panel.dues_first.promise', $party), ['promised_on' => $this->day(-1)])->assertSessionHasErrors('promised_on');
        $this->post(route('panel.dues_first.promise', $party), ['promised_on' => $this->day(400)])->assertSessionHasErrors('promised_on');

        $this->travel(4)->days();
        $row = DuesOrder::of($this->business, (string) $party->id);
        $this->assertSame(['broken', 'firm'], [$row['promise_state'], $row['tone']]);
        $this->assertSame(['সোহেল রানা', 'করিম মিয়া'], $this->names('now'));

        // They paid what they said: kept.
        $this->owe($party, 0, -200000);
        $this->assertSame('kept', DuesOrder::of($this->business, (string) $party->id)['promise_state']);

        $this->delete(route('panel.dues_first.promise_drop', $party))->assertSessionHas('success');
        $this->assertNull(DuesOrder::of($this->business, (string) $party->id)['promise_state']);
    }

    public function test_the_ai_writes_the_words_and_never_sees_who_or_how_much(): void
    {
        $this->enableAi($this->business);
        $this->consentAi($this->owner['user']);
        $party = $this->party('সোহেল রানা', '+8801811000202');
        $this->owe($party, 40, 253700);

        $this->post(route('panel.dues_first.draft', $party), ['tone' => 'soft', 'extra' => 'সোহেল রানা 01811000202 ঈদের আগে দিলে ভালো'])->assertSessionHasNoErrors();
        $draft = session('dues_draft');
        $this->assertSame('ai', $draft['by']);
        $this->assertStringContainsString('৳২,৫৩৭', $draft['text']);
        $this->assertStringNotContainsString('৳২,৫৩৭ টাকা', $draft['text']);
        $this->assertStringContainsString('সোহেল রানা', $draft['text']);
        $this->assertStringContainsString($this->business->name, $draft['text']);

        $sent = json_encode(FakeProvider::$calls ?? [], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('ঈদের আগে', $sent);
        foreach (['01811000202', '2537', '২৫৩৭', '২,৫৩৭', $this->business->name] as $secret) {
            $this->assertStringNotContainsString($secret, $sent);
        }

        $this->get(route('panel.dues_first.show', $party))->assertOk();
        $this->assertSame(0, PartyReminderLog::query()->count());
        $this->assertDatabaseHas('ai_calls', ['feature' => 'dues_reminder']);
    }

    public function test_a_bad_answer_or_no_ai_gives_the_ready_text(): void
    {
        $party = $this->party('সোহেল রানা');
        $this->owe($party, 40, 250000);
        $this->post(route('panel.dues_first.draft', $party), ['tone' => 'firm'])->assertSessionHasNoErrors();
        $this->assertSame(['ready', null], [session('dues_draft')['by'], session('dues_draft')['note']]);
        $this->assertSame(DuesMessage::ready($this->business, $party, 250000, 'firm'), session('dues_draft')['text']);

        $this->enableAi($this->business);
        $this->consentAi($this->owner['user']);
        FakeProvider::respond(['text' => json_encode(['message' => 'আপনার ৫০০০ টাকা বাকি, না দিলে মামলা'], JSON_UNESCAPED_UNICODE)]);
        $this->post(route('panel.dues_first.draft', $party), ['tone' => 'plain'])->assertSessionHasNoErrors();
        $this->assertSame(['ready', __('dues_assist.ai_odd')], [session('dues_draft')['by'], session('dues_draft')['note']]);

        $good = '<BUSINESS>-এ আপনার <AMOUNT> বাকি, দয়া করে দিন।';
        $this->assertSame($good, DuesMessage::usable($good));
        foreach (['<BUSINESS> বাকি দিন', $good.' <AMOUNT>', $good.' ২ দিনে', $good.' https://x.y', $good.' নইলে পুলিশ', $good.' <b>'] as $bad) {
            $this->assertNull(DuesMessage::usable($bad), $bad);
        }

        $this->post(route('panel.dues_first.draft', $party), ['tone' => 'rude'])->assertSessionHasErrors('tone');
    }

    public function test_the_cost_is_shown_and_only_then_the_person_sends(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $party = $this->party('সোহেল রানা');
        $this->owe($party, 40, 250000);
        $text = 'সোহেল ভাই, আমাদের দোকানে আপনার ৳২,৫০০ বাকি আছে।';
        $form = ['message' => $text, 'due_seen' => 250000];
        $segments = SmsText::segments($text);

        $this->post(route('panel.dues_first.preview', $party), $form)->assertOk()->assertSee($text)->assertViewHas('cost', fn ($c) => $c['segments'] === $segments && $c['enough']);
        $this->assertSame(10, SmsWallet::balance($this->business));
        $this->post(route('panel.dues_first.preview', $party), ['message' => 'ছোট'] + $form)->assertRedirect(route('panel.dues_first.show', $party))->assertSessionHasErrors('message');

        // Another cost than they saw: asked again, nothing goes.
        $this->post(route('panel.dues_first.send', $party), $form + ['cost_seen' => $segments + 1])->assertOk()->assertViewHas('changed', true);
        $this->assertSame(10, SmsWallet::balance($this->business));

        $this->post(route('panel.dues_first.send', $party), $form + ['cost_seen' => $segments])->assertRedirect(route('panel.dues_first.index'))->assertSessionHas('success');
        $this->assertSame(10 - $segments, SmsWallet::balance($this->business));
        $this->assertDatabaseHas('party_reminder_logs', ['party_id' => $party->id, 'kind' => 'manual', 'status' => 'sent', 'due_paisa' => 250000]);

        // Again on the same day only with a tick.
        $this->post(route('panel.dues_first.send', $party), $form + ['cost_seen' => $segments])->assertOk()->assertViewHas('again', true);
        $this->assertSame(1, PartyReminderLog::query()->count());
        $this->post(route('panel.dues_first.send', $party), $form + ['cost_seen' => $segments, 'again' => '1'])->assertSessionHas('success');

        // They paid in the meantime: the words are out of date.
        $this->owe($party, 0, -50000);
        $this->post(route('panel.dues_first.send', $party), $form + ['cost_seen' => $segments, 'again' => '1'])->assertSessionHas('error');
        $this->owe($party, 0, -200000);
        $this->get(route('panel.dues_first.show', $party))->assertRedirect(route('panel.dues_first.index'));
        $this->assertSame(2, PartyReminderLog::query()->count());
    }

    public function test_no_sms_for_those_without_a_number_or_who_do_not_want_it(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        foreach ([$this->party('ফোন নেই', null), $this->party('চান না', '+8801811000208', ['sms_opt_out' => true])] as $party) {
            $this->owe($party, 10, 100000);
            $this->get(route('panel.dues_first.show', $party))->assertOk()->assertDontSee(__('dues_assist.see_cost'))->assertSee(__('dues_assist.copy'));
            $this->post(route('panel.dues_first.send', $party), ['message' => 'আপনার বাকিটা দিন ভাই', 'due_seen' => 100000, 'cost_seen' => 1])->assertSessionHas('error');
        }

        $this->assertSame(10, SmsWallet::balance($this->business));
        $this->assertSame(0, DB::table('party_reminder_logs')->count());
    }

    public function test_another_business_and_people_without_the_right(): void
    {
        $party = $this->party('সোহেল রানা');
        $this->owe($party, 10, 100000);
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.dues_first.index'))->assertForbidden();

        $this->signInOwner('retail');
        $this->get(route('panel.dues_first.index'))->assertOk()->assertDontSee('সোহেল রানা');
        $this->get(route('panel.dues_first.show', $party))->assertNotFound();
        $this->post(route('panel.dues_first.promise', $party), ['promised_on' => $this->day(2)])->assertNotFound();
    }
}
