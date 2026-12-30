<?php

namespace App\Modules\Parties\Tests;

use App\Modules\Billing\Support\Subscriptions;
use App\Modules\Billing\Support\FeeSettings;
use App\Models\Business;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyStatementLink;
use App\Modules\Parties\Support\DuesReminder;
use App\Modules\Parties\Support\ManualReminder;
use App\Modules\Parties\Support\StatementLinks;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Sms\Tests\FakeSmsGateway;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

/** M10.05 The link in a statement SMS: one party's account without a login, for some days, until somebody stops it. Added by hand (batch 50). */
class StatementLinkTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-31 10:00', 'Asia/Dhaka'));
        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->business = $this->signInOwner('farm')['business'];
        $this->channel('link');
        SmsWallet::credit($this->business, 50, 'grant');
    }

    public function test_the_statement_by_hand_carries_a_link_of_its_own_and_the_cost_counts_it(): void
    {
        [$rahim, $karim] = [$this->party('রহিম', '+8801811000201'), $this->party('করিম', '+8801811000202')];
        $this->owe($rahim, '2026-12-10', 250000);
        $this->owe($karim, '2026-12-11', 99900);
        $form = ['party_ids' => [(string) $rahim->id, (string) $karim->id], 'template_key' => 'statement'];

        $prepared = ManualReminder::prepare($this->business, $form['party_ids'], 'statement');
        $this->assertStringContainsString(route('party_statement.short', StatementLinks::COVER), $prepared['ready'][0]['body']);
        $this->assertSame(0, PartyStatementLink::query()->count());
        $this->post(route('panel.parties.reminder_preview'), $form)->assertOk()->assertSee('প্রত্যেকের নিজের ঠিকানা');

        $codes = $this->codesOf(fn () => $this->post(route('panel.parties.reminder_send'), $form + ['cost_seen' => $prepared['preview']['segments']])->assertRedirect(route('panel.parties.reminders')));
        $this->assertCount(2, array_unique($codes));

        // The real address has as many letters as the one that was counted.
        $this->assertSame($prepared['preview']['segments'], (int) SmsMessage::query()->sum('segments'));
        $this->assertSame(50 - $prepared['preview']['segments'], SmsWallet::balance($this->business));

        // Neither the log of SMS nor the table can open an account.
        foreach ($codes as $code) {
            $this->assertSame(0, SmsMessage::query()->where('body', 'like', '%'.$code.'%')->count());
            $this->assertSame(0, PartyStatementLink::query()->where('code_hash', $code)->count());
        }

        auth()->logout();
        $page = $this->get('/h/'.$codes[(string) $rahim->mobile])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertSee('noindex')
            ->assertSee('রহিম')->assertSee('৳২,৫০০.০০')->assertSee($this->business->name)->assertDontSee('করিম')->assertDontSee('৯৯৯');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertDoesNotMatchRegularExpression('/1811000201|১৮১১০০০২০১|<script|গোপন/u', $page->getContent());
        $this->get('/h/'.$codes[(string) $karim->mobile])->assertOk()->assertSee('৳৯৯৯.০০')->assertDontSee('রহিম');
    }

    public function test_the_month_end_sends_it_and_a_short_sms_has_none(): void
    {
        $rahim = $this->party('রহিম');
        $this->owe($rahim, '2026-12-10', 250000);
        $codes = $this->codesOf(fn () => DuesReminder::run(now('Asia/Dhaka')));
        $this->assertCount(1, $codes);
        $this->assertSame('2027-01-07', PartyStatementLink::query()->sole()->expires_at->timezone('Asia/Dhaka')->toDateString());

        $this->channel('sms');
        $text = ManualReminder::prepare($this->business->fresh(), [(string) $rahim->id], 'statement')['ready'][0]['body'];
        $this->assertStringNotContainsString('/h/', $text);
    }

    public function test_no_link_is_left_of_an_sms_that_did_not_go(): void
    {
        $rahim = $this->party('রহিম');
        $this->owe($rahim, '2026-12-10', 250000);
        SmsWallet::account($this->business)->forceFill(['balance' => 0])->save();
        $this->assertFalse(StatementLinks::send($this->business, $rahim, 250000, now('Asia/Dhaka'), 'manual', null, null)->wentOut());
        $this->assertSame(0, PartyStatementLink::query()->count());
    }

    /** The gateway says no: the balance is as before, no link is left, and the code is not in the log either. */
    public function test_an_sms_the_company_did_not_take_leaves_no_link_and_costs_nothing(): void
    {
        $rahim = $this->party('রহিম');
        $this->owe($rahim, '2026-12-10', 250000);
        $body = null;
        $this->app->instance(\App\Modules\Sms\Support\SmsGateway::class, new class($body) implements \App\Modules\Sms\Support\SmsGateway
        {
            public function __construct(private ?string &$body) {}

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                $this->body = $body;

                return ['ok' => false, 'provider_ref' => null, 'error' => 'gateway_failed'];
            }
        });
        $log = StatementLinks::send($this->business, $rahim, 250000, now('Asia/Dhaka'), 'manual', null, null);
        $this->assertFalse($log->wentOut());
        $this->assertSame(1, preg_match('~/h/([A-Za-z0-9]+)~', (string) $body, $m));
        $sms = SmsMessage::query()->sole();
        $this->assertSame([0, 50, 'failed', false], [PartyStatementLink::query()->count(), SmsWallet::balance($this->business), $sms->status, str_contains($sms->body, $m[1])]);
        $this->assertSame(404, $this->get('/h/'.$m[1])->status());
    }

    public function test_when_a_link_stops(): void
    {
        $rahim = $this->party('রহিম');
        $works = fn (string $code) => $this->get('/h/'.$code)->status();
        $new = fn () => StatementLinks::make($rahim->fresh(), null)[1];
        $gone = $this->get('/h/abcdefghijk')->assertNotFound()->assertSee('লিংকটি এখন আর চলে না')->getContent();

        // Its days are over; the job of the night takes it away.
        $code = $new();
        $this->assertSame(200, $works($code));
        $this->travel(8)->days();
        $this->assertSame($gone, $this->get('/h/'.$code)->assertNotFound()->getContent());
        $this->assertSame(1, StatementLinks::purge());
        $this->assertContains('statement-links-purge', array_map(fn ($e) => $e->description, Schedule::events()));

        // Stopped on the page of the party.
        $code = $new();
        $this->get(route('panel.parties.show', $rahim))->assertOk()->assertSee('হিসাবের লিংক')->assertSee('লিংক বন্ধ করুন');
        $this->post(route('panel.parties.statement_link_stop', $rahim))->assertSessionHas('success');
        $this->assertSame(404, $works($code));

        // Another number, no SMS any more, archived.
        $code = $new();
        $rahim->fresh()->forceFill(['mobile' => '+8801811000299'])->save();
        $this->assertSame(404, $works($code));
        $code = $new();
        $rahim->fresh()->forceFill(['sms_opt_out' => true])->save();
        $this->assertSame(404, $works($code));
        $rahim->fresh()->forceFill(['sms_opt_out' => false])->save();
        $this->assertSame(404, $works($code));
        $code = $new();
        $this->post(route('panel.parties.archive', $rahim))->assertSessionHas('success');
        $this->assertSame(404, $works($code));
        $this->post(route('panel.parties.restore', $rahim));
        $this->assertSame(404, $works($code));

        // A list of people taken back archives them all at once, past the model; who comes back later brings no old link along.
        $code = $new();
        \Illuminate\Support\Facades\DB::table('parties')->where('id', $rahim->id)->update(['status' => Party::ARCHIVED, 'archived_at' => now()]);
        $this->assertSame(404, $works($code));
        $this->post(route('panel.parties.restore', $rahim))->assertSessionHas('success');
        $this->assertSame(404, $works($code));

        // The owner's switch: off is off at once, and on again brings none back.
        $code = $new();
        $this->put(route('panel.parties.reminder_settings_update'), ['statement_channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertSame(404, $works($code));
        $this->put(route('panel.parties.reminder_settings_update'), ['statement_channel' => 'link'])->assertSessionHasNoErrors();
        $this->assertSame(404, $works($code));

        // A business that is stopped.
        $code = $new();
        $this->assertSame(200, $works($code));
        $this->business->fresh()->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(404, $works($code));
    }

    public function test_the_page_has_the_last_lines_and_the_right_sum(): void
    {
        config(['hisabdali.parties.statement_link.rows' => 2]);
        $rahim = $this->party('রহিম');
        $this->owe($rahim, '2026-01-05', 10000);
        $this->owe($rahim, '2026-12-10', 20000);
        $this->owe($rahim, '2026-12-11', 30000);
        $this->owe($rahim, '2026-12-12', 40000);
        $data = StatementLinks::open(StatementLinks::make($rahim, null)[1]);
        $this->assertSame([30000, 100000, [60000, 100000]], [$data['opening'], $data['net'], array_column($data['rows'], 'running')]);
    }

    public function test_whoever_may_not_see_a_person_learns_no_name_from_the_stop_button(): void
    {
        $this->business = $this->signInOwner('mosque')['business'];
        $this->channel('link');
        $giver = $this->party('গোপন দাতা');
        $giver->roles()->update(['role_key' => 'donor']);
        StatementLinks::make($giver, null);
        $this->signInStaff($this->business, 'viewer');
        \App\Models\Role::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'viewer')->firstOrFail()->syncPermissions(['core.business.profile.view', 'core.party.party.view', 'core.party.reminder.create']);
        $this->freshAccess();
        $this->get(route('panel.parties.show', $giver))->assertNotFound();
        $this->post(route('panel.parties.statement_link_stop', $giver))->assertNotFound();
        $this->assertSame(1, PartyStatementLink::withoutGlobalScope('business')->live()->count());
    }

    public function test_guessing_is_slowed_down(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get('/h/abcdefghijk')->assertNotFound();
        }
        $this->get('/h/abcdefghijk')->assertStatus(429);
        $this->get('/h/short')->assertNotFound();
    }

    /** Batch 51: at the end of a month many people of one phone company, who have one address, open their links in the same minute. */
    public function test_a_right_code_is_not_held_up_by_others_with_the_same_address(): void
    {
        $this->channel('link');
        [, $code] = \App\Modules\Parties\Support\StatementLinks::make($this->party('রহিম মিয়া'), null);
        for ($i = 0; $i < 60; $i++) {
            $this->get('/h/'.$code)->assertOk();
        }
        for ($i = 0; $i < 25; $i++) {
            $this->get('/h/abcdefghijk');
        }
        $this->get('/h/abcdefghijk')->assertStatus(429);
        $this->get('/h/'.$code)->assertOk()->assertSee('রহিম মিয়া');
        // From another address nobody is stopped.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])->get('/h/abcdefghijk')->assertNotFound();
    }

    public function test_the_settings_say_the_cost_and_who_may_stop_a_link(): void
    {
        $rahim = $this->party('রহিম');
        $this->get(route('panel.parties.reminder_settings'))->assertOk()->assertSee('লিংক চলে ৭ দিন');
        $this->assertLessThanOrEqual(3, SmsText::segments(StatementLinks::sample($this->business, 1250000, now('Asia/Dhaka'))));
        StatementLinks::make($rahim, null);
        $this->withSession(['locale' => 'en']);
        $code = StatementLinks::make($rahim, null)[1];
        foreach (['/h/'.$code, '/h/abcdefghijk', route('panel.parties.reminder_settings'), route('panel.parties.show', $rahim)] as $url) {
            $this->assertDoesNotMatchRegularExpression('/\b(statement_links|party_links|parties)\.[a-z_]+/', preg_replace('/(href|src|action|id|name|for|aria-[a-z]+)="[^"]*"/', '', $this->get($url)->getContent()), $url);
        }

        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.parties.statement_link_stop', $rahim))->assertForbidden();
        $this->signInOwner('farm');
        $this->post(route('panel.parties.statement_link_stop', $rahim))->assertNotFound();
        $this->assertSame(2, PartyStatementLink::withoutGlobalScope('business')->live()->count());
    }

    // ------------------------------------------------------------------ helpers

    /** What the company was given, by number: the codes are nowhere else. @return array<string, string> */
    private function codesOf(\Closure $do): array
    {
        $this->app->instance(SmsGateway::class, $box = new FakeSmsGateway);
        $do();
        $codes = [];

        foreach ($box->sent as ['to' => $to, 'body' => $body]) {
            $this->assertSame(1, preg_match('#/h/([A-Za-z0-9]{11}) #', $body, $m), $body);
            $codes[$to] = $m[1];
        }

        return $codes;
    }

    /** A page outside is closed also while the fee of HisabDali is not paid. */
    public function test_a_business_that_owes_its_fee_can_still_stop_a_link(): void
    {
        $party = $this->party('রহিম');
        StatementLinks::make($party, null);
        FeeSettings::fake(['enabled' => true]);
        (Subscriptions::for($this->business) ?? Subscriptions::createFor($this->business))->forceFill(['status' => 'limited', 'plan' => 'basic', 'trial_starts_on' => '2026-11-01', 'trial_ends_on' => '2026-11-30', 'grace_ends_on' => '2026-12-10'])->save();
        Subscriptions::flush();
        $this->assertTrue(Subscriptions::limited($this->business));

        $this->get(route('panel.parties.show', $party))->assertOk()->assertSee(route('panel.parties.statement_link_stop', $party));
        $this->post(route('panel.parties.statement_link_stop', $party))->assertSessionHas('success');
        $this->assertNull(StatementLinks::until($party));
        FeeSettings::fake(['enabled' => false]);
    }

    private function channel(string $channel): void
    {
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['monthly_statement' => ['enabled' => true, 'channel' => $channel]])])->save();
    }

    private function party(string $name, string $mobile = '+8801811000201'): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile, 'notes' => 'গোপন কথা']);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party->fresh();
    }

    private function owe(Party $party, string $day, int $paisa): void
    {
        Posting::post($this->business, $day, [['account' => '1100', 'debit' => $paisa, 'party_id' => (string) $party->getKey()], ['account' => '4090', 'credit' => $paisa]], ['type' => 'test', 'id' => uniqid()], memo: 'গোপন কথা');
    }
}
