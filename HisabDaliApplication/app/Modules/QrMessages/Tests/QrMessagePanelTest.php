<?php

namespace App\Modules\QrMessages\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageBlock;
use App\Modules\QrMessages\Models\QrMessageLine;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Modules\QrMessages\Support\QrMessageBlocks;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Support\Display;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M35.04 The business reads and answers, blocks and reports; what it can never see; HisabDali's side; what is deleted and when. Added by hand (batch 23). */
class QrMessagePanelTest extends TestCase
{
    use QrMessageTestSetup;
    use RefreshDatabase;

    /** Every place of the business a message can be seen in, as one text. */
    private function allThatTheBusinessSees(QrMessage $message): string
    {
        $this->asOwner();
        $sets = collect(ExportSets::business($this->business->refresh())['sets'])->whereIn('key', ['qr_messages', 'qr_message_lines']);
        $this->assertCount(2, $sets);
        $copy = $sets->map(fn (array $set) => json_encode([$set['columns'], $set['query']->get()->map(fn ($row) => array_intersect_key((array) $row, array_flip($set['columns'])))], JSON_UNESCAPED_UNICODE))->implode('');

        return $this->get(route('panel.qr_messages.index', ['status' => 'all']))->assertOk()->getContent()
            .$this->get(route('panel.qr_messages.show', $message->id))->assertOk()->getContent()
            .$copy.json_encode(AuditLog::query()->where('business_id', $this->business->id)->get()->toArray(), JSON_UNESCAPED_UNICODE)
            .json_encode(DB::table('notifications')->where('user_id', $this->owner->id)->get(), JSON_UNESCAPED_UNICODE).json_encode($message->refresh()->toArray());
    }

    public function test_the_list_with_new_ones_first_and_its_filters(): void
    {
        $this->asOwner()->get(route('panel.qr_messages.index'))->assertOk()->assertSee(__('qr_messages.panel.empty_off'));
        $shop = QrCodes::messages($this->codeFor($this->business, $this->business), true);
        [$first] = $this->sent();
        [$second] = $this->sent(['topic' => 'lost', 'body' => 'একটা ব্যাগ পেয়েছি'], code: $shop);
        $this->travel(1)->hours();
        QrMessages::answer($second, 'আসছি', (string) $this->owner->id);

        // The newer one was answered: the one nobody looked at stands first.
        $this->asOwner()->get(route('panel.qr_messages.index', ['status' => 'all']))->assertOk()->assertSeeInOrder([route('panel.qr_messages.show', $first->id), route('panel.qr_messages.show', $second->id)]);
        $this->get(route('panel.qr_messages.index'))->assertOk()->assertSee($first->id)->assertDontSee($second->id);
        $this->get(route('panel.qr_messages.index', ['status' => 'all', 'topic' => 'lost']))->assertOk()->assertSee($second->id)->assertDontSee($first->id);
        // A new sticker of the same vehicle is the same vehicle.
        $new = QrCodes::renew($this->code, (string) $this->owner->id);
        [$third] = $this->sent(['topic' => 'lights', 'body' => null], ip: '198.51.100.3', code: $new);
        $this->asOwner()->get(route('panel.qr_messages.index', ['status' => 'all', 'code' => $new->id]))->assertOk()->assertSee($first->id)->assertSee($third->id)->assertDontSee($second->id);
        $this->get(route('panel.qr_messages.index', ['status' => 'x', 'topic' => 'y', 'code' => 'z']))->assertOk();
        $this->get(route('panel.qr_messages.index').'?status[]=1&topic[]=2&code[]=3')->assertOk();

        $this->get(route('panel.qr_messages.show', $first->id))->assertOk()->assertSee(__('qr_messages.topics.complaint'))->assertSee(__('qr_messages.panel.hidden'))->assertSee(route('panel.assets.show', $this->code->subject_id));
        $this->assertSame(0, $first->refresh()->owner_unread);
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.qr_messages.index'));
    }

