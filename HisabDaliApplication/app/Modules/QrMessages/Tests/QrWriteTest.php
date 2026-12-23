<?php

namespace App\Modules\QrMessages\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrShowSetting;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrFields;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageLine;
use App\Modules\QrMessages\Support\QrMessagePhotos;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use App\Modules\Sellers\Models\ModerationRule;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M35.04 Somebody scans a sticker and writes: the switch, the form, what is kept and what is not, limits, the private link. Added by hand (batch 23). */
class QrWriteTest extends TestCase
{
    use QrMessageTestSetup;
    use RefreshDatabase;

    // ----------------------------------------------------------- the switch

    public function test_messages_are_off_until_the_owner_switches_them_on(): void
    {
        $shop = $this->codeFor($this->business, $this->business);
        $this->assertNull($shop->messages);
        $this->stranger()->get($shop->url())->assertOk()->assertDontSee(__('qr_messages.public.button'));
        $this->get(route('qr.write', $shop->token))->assertRedirect(route('qr.show', $shop->token));
        $this->send(['topic' => 'message'], $shop)->assertRedirect(route('qr.write', $shop->token))->assertSessionHasErrors('body');
        $this->assertSame(0, QrMessage::withoutGlobalScope('business')->count());

        // For every code of the kind.
        $this->asOwner()->get(route('panel.qr_codes.usual'))->assertOk()->assertSee(__('qr_messages.switch.usual_title'));
        $this->put(route('panel.qr_messages.usual', 'business'), ['messages' => '1'])->assertRedirect(route('panel.qr_codes.usual').'#messages');
        $this->assertTrue(QrMessageSwitch::usual((string) $this->business->id, 'business'));
        $this->assertFalse(QrMessageSwitch::usual((string) $this->business->id, 'asset'));
        // What the pages show is as it was.
        $this->assertSame(QrFields::starts('business'), QrFields::usual((string) $this->business->id, 'business'));
        $this->stranger()->get($shop->url())->assertOk()->assertSee(__('qr_messages.public.button'))->assertSee(route('qr.write', $shop->token));

        // One code against the rule, and back to it.
        $this->asOwner()->put(route('panel.qr_messages.code', $shop), ['messages' => 'off'])->assertRedirect(route('panel.qr_codes.show', $shop));
        $this->assertFalse(QrMessageSwitch::on($shop->refresh()));
        $this->assertTrue(AuditLog::query()->where('event', 'core.qr.code.updated')->where('subject_id', $shop->id)->exists());
        $this->put(route('panel.qr_messages.code', $shop), ['messages' => 'usual'])->assertRedirect();
        $this->assertTrue(QrMessageSwitch::on($shop->refresh()));
        $this->put(route('panel.qr_messages.code', $shop), ['messages' => 'maybe'])->assertSessionHasErrors('messages');
        $this->get(route('panel.qr_codes.show', $shop))->assertOk()->assertSee(__('qr_messages.switch.title'))->assertSee(__('qr_messages.switch.usual', ['state' => __('qr_messages.switch.on')]));

        // HisabDali's own switch is over all of it.
        QrMessageSettings::fake(['enabled' => false]);
        $this->stranger()->get($shop->url())->assertOk()->assertDontSee(__('qr_messages.public.button'));
        $this->asOwner()->get(route('panel.qr_codes.show', $shop))->assertOk()->assertDontSee(__('qr_messages.switch.title'));
    }

    public function test_codes_from_before_are_off_and_can_follow_the_rule_together(): void
    {
        $old = QrCodes::messages($this->codeFor($this->business, $this->makeAsset($this->business, 'পুরনো ভ্যান', 'vehicle')), false);
        $this->asOwner()->put(route('panel.qr_messages.usual', 'asset'), ['messages' => '1'])->assertRedirect();
        $this->assertFalse(QrMessageSwitch::on($old->refresh()));
        $this->put(route('panel.qr_messages.usual', 'asset'), ['messages' => '1', 'all' => '1'])->assertRedirect();
        $this->assertNull($old->refresh()->messages);
        $this->assertTrue(QrMessageSwitch::on($old));

        // A new sticker keeps the switch; a lot has none.
        QrCodes::messages($old, true);
        $this->assertTrue(QrCodes::renew($old, (string) $this->owner->id)->messages);
        $this->assertNotContains('lot', QrMessageSwitch::KINDS);
        $this->put('/panel/qr_messages/usual/lot', ['messages' => '1'])->assertNotFound();
        $this->assertSame(1, QrShowSetting::query()->count());

        // The migration with rows in place, both ways.
        $file = require app_path('Modules/QrMessages/Database/Migrations/2026_12_28_108000_add_messages_to_qr_codes.php');
        $file->down();
        $file->up();
        $this->assertSame(0, QrCode::withoutGlobalScope('business')->where(fn ($q) => $q->whereNull('messages')->orWhere('messages', true))->count());
    }