    public function test_the_business_never_learns_who_wrote(): void
    {
        $person = User::factory()->create(['name' => 'গোপন মানুষ', 'mobile' => '+8801799887766']);
        [$message, $link] = $this->sent([], $person, '203.0.113.44');
        $this->assertSame((string) $person->id, (string) $message->user_id);
        $this->post(route('qr.talk.send', $link), ['body' => 'আরেকটা কথা'])->assertSessionHasNoErrors();
        $this->asOwner()->post(route('panel.qr_messages.answer', $message->id), ['body' => 'দেখছি'])->assertSessionHasNoErrors();
        $this->post(route('panel.qr_messages.block', $message->id));
        $this->post(route('panel.qr_messages.report', $message->id), ['reason' => 'abuse']);
        $row = DB::table('qr_messages')->sole();

        $all = $this->allThatTheBusinessSees($message);
        foreach (['গোপন মানুষ', '99887766', (string) $person->id, '203.0.113.44', $row->network_hash, $row->token_hash, $link, 'user_id":"'.$person->id] as $secret) {
            $this->assertStringNotContainsString($secret, $all, $secret);
        }
        $this->assertStringContainsString('খুব জোরে চালাচ্ছিল', $all);

        // The person has it in the copy of their own data.
        $mine = collect(ExportSets::personal($person))->firstWhere('key', 'qr_messages');
        $this->assertSame(['খুব জোরে চালাচ্ছিল', 'আরেকটা কথা'], $mine['query']->get()->pluck('body')->all());
        $this->assertSame([], collect(ExportSets::personal($this->owner))->firstWhere('key', 'qr_messages')['query']->get()->all());
    }

    public function test_the_database_refuses_a_name_on_a_line_of_the_sender(): void
    {
        [$message] = $this->sent();
        $this->expectException(QueryException::class);
        (new QrMessageLine)->forceFill(['qr_message_id' => $message->id, 'business_id' => $this->business->id, 'line_no' => 9, 'side' => 'sender', 'written_by' => $this->owner->id, 'body' => 'x', 'created_at' => now()])->save();
    }

    public function test_a_talk_ends_and_opens_again(): void
    {
        [$message, $link] = $this->sent(['mobile' => '01712345678']);
        $this->asOwner()->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee('tel:+8801712345678', false)->assertSee('০১৭১২৩৪৫৬৭৮');
        $this->post(route('panel.qr_messages.close', $message->id))->assertSessionHas('success');
        $this->post(route('panel.qr_messages.answer', $message->id), ['body' => 'আর একটা কথা'])->assertSessionHas('error', __('qr_messages.errors.closed'));
        $this->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee(__('qr_messages.panel.reopen'))->assertDontSee(__('qr_messages.panel.send'));
        $this->stranger()->get(route('qr.talk', $link))->assertOk()->assertSee(__('qr_messages.public.talk.over'));
        $this->post(route('qr.talk.send', $link), ['body' => 'শুনুন'])->assertSessionHasErrors(['body' => __('qr_messages.errors.over')]);

        $this->asOwner()->post(route('panel.qr_messages.reopen', $message->id))->assertSessionHas('success');
        $this->stranger()->post(route('qr.talk.send', $link), ['body' => 'শুনুন'])->assertSessionHasNoErrors();
        $this->assertSame(['core.qr.message.closed', 'core.qr.message.reopened'], AuditLog::query()->where('event', 'like', 'core.qr.message.%')->orderBy('id')->pluck('event')->sort()->values()->all());
    }

    public function test_a_blocked_sender_is_kept_away_and_two_messages_of_one_person_are_not_tied_together(): void
    {
        $shop = QrCodes::messages($this->codeFor($this->business, $this->business), true);
        $person = User::factory()->create();
        [$a, $linkA] = $this->sent([], $person);
        [$b, $linkB] = $this->sent(['topic' => 'message'], $person, '198.51.100.5', $shop);
        $this->asOwner()->post(route('panel.qr_messages.block', $a->id))->assertSessionHas('success', __('qr_messages.done.blocked'));
        $this->assertSame('closed', $a->refresh()->state);

        // From no code of this business, nor from the other link, wherever they are.
        $this->stranger($person, '198.51.100.77')->send(['topic' => 'message'], $shop)->assertSessionHasErrors(['body' => __('qr_messages.errors.not_now')]);
        $this->post(route('qr.talk.send', $linkB), ['body' => 'শুনুন'])->assertSessionHasErrors(['body' => __('qr_messages.errors.over')]);
        // The other message does not tell that it is the same person.
        $this->assertFalse(QrMessageBlocks::has($b));
        $this->asOwner()->get(route('panel.qr_messages.show', $b->id))->assertOk()->assertDontSee(__('qr_messages.panel.blocked_text'))->assertSee(__('qr_messages.panel.block'));
        // The words are the same for one with and one without an account.
        [$c, $linkC] = $this->sent(['topic' => 'message'], null, '198.51.100.30', $shop);
        $this->asOwner()->post(route('panel.qr_messages.block', $c->id))->assertSessionHas('success', __('qr_messages.done.blocked'));

        // Another business still hears them.
        $other = $this->signInOwner();
        $this->switchOn($other['business']);
        $theirs = QrCodes::messages($this->codeFor($other['business'], $other['business']), true);
        $this->sent(['topic' => 'message'], $person, '198.51.100.77', $theirs);

        // Without an account only the network of that day is known.
        $this->stranger(null, '198.51.100.30')->send(['topic' => 'message'], $shop)->assertSessionHasErrors(['body' => __('qr_messages.errors.not_now')]);
        $this->stranger()->get(route('qr.talk', $linkC))->assertOk()->assertSee(__('qr_messages.public.talk.over'));
        $this->travel(1)->days();
        $this->sent(['topic' => 'message'], null, '198.51.100.30', $shop);

        $this->asOwner()->post(route('panel.qr_messages.reopen', $a->id))->assertSessionHas('error', __('qr_messages.errors.blocked'));
        $this->post(route('panel.qr_messages.unblock', $a->id))->assertSessionHas('success');
        $this->assertTrue($a->refresh()->isOpen());
        $this->stranger($person)->post(route('qr.talk.send', $linkA), ['body' => 'ধন্যবাদ'])->assertSessionHasNoErrors();
    }

    public function test_other_businesses_and_roles(): void
    {
        [$message] = $this->sent();
        $entry = $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertDontSee(__('qr_messages.panel.send'));
        $this->post(route('panel.qr_messages.answer', $message->id), ['body' => 'দেখছি'])->assertForbidden();
        $this->post(route('panel.qr_messages.block', $message->id))->assertForbidden();
        $this->put(route('panel.qr_messages.code', $this->code), ['messages' => 'off'])->assertForbidden();
        $this->signInStaff($this->business, 'manager');
        $this->post(route('panel.qr_messages.answer', $message->id), ['body' => 'দেখছি'])->assertSessionHasNoErrors()->assertRedirect();

        $other = $this->signInOwner();
        $this->switchOn($other['business']);
        $this->get(route('panel.qr_messages.index', ['status' => 'all']))->assertOk()->assertDontSee($message->id);
        $this->get(route('panel.qr_messages.show', $message->id))->assertNotFound();
        foreach (['answer' => ['body' => 'দেখছি'], 'close' => [], 'reopen' => [], 'block' => [], 'unblock' => [], 'report' => ['reason' => 'abuse']] as $do => $data) {
            $this->post(route('panel.qr_messages.'.$do, $message->id), $data)->assertNotFound();
        }
        $this->put(route('panel.qr_messages.code', $this->code), ['messages' => 'off'])->assertNotFound();
        $this->switchOn($other['business'], false);
        $this->get(route('panel.qr_messages.index'))->assertRedirect(route('panel.home'));
        $this->assertNotNull($entry->id);
    }

    // ------------------------------------------------------------ HisabDali