    // ------------------------------------------------------------- the form

    public function test_a_stranger_writes_and_stays_unknown(): void
    {
        $page = $this->stranger()->get(route('qr.write', $this->code->token))->assertOk()->assertSee('মাল টানার পিকআপ')->assertSee(__('qr_messages.topics.road'))
            ->assertSee(__('qr_messages.public.privacy.owner'))->assertDontSee(__('qr_messages.public.privacy.signed_in'))
            ->assertDontSee('<script', false)->assertDontSee('<img', false)->assertDontSee($this->owner->localMobile())->assertDontSee(Display::digits($this->owner->localMobile()));
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $page->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString("default-src 'none'", (string) $page->headers->get('Content-Security-Policy'));
        $audits = AuditLog::query()->count();

        [$message, $link] = $this->sent(['mobile' => '০১৭১২-৩৪৫৬৭৮', 'happened_on' => now('Asia/Dhaka')->subDays(2)->toDateString()]);
        $this->assertSame(['complaint', 'asset', (string) $this->code->subject_id, 'open', 1, 1, null], [$message->topic, $message->kind, (string) $message->subject_id, $message->state, $message->last_no, $message->owner_unread, $message->user_id]);
        $this->assertMatchesRegularExpression('/^QM-\d\d-000001$/', $message->number);
        $this->assertSame(['+8801712345678', '5678'], [$message->mobile, $message->mobile_last4]);
        $this->assertSame(now('Asia/Dhaka')->subDays(2)->toDateString(), $message->happened_on->toDateString());

        // Neither the link, the address nor the number stand anywhere as they are.
        $rows = json_encode([DB::table('qr_messages')->get(), DB::table('qr_message_lines')->get(), DB::table('notifications')->get()], JSON_UNESCAPED_UNICODE);
        foreach ([$link, '203.0.113.7', '01712345678'] as $secret) {
            $this->assertStringNotContainsString($secret, $rows);
        }
        // Nothing in any audit log: it keeps who and from where.
        $this->assertSame($audits, AuditLog::query()->count());

        // The owner hears of it, without the words.
        $this->assertSame(1, $this->heard($this->owner));
        $notice = DB::table('notifications')->where('type', 'qr.message')->where('channel', 'in_app')->sole();
        $this->assertSame(__('qr_messages.notice.complaint.title'), $notice->title);
        $this->assertStringContainsString('মাল টানার পিকআপ', $notice->body);
        $this->assertStringNotContainsString('জোরে', $notice->title.$notice->body.$notice->payload);
        $this->assertSame('/panel/qr_messages/'.$message->id, $notice->url);
    }