    public function test_hisabdali_reads_only_what_was_reported_and_stops_the_sender(): void
    {
        $person = User::factory()->create(['name' => 'গোপন মানুষ']);
        [$message, $link] = $this->sent(['photo' => UploadedFile::fake()->image('a.jpg', 300, 200)], $person);
        [$quiet] = $this->sent(['body' => 'সব ঠিক আছে'], null, '198.51.100.8');
        $admin = $this->signInAdmin();
        $this->get(route('admin.qr_messages.show', $message->id))->assertNotFound();
        $this->get(route('admin.qr_messages.index'))->assertOk()->assertSee(__('qr_messages.admin.empty'));

        $this->asOwner()->post(route('panel.qr_messages.report', $message->id), ['reason' => 'other'])->assertSessionHasErrors('note');
        $this->post(route('panel.qr_messages.report', $message->id), ['reason' => 'threat', 'note' => 'ভয় দেখাচ্ছে'])->assertSessionHas('success');
        $this->post(route('panel.qr_messages.report', $message->id), ['reason' => 'threat'])->assertSessionHas('error', __('qr_messages.errors.reported'));
        $this->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee(__('qr_messages.panel.report_waits'));
        $this->assertSame(1, $this->heard($admin, 'chat.for_support'));
        $report = QrMessageReport::query()->sole();

        $this->asAdmin($admin)->get(route('admin.qr_messages.index'))->assertOk()->assertSee($message->number)->assertDontSee($quiet->number);
        $this->get(route('admin.qr_messages.show', $message->id))->assertOk()->assertSee('ভয় দেখাচ্ছে')->assertSee('গোপন মানুষ')->assertSee('খুব জোরে চালাচ্ছিল');
        $this->get(route('admin.qr_messages.photo', [$message->id, $message->lines()->sole()->id]))->assertOk();
        $this->get(route('admin.qr_messages.show', $quiet->id))->assertNotFound();
        $read = AuditLog::query()->where('event', 'platform.qr_message.read')->sole();
        $this->assertNull($read->business_id);

        $this->post(route('admin.qr_messages.close', [$message->id, $report->id]), ['result' => 'stopped'])->assertSessionHasErrors('answer');
        $this->post(route('admin.qr_messages.close', [$quiet->id, $report->id]), ['result' => 'stopped', 'answer' => 'বন্ধ করা হলো'])->assertNotFound();
        $this->post(route('admin.qr_messages.close', [$message->id, $report->id]), ['result' => 'stopped', 'answer' => 'বন্ধ করা হলো'])->assertSessionHas('success');
        $this->post(route('admin.qr_messages.close', [$message->id, $report->id]), ['result' => 'nothing', 'answer' => 'আবার'])->assertSessionHas('error', __('qr_messages.errors.report_closed'));
        $this->assertSame(['closed', null], [$message->refresh()->state, $message->closed_by]);

        // To nobody any more, not even another business.
        $other = $this->signInOwner();
        $this->switchOn($other['business']);
        $theirs = QrCodes::messages($this->codeFor($other['business'], $other['business']), true);
        $this->stranger($person)->send(['topic' => 'message'], $theirs)->assertSessionHasErrors(['body' => __('qr_messages.errors.not_now')]);
        $this->asOwner()->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee('বন্ধ করা হলো')->assertDontSee('গোপন মানুষ')->assertDontSee(__('qr_messages.panel.closed_self', ['date' => '']));
        $this->post(route('panel.qr_messages.reopen', $message->id))->assertSessionHas('error', __('qr_messages.errors.stopped'));

        $this->asAdmin($admin)->get(route('admin.qr_messages.index', ['status' => 'closed']))->assertOk()->assertSee($message->number);
        $this->get(route('admin.qr_messages.index', ['status' => 'stopped']))->assertOk()->assertSee('গোপন মানুষ');
        $this->post(route('admin.qr_messages.let_again', QrMessageBlock::query()->sole()->id))->assertSessionHas('success');
        $this->sent(['topic' => 'message'], $person, code: $theirs);
        $this->assertStringNotContainsString((string) $link, json_encode(AuditLog::query()->get()));
    }

    public function test_admin_rights_and_the_limits(): void
    {
        $this->signInAdmin(['verification']);
        $this->get(route('admin.qr_messages.index'))->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.qr_messages.index'))->assertOk();
        $this->get(route('admin.qr_codes.index'))->assertOk()->assertSee(route('admin.qr_messages.index'));
        $this->put(route('admin.qr_messages.settings.save'), [])->assertForbidden();
        $this->signInAdmin();
        QrMessageSettings::fake(null);
        $this->get(route('admin.qr_messages.settings'))->assertOk()->assertSee(__('qr_messages.settings.fields.per_network'));
        $good = ['enabled' => '1', 'per_code' => '৪০', 'per_network' => '25', 'per_account' => '৮', 'per_talk' => '3', 'close_days' => '৬০', 'keep_months' => '6'];
        $this->put(route('admin.qr_messages.settings.save'), ['keep_months' => '0'] + $good)->assertSessionHasErrors('keep_months');
        $this->put(route('admin.qr_messages.settings.save'), $good)->assertSessionHasNoErrors();
        QrMessageSettings::fake(null);
        $this->assertSame([40, 60, true], [QrMessageSettings::get('per_code'), QrMessageSettings::get('close_days'), QrMessageSettings::get('enabled')]);
        $this->stranger()->get(route('qr.write', $this->code->token))->assertOk()->assertSee('৬ মাস');
    }

    public function test_the_panel_and_the_admin_in_english(): void
    {
        [$message] = $this->sent(['mobile' => '01712345678', 'body' => 'too fast, see www.example.com']);
        $this->asOwner()->post(route('panel.qr_messages.report', $message->id), ['reason' => 'spam']);
        $pages = fn (array $urls) => collect($urls)->each(function (string $url) {
            $html = (string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/>\s*qr_messages\.|qr_messages\.(panel|admin|switch|settings|fields|topics)\./', $html, $url);
        });
        $pages([route('panel.qr_messages.index'), route('panel.qr_messages.show', $message->id), route('panel.qr_codes.show', $this->code), route('panel.qr_codes.usual')]);
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);
        $pages([route('admin.qr_messages.index'), route('admin.qr_messages.index', ['status' => 'stopped']), route('admin.qr_messages.show', $message->id), route('admin.qr_messages.settings')]);
    }

    // ------------------------------------------------------------- the end

    public function test_silence_closes_and_a_year_later_everything_goes(): void
    {
        [$old] = $this->sent(['photo' => UploadedFile::fake()->image('a.jpg', 300, 200)]);
        [$kept, $link] = $this->sent();
        $this->asOwner()->post(route('panel.qr_messages.report', $kept->id), ['reason' => 'abuse']);
        $this->post(route('panel.qr_messages.block', $old->id));
        $this->assertSame(0, QrMessages::run());
        $this->assertNotNull($old->refresh()->network_hash);

        $this->travel(1)->days();
        QrMessages::run();
        $this->assertSame([null, null], [$old->refresh()->network_hash, QrMessageBlock::query()->sole()->network_hash]);
        $this->travel(88)->days();
        QrMessages::run();
        $this->assertSame(['open', null], [$kept->refresh()->state, $kept->closed_by]);
        $this->travel(3)->days();
        QrMessages::run();
        $this->assertSame('closed', $kept->refresh()->state);
        $this->asOwner()->get(route('panel.qr_messages.show', $kept->id))->assertOk()->assertSee(__('qr_messages.panel.closed_self', ['date' => Display::date(now('Asia/Dhaka'))]));

        // A year after its end; the one HisabDali still has to look at stays.
        $this->travel(12)->months();
        $this->travel(1)->days();
        $this->assertSame(1, QrMessages::run());
        $this->assertSame([1, 0, 0], [QrMessage::withoutGlobalScope('business')->count(), $this->files(), QrMessageBlock::query()->count()]);
        $this->stranger()->get(route('qr.talk', $link))->assertOk();
        QrMessageReport::withoutGlobalScope('business')->update(['state' => 'closed', 'result' => 'nothing', 'closed_at' => now()]);
        $this->assertSame(1, QrMessages::run());
        $this->get(route('qr.talk', $link))->assertNotFound();
        $this->assertSame(0, QrMessageLine::withoutGlobalScope('business')->count());
    }

    public function test_a_deleted_account_leaves_words_without_a_person(): void
    {
        $person = User::factory()->create();
        [$message, $link] = $this->sent(['mobile' => '01712345678', 'photo' => UploadedFile::fake()->image('a.jpg', 300, 200)], $person);
        $this->asOwner()->post(route('panel.qr_messages.block', $message->id));
        $request = AccountDeletion::request($person, 'web', null);
        $this->travel(40)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([null, null, null, null], [$message->refresh()->user_id, $message->mobile, $message->mobile_last4, $message->network_hash]);
        $this->assertSame(['খুব জোরে চালাচ্ছিল', null, 0], [$message->lines()->sole()->body, $message->lines()->sole()->photo_path, $this->files()]);
        $this->assertNull(QrMessageBlock::query()->sole()->user_id);
        $this->asOwner()->get(route('panel.qr_messages.show', $message->id))->assertOk();
        $this->stranger()->get(route('qr.talk', $link))->assertOk();
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        [$message] = $this->sent();
        QrMessages::block($message, (string) $this->owner->id);
        foreach (['2026_12_28_108100_create_qr_messages_tables', '2026_12_28_108000_add_messages_to_qr_codes'] as $file) {
            (require app_path('Modules/QrMessages/Database/Migrations/'.$file.'.php'))->down();
        }
        foreach (['2026_12_28_108000_add_messages_to_qr_codes', '2026_12_28_108100_create_qr_messages_tables'] as $file) {
            (require app_path('Modules/QrMessages/Database/Migrations/'.$file.'.php'))->up();
        }
        $this->assertSame([0, false], [DB::table('qr_messages')->count(), $this->code->refresh()->messages]);
    }
}