    public function test_the_link_is_said_once_and_shows_no_more_than_the_code(): void
    {
        [$message, $link] = $this->sent(['mobile' => '01712345678']);
        $first = $this->get(route('qr.talk', $link))->assertOk()->assertSee(__('qr_messages.public.talk.keep'))->assertSee('value="'.route('qr.talk', $link).'"', false)
            ->assertSee('খুব জোরে চালাচ্ছিল')->assertSee($message->number)->assertSee('৫৬৭৮')->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('<script', false);
        $this->assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));
        $this->get(route('qr.talk', $link))->assertOk()->assertDontSee(__('qr_messages.public.talk.keep'))
            ->assertDontSee($this->business->name)->assertDontSee($this->owner->name)->assertDontSee(Display::digits($this->owner->localMobile()))->assertDontSee((string) $this->business->id);
        $this->get(route('qr.talk', QrMessages::newLink()))->assertNotFound()->assertSee(__('qr_messages.public.gone.title'));
        $this->post(route('qr.talk.send', QrMessages::newLink()), ['body' => 'হ্যালো'])->assertNotFound();
        $this->get('/q/m/short')->assertNotFound();
    }

    public function test_the_same_press_twice_is_one_message_and_new_words_are_another(): void
    {
        [$message, $link] = $this->sent();
        $this->send(['link' => $link])->assertRedirect(route('qr.talk', $link));
        $this->assertSame([1, 1], [QrMessage::withoutGlobalScope('business')->count(), QrMessageLine::withoutGlobalScope('business')->count()]);

        // The browser's "back", then other words: nothing is lost, and it gets a link of its own.
        $this->send(['link' => $link, 'body' => 'আরেকটা কথা বলার ছিল'])->assertRedirect();
        $other = QrMessage::withoutGlobalScope('business')->where('id', '!=', $message->id)->sole();
        $this->assertNotSame($message->token_hash, $other->token_hash);
        $this->assertSame('আরেকটা কথা বলার ছিল', $other->lines()->sole()->body);
        $this->assertSame($message->id, QrMessages::byLink($link)->id);
    }

    public function test_what_a_vehicle_needs_is_one_press(): void
    {
        [$road] = $this->sent(['topic' => 'road', 'body' => '']);
        $this->assertSame([null, null], [$road->lines()->sole()->body, $road->happened_on]);
        $this->assertDatabaseHas('notifications', ['type' => 'qr.message', 'title' => __('qr_messages.notice.road.title')]);
        // Not a complaint: the day is not kept. A complaint without a day is about today.
        [$lost] = $this->sent(['topic' => 'lost', 'body' => 'একটা মানিব্যাগ পেয়েছি', 'happened_on' => now('Asia/Dhaka')->toDateString()]);
        $this->assertNull($lost->happened_on);
        [$today] = $this->sent();
        $this->assertSame(now('Asia/Dhaka')->toDateString(), $today->happened_on->toDateString());

        // A shop blocks no road.
        $shop = QrCodes::messages($this->codeFor($this->business, $this->business), true);
        $this->stranger()->get(route('qr.write', $shop->token))->assertOk()->assertDontSee(__('qr_messages.topics.road'))->assertDontSee('type="date"', false)->assertSee(__('qr_messages.topics.lost'));
        $this->send(['topic' => 'road'], $shop)->assertSessionHasErrors('topic');
        [$plain] = $this->sent(['happened_on' => now('Asia/Dhaka')->toDateString()], code: $shop);
        $this->assertSame(['business', null], [$plain->kind, $plain->happened_on]);
    }

    public function test_what_is_refused(): void
    {
        $this->stranger();
        foreach ([
            'body' => ['body' => 'চোর'], 'topic' => ['topic' => null], 'mobile' => ['mobile' => '12345'], 'link' => ['link' => 'short'], 'website' => ['website' => 'http://spam.example'],
            'happened_on' => ['happened_on' => now('Asia/Dhaka')->addDay()->toDateString()], 'photo' => ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
        ] as $field => $bad) {
            $this->travel(2)->minutes();
            $this->send($bad)->assertRedirect(route('qr.write', $this->code->token))->assertSessionHasErrors($field);
        }
        $this->send(['body' => ''])->assertSessionHasErrors(['body' => __('qr_messages.errors.empty')]);
        $this->send(['body' => str_repeat('ক', 501)])->assertSessionHasErrors('body');
        $this->travel(2)->minutes();
        $this->send(['happened_on' => now('Asia/Dhaka')->subDays(31)->toDateString()])->assertSessionHasErrors('happened_on');
        // A file that only says it is a picture.
        $this->send(['photo' => UploadedFile::fake()->createWithContent('x.jpg', "\xFF\xD8\xFF\xE0 no picture")])->assertSessionHasErrors('photo');
        $this->post(route('qr.write.send', 'aaaabbbbccccdddd'), ['topic' => 'message'])->assertNotFound()->assertSee(__('qr_codes.public.plain.unknown.title'));
        $this->get(route('qr.write', 'aaaabbbbccccdddd'))->assertNotFound();
        $this->assertSame([0, 0], [QrMessage::withoutGlobalScope('business')->count(), $this->files()]);

        QrCodes::off($this->code);
        $this->get(route('qr.write', $this->code->token))->assertStatus(410)->assertDontSee('মাল টানার পিকআপ');
        $this->send()->assertSessionHasErrors(['body' => __('qr_messages.errors.off')]);
    }

    public function test_the_picture_is_drawn_again_and_only_for_the_owner(): void
    {
        $file = UploadedFile::fake()->image('IMG_গোপন.jpg', 900, 600);
        file_put_contents($file->getRealPath(), substr_replace((string) file_get_contents($file->getRealPath()), "\xFF\xE1\x00\x16Exif\0\0GPS-23.8103-90.4", 2, 0));
        [$message, $link] = $this->sent(['photo' => $file]);
        $line = $message->lines()->sole();
        $this->assertSame(1, $this->files());
        $this->assertStringNotContainsString('GPS', (string) QrMessagePhotos::disk()->get($line->photo_path));
        $this->get(route('qr.talk', $link))->assertOk()->assertSee(__('qr_messages.public.talk.photo'))->assertDontSee('<img', false)->assertDontSee($line->photo_path);

        $this->asOwner()->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee(route('panel.qr_messages.photo', [$message->id, $line->id]));
        $this->get(route('panel.qr_messages.photo', [$message->id, $line->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('panel.qr_messages.photo', [$message->id, $message->id]))->assertNotFound();
        $this->stranger()->get(route('panel.qr_messages.photo', [$message->id, $line->id]))->assertRedirect(route('login'));
    }

    // --------------------------------------------------------------- limits

    public function test_a_flood_is_stopped_for_the_code_the_network_and_the_account(): void
    {
        QrMessageSettings::fake(['per_code' => 3, 'per_network' => 2, 'per_account' => 1]);
        $this->sent();
        $this->sent();
        $this->stranger()->send()->assertSessionHasErrors(['body' => __('qr_messages.errors.many_network')]);
        // The same house has a whole /64 of new addresses.
        $this->sent(ip: '2001:db8:1:2::1');
        $this->stranger(ip: '198.51.100.9')->send()->assertSessionHasErrors(['body' => __('qr_messages.errors.many_code')]);

        $shop = QrCodes::messages($this->codeFor($this->business, $this->business), true);
        $person = User::factory()->create();
        $this->sent(['topic' => 'message'], $person, '198.51.100.20', $shop);
        $this->stranger($person, '198.51.100.21')->send(['topic' => 'message'], $shop)->assertSessionHasErrors(['body' => __('qr_messages.errors.many_account')]);

        $this->travel(25)->hours();
        $this->sent();
        $hashes = QrMessage::withoutGlobalScope('business')->whereNull('user_id')->where('created_at', '<', now()->subDay())->orderBy('number')->pluck('network_hash');
        $this->assertSame($hashes[0], $hashes[1]);
        // Another day, another salt: two days cannot be put together.
        $this->assertNotSame($hashes[0], QrMessage::withoutGlobalScope('business')->orderByDesc('number')->value('network_hash'));
    }

    public function test_the_web_server_stops_hammering(): void
    {
        $this->stranger();
        for ($i = 0; $i < 10; $i++) {
            $this->send(['topic' => null])->assertSessionHasErrors('topic');
        }
        $this->send()->assertTooManyRequests();
    }

    // ------------------------------------------------------------- the talk

    public function test_the_two_write_without_knowing_each_other(): void
    {
        [$message, $link] = $this->sent();
        $this->asOwner()->post(route('panel.qr_messages.answer', $message->id), ['body' => 'ধন্যবাদ, চালককে বলেছি'])->assertSessionHasNoErrors()->assertRedirect(route('panel.qr_messages.show', $message->id));
        $this->post(route('panel.qr_messages.answer', $message->id), ['body' => 'ধন্যবাদ, চালককে বলেছি']);
        $this->assertSame([2, 1, 0], [$message->refresh()->last_no, $message->sender_unread, $message->owner_unread]);

        $this->stranger()->get(route('qr.talk', $link))->assertOk()->assertSee('ধন্যবাদ, চালককে বলেছি')->assertSee(__('qr_messages.sides.owner'))->assertDontSee($this->owner->name);
        $this->assertSame(0, $message->refresh()->sender_unread);
        $this->post(route('qr.talk.send', $link), ['body' => 'ঠিক আছে'])->assertSessionHasNoErrors()->assertRedirect(route('qr.talk', $link));
        $this->post(route('qr.talk.send', $link), ['body' => 'ঠিক আছে']);
        $this->assertSame([3, 1], [$message->refresh()->last_no, $message->owner_unread]);
        // One notice for the message and one for what is new since the owner looked.
        $this->assertSame(2, $this->heard($this->owner));
        $this->post(route('qr.talk.send', $link), ['body' => ''])->assertRedirect(route('qr.talk', $link))->assertSessionHasErrors(['body' => __('qr_messages.errors.empty')]);
        $this->post(route('qr.talk.send', $link), ['photo' => UploadedFile::fake()->image('b.png', 300, 200)])->assertSessionHasNoErrors();
        $this->assertSame([4, 2, 1], [$message->refresh()->last_no, $this->heard($this->owner), $this->files()]);
    }

    public function test_a_sender_waits_for_an_answer_after_some_lines(): void
    {
        QrMessageSettings::fake(['per_talk' => 2]);
        [$message, $link] = $this->sent();
        $this->post(route('qr.talk.send', $link), ['body' => 'আরেকটা কথা'])->assertSessionHasNoErrors();
        $this->post(route('qr.talk.send', $link), ['body' => 'শুনছেন?'])->assertSessionHasErrors(['body' => __('qr_messages.errors.wait', ['count' => '২'])]);
        QrMessages::answer($message, 'শুনছি', (string) $this->owner->id);
        $this->post(route('qr.talk.send', $link), ['body' => 'শুনছেন?'])->assertSessionHasNoErrors();

        // The owner's switch stops new ones only; without the module there is nobody to read it.
        QrCodes::messages($this->code, false);
        $this->get(route('qr.talk', $link))->assertOk()->assertSee(__('qr_messages.public.talk.write'));
        $this->switchOn($this->business, false);
        $this->get(route('qr.talk', $link))->assertOk()->assertDontSee(__('qr_messages.public.talk.write'))->assertSee('শুনছি');
        $this->post(route('qr.talk.send', $link), ['body' => 'কেউ আছেন?'])->assertSessionHasErrors(['body' => __('qr_messages.errors.off')]);
    }

    public function test_risky_words_go_with_a_warning(): void
    {
        [$message, $link] = $this->sent(['topic' => 'lost', 'body' => 'মোবাইল পেয়েছি, আগে বিকাশ করুন ০১৭১২৩৪৫৬৭৮ বা দেখুন http://bad.example/x']);
        $this->assertEqualsCanonicalizing(['advance', 'link', 'number'], $message->lines()->sole()->warnings);
        $this->asOwner()->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee(__('qr_messages.warn.advance'))->assertSee(__('qr_messages.warn.link'))->assertDontSee('href="http://bad.example', false);
        QrMessages::answer($message, 'আপনার OTP কোডটা দিন', (string) $this->owner->id);
        $this->stranger()->get(route('qr.talk', $link))->assertOk()->assertSee(__('qr_messages.warn.code'));
        // The words of a complaint are not refused, whatever the shop's list of banned goods says.
        ModerationRule::create(['title_bn' => 'মদ', 'title_en' => 'Alcohol', 'match_type' => 'words', 'terms' => 'মদ', 'action' => 'block', 'reason_bn' => 'বিক্রি করা যায় না।', 'reason_en' => 'Cannot be sold.', 'is_active' => true]);
        $this->sent(['body' => 'চালক মদ খেয়ে গাড়ি চালাচ্ছিল']);
    }

    public function test_every_page_is_there_in_english(): void
    {
        [$message, $link] = $this->sent(['mobile' => '01712345678']);
        QrMessages::answer($message, 'Thank you, I paid in advance', (string) $this->owner->id);
        $person = User::factory()->create();
        foreach ([route('qr.show', $this->code->token), route('qr.write', $this->code->token), route('qr.talk', $link), route('qr.talk', QrMessages::newLink())] as $url) {
            $html = (string) $this->stranger($person)->withSession(['locale' => 'en', 'qr_message_new' => true])->get($url)->getContent();
            $this->assertStringNotContainsString('qr_messages.', str_replace(route('qr.talk', $link), '', $html), $url);
            $this->assertDoesNotMatchRegularExpression('/\p{Bengali}/u', str_replace(['মাল টানার পিকআপ', 'খুব জোরে চালাচ্ছিল', 'বাংলা', 'পরীক্ষার দোকান', 'সাভার'], '', $html), $url);
        }
        $this->stranger($person)->withSession(['locale' => 'en'])->get(route('qr.write', $this->code->token))->assertSee(__('qr_messages.public.privacy.signed_in', [], 'en'));
    }

    public function test_both_languages_have_the_same_words(): void
    {
        [$bn, $en] = array_map(fn (string $l) => Arr::dot(require app_path("Modules/QrMessages/lang/$l/qr_messages.php")), ['bn', 'en']);
        $this->assertSame(array_keys($bn), array_keys($en));
        foreach ($bn as $key => $text) {
            preg_match_all('/:[a-z]+/', $text, $a);
            preg_match_all('/:[a-z]+/', $en[$key], $b);
            sort($a[0]);
            sort($b[0]);
            $this->assertSame($a[0], $b[0], $key);
            $this->assertDoesNotMatchRegularExpression('/[—–]/u', $text.$en[$key], $key);
        }
    }
}
