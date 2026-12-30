<?php

namespace App\Modules\AdChats\Tests;

use App\Models\AuditLog;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatMessage;
use App\Modules\AdChats\Models\AdChatPhoto;
use App\Modules\AdChats\Models\AdChatReport;
use App\Modules\AdChats\Support\AdChatPhotos;
use App\Modules\AdChats\Support\AdChatReports;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdChats\Support\AdContacts;
use App\Modules\AdChats\Support\AdWarnings;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdStats;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ShopChats\Support\ChatSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M80.06 Talking about an ad: both sides, pictures, ready words, warnings, limits, blocks, reports and what an admin may read, and how long it stays. Added by hand (batch 20). */
class AdChatTest extends TestCase
{
    use AdChatTestSetup;

    private function reply(AdChat $chat, string $body, array $over = [])
    {
        return $this->post(route('account.ad_chats.write', $chat), $over + ['body' => $body]);
    }

    private function said(AdChat $chat): AdChatMessage
    {
        return $chat->messages()->reorder()->orderByDesc('message_no')->firstOrFail();
    }

    public function test_the_two_write_to_each_other_and_no_number_is_seen(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        $this->assertNoNumber($this->get(route('account.ad_chats.create', $ad->getKey()))->assertOk()->assertSee($ad->title)->assertSee('দেখার আগে কোনো আগাম টাকা পাঠাবেন না, delivery charge-ও না।'));
        $this->assertSame(0, AdChat::query()->count());
        $chat = $this->talk($ad);
        $this->assertSame([(string) $this->person->id, 1, 1, 0], [(string) $chat->poster_id, $chat->last_no, $chat->poster_unread, $chat->buyer_unread]);
        $this->assertSame(1, AdStats::sums([(string) $ad->getKey()])[(string) $ad->getKey()]['chats']);
        $this->get(route('account.ad_chats.create', $ad->getKey()))->assertRedirect(route('account.ad_chats.show', $chat).'#last');

        // The second message about the same ad goes into the same talk, and one notice is enough until they look.
        $this->writeTo($ad, 'দাম কি একটু কমবে?')->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 1], [AdChat::query()->count(), $chat->refresh()->poster_unread, $this->heard((string) $this->person->id, 'ad.for_poster')]);
        $this->assertStringNotContainsString('একটু কমবে', (string) DB::table('notifications')->get()->toJson());

        $this->as($this->person);
        $this->assertSame(1, AdChats::unread($this->person));
        $this->get(route('account.home'))->assertOk()->assertSee(route('account.ad_chats.index'), false)->assertSee(route('account.saved_ads'), false);
        $this->assertNoNumber($this->get(route('account.ad_chats.index'))->assertOk()->assertSee('করিম শেখ')->assertSee('২টা নতুন'));
        $this->get(route('account.ad_chats.index', ['about' => 'buyer']))->assertOk()->assertDontSee('করিম শেখ');
        $this->assertNoNumber($this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('দাম কি একটু কমবে?')->assertSee('তৈরি উত্তর')->assertDontSee('তৈরি প্রশ্ন'));
        $this->assertSame(0, AdChats::unread($this->person));
        $this->reply($chat, 'জি, দেখে কথা হবে।')->assertRedirect(route('account.ad_chats.show', $chat).'#last');
        $this->assertSame(1, $this->heard((string) $this->asker->id, 'ad.for_buyer'));

        $this->as($this->asker);
        $this->get(route('account.ad_chats.fresh', ['chat' => $chat, 'after' => 2]))->assertOk()->assertSee('জি, দেখে কথা হবে।')->assertDontSee('দাম কি একটু কমবে?');
        $this->assertSame(0, AdChats::unread($this->asker));
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee(route('account.ad_chats.show', $chat), false);
    }

    public function test_a_stranger_sees_and_does_nothing(): void
    {
        $chat = $this->talk(body: 'গোপনকথা');
        $this->reply($chat, '', ['photos' => [$this->picture(5)]])->assertSessionHasNoErrors();
        $photo = AdChatPhoto::query()->sole();
        $this->as($this->newPerson(['name' => 'অচেনা']));
        foreach (['show', 'fresh'] as $page) {
            $this->get(route('account.ad_chats.'.$page, $chat))->assertNotFound();
        }
        $this->get(route('account.ad_chats.photo', [$chat, $photo]))->assertNotFound();
        $this->reply($chat, 'আমি')->assertNotFound();
        $this->post(route('account.ad_chats.answer', $chat), ['answer' => 'yes'])->assertNotFound();
        foreach (['agree', 'take_back', 'block', 'report'] as $do) {
            $this->post(route('account.ad_chats.'.$do, $chat), ['reason' => 'cheat', 'on' => 1])->assertNotFound();
        }
        $this->get(route('account.ad_chats.index'))->assertOk()->assertDontSee('গোপনকথা')->assertDontSee($chat->subject);
        $this->signedOut();
        $this->get(route('account.ad_chats.show', $chat))->assertRedirect(route('login'));
        $this->get(route('account.ad_chats.photo', [$chat, $photo]))->assertRedirect(route('login'));
        $this->assertSame(2, $chat->refresh()->last_no);
    }

    public function test_pictures_are_drawn_again_and_only_the_two_see_them(): void
    {
        $chat = $this->talk();
        $kept = fn () => AdChatPhotos::disk()->allFiles('platform/ad_chats');
        $this->reply($chat, '', ['photos' => [$this->file('no picture', 'x.jpg')]])->assertSessionHasErrors();
        $this->reply($chat, '', ['photos' => array_map($this->picture(...), [1, 2, 3, 4])])->assertSessionHasErrors('photos');
        $this->reply($chat, '')->assertSessionHasErrors(['body' => 'কিছু লিখুন বা একটা ছবি দিন।']);
        $this->assertSame([], $kept());
        $this->reply($chat, 'এই রকম?', ['photos' => [$this->picture(7, 'a.jpg', 2400, 1800), $this->picture(8)]])->assertSessionHasNoErrors();
        $this->assertCount(2, $kept());
        $this->assertSame(1600, getimagesizefromstring((string) AdChatPhotos::disk()->get(AdChatPhoto::query()->orderBy('created_at')->orderBy('id')->firstOrFail()->path))[0]);
        $this->as($this->person);
        $photo = AdChatPhoto::query()->firstOrFail();
        $this->assertStringContainsString('no-store', (string) $this->get(route('account.ad_chats.photo', [$chat, $photo]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->headers->get('Cache-Control'));
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee(route('account.ad_chats.photo', [$chat, $photo]), false);
    }

    public function test_ready_words_are_read_in_the_own_language(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        $this->post(route('account.ad_chats.store', $ad->getKey()), ['ready' => 'yes'])->assertSessionHasErrors('body');
        $this->post(route('account.ad_chats.store', $ad->getKey()), ['ready' => 'there'])->assertSessionHasNoErrors();
        $chat = AdChat::query()->sole();
        $this->as($this->person);
        $this->withSession(['locale' => 'en'])->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('Is it still there?')->assertDontSee('এখনো আছে?');
        $this->withSession(['locale' => 'bn'])->post(route('account.ad_chats.write', $chat), ['ready' => 'yes'])->assertSessionHasNoErrors();
        $this->assertSame(['yes', 'জি, আছে।', []], [$this->said($chat)->ready, $this->said($chat)->body, $this->said($chat)->warnings]);
        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertSee('জি, আছে।')->assertSee('তৈরি প্রশ্ন');
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function risky(): array
    {
        return [
            'advance bn' => ['আগে ২০০০ টাকা পাঠান, তারপর জিনিস পাবেন', ['advance']],
            'advance short' => ['কিছু অগ্রিম দিতে হবে ভাই', ['advance']],
            'bikash bn' => ['নগদে পাঠান, এখনই পাঠাচ্ছি', ['advance']],
            'delivery bn' => ['ডেলিভারি চার্জটা আগে দিন', ['advance']],
            'delivery en' => ['Please send the delivery charge', ['advance']],
            'first en' => ['Payment first, then I ship it', ['advance']],
            'banglish' => ['vai age taka bikash koren', ['advance']],
            'banglish delivery' => ['delivery charge ta pathan', ['advance']],
            'otp bn' => ['আপনার ফোনে একটা ওটিপি যাবে, ওটা বলুন', ['code']],
            'code bn' => ['৬ সংখ্যার কোডটা দিন', ['code']],
            'otp en' => ['Tell me the OTP please', ['code']],
            'code banglish' => ['code ta den vai', ['code']],
            'pin' => ['বিকাশের পিন কত?', ['code']],
            'link' => ['এখানে দেখুন https://bikash-offer.example.com/win', ['link']],
            'bare link' => ['দেখুন bit.ly/3xYz', ['link']],
            'number' => ['আমার নম্বর ০১৭১২-৩৪৫৬৭৮', ['number']],
            'mail' => ['লিখুন karim@example.com', ['number']],
            'three' => ['টাকা পাঠান 01712345678 এ, OTP আসবে', ['advance', 'code', 'number']],
            'fine' => ['ভাই, আগে দেখে তারপর টাকা দেব', []],
            'fine en' => ['I will see it first and pay in cash', []],
            'fine price' => ['দাম ১৮,০০০ টাকা, ২০২৪ সালের মডেল', []],
            'fine plug' => ['চার্জারের পিন ভাঙা', []],
            'fine see first' => ['আগে দেখব, পছন্দ হলে টাকা দেব', []],
            'fine charge' => ['ডেলিভারি চার্জ কি আছে?', []],
            'fine words' => ['Is the warranty over? Size 3.5 inch', []],
        ];
    }

    /** @param list<string> $kinds */
    #[DataProvider('risky')]
    public function test_what_a_reader_is_warned_of(string $text, array $kinds): void
    {
        $this->assertSame($kinds, AdWarnings::of($text));
    }

    public function test_a_risky_message_goes_with_a_warning_and_a_link_cannot_be_pressed(): void
    {
        $chat = $this->talk();
        $this->as($this->person);
        $this->reply($chat, 'আগে টাকা পাঠান, তারপর https://evil.example.com/pay দেখুন')->assertSessionHasNoErrors();
        $this->assertSame(['advance', 'link'], $this->said($chat)->warnings);
        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('evil.example.com/pay')->assertDontSee('href="https://evil.example.com', false)
            ->assertSee('সাবধান: আগে টাকা বা delivery charge-এর কথা আছে।')->assertSee('সাবধান: এতে লিংক আছে।');
        $this->assertSame([], AdWarnings::of(rtrim((string) config('app.url'), '/').'/ads/rules দেখুন'));
    }

    public function test_limits_and_pressing_twice(): void
    {
        AdSettings::fake(['chats_per_day' => 1, 'free_electronics' => 50, 'free_other' => 50]);
        ChatSettings::fake(['per_minute' => 3]);
        $other = $this->liveAd(picture: 2);
        $chat = $this->talk($this->liveAd(picture: 3), 'আছে?');
        $this->reply($chat, 'আছে?')->assertSessionHasNoErrors();
        $this->assertSame(1, $chat->refresh()->last_no);
        $this->writeTo($other)->assertSessionHasErrors('body');
        $this->reply($chat, 'দুই');
        $this->reply($chat, 'তিন')->assertSessionHasNoErrors();
        $this->reply($chat, 'চার')->assertSessionHasErrors('body');
        $this->assertSame([1, 3], [AdChat::query()->count(), $chat->refresh()->last_no]);
        $this->travel(25)->hours();
        $this->writeTo($other)->assertSessionHasNoErrors();
    }

    public function test_when_the_ad_is_over_they_can_write_for_a_while_and_then_only_read(): void
    {
        $ad = $this->liveAd();
        $chat = $this->talk($ad);
        $ad->forceFill(['state' => Ad::SOLD, 'sold_at' => now(), 'closed_at' => now()])->save();
        $this->reply($chat, 'বিক্রি হয়ে গেছে?')->assertSessionHasNoErrors();
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('বিক্রি হয়ে গেছে')->assertDontSee(route('ads.show', $ad->slug), false);
        $this->as($this->newPerson());
        $this->writeTo($ad)->assertSessionHasErrors('body');
        $this->travel(31)->days();
        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('ভাই, এটা কি এখনো আছে?')->assertSee('এখানে আর লেখা যায় না')->assertDontSee('name="body"', false);
        $this->reply($chat, 'আবার')->assertSessionHasErrors('body');

        // The ad itself is deleted: the talk can still be read.
        Ad::query()->whereKey($ad->getKey())->delete();
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('ভাই, এটা কি এখনো আছে?')->assertSee('বিজ্ঞাপনটা এখন আর নেই');
        $this->reply($chat, 'আবার')->assertSessionHasErrors('body');
        $this->get(route('account.ad_chats.index'))->assertOk()->assertSee($chat->subject);
    }

    public function test_a_block_holds_for_every_ad_of_the_two(): void
    {
        AdSettings::fake(['free_electronics' => 50, 'free_other' => 50]);
        $second = $this->liveAd(picture: 2);
        $chat = $this->talk($this->liveAd(picture: 3));
        $this->as($this->person);
        $this->post(route('account.ad_chats.block', $chat), ['on' => 1])->assertSessionHas('status');
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('ব্লক তুলে নিন')->assertDontSee('name="body"', false);
        $this->reply($chat, 'না')->assertSessionHasErrors('body');
        $this->as($this->asker);
        $this->reply($chat, 'কেন?')->assertSessionHasErrors('body');
        $this->writeTo($second)->assertSessionHasErrors('body');
        $this->assertSame('blocked', AdContacts::whyNot($this->asker, $second));
        // Their own block does not lift the other one's.
        $this->post(route('account.ad_chats.block', $chat), ['on' => 0]);
        $this->reply($chat, 'কেন?')->assertSessionHasErrors('body');
        $this->as($this->person);
        $this->post(route('account.ad_chats.block', $chat), ['on' => 0])->assertSessionHas('status');
        $this->as($this->asker);
        $this->reply($chat, 'ধন্যবাদ')->assertSessionHasNoErrors();
        $this->ban($this->asker);
        $this->reply($chat, 'আবার')->assertSessionHasErrors('body');
    }

    private function reads(): int
    {
        return AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.ad_chat.read')->count();
    }

    public function test_an_admin_reads_only_what_was_reported_and_that_is_written_down(): void
    {
        $chat = $this->talk(body: 'গোপনকথা');
        $admin = $this->signInAdmin(['support']);
        $this->get(route('admin.ad_chats.show', $chat))->assertNotFound();
        $this->get(route('admin.ad_chats.index'))->assertOk()->assertDontSee('করিম শেখ');
        $this->as($this->asker);
        $this->post(route('account.ad_chats.report', $chat), ['reason' => 'cheat'])->assertSessionHasErrors('reason');
        AdChats::write($chat, $this->person, 'আগে টাকা পাঠান', [$this->picture(4)]);
        $this->post(route('account.ad_chats.report', $chat), ['reason' => 'other'])->assertSessionHasErrors('note');
        $this->post(route('account.ad_chats.report', $chat), ['reason' => 'money_first', 'note' => 'বিকাশে আগে টাকা চায়'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->post(route('account.ad_chats.report', $chat), ['reason' => 'cheat'])->assertSessionHasErrors('reason');
        $this->assertSame([1, 0], [$this->heard((string) $admin->id, 'chat.for_support'), $this->reads()]);

        $this->signInAdmin(['content']);
        $this->get(route('admin.ad_chats.index'))->assertForbidden();
        $this->get(route('admin.ad_chats.show', $chat))->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.ad_chats.index'))->assertOk()->assertSee('দেখার আগে টাকা চায়')->assertSee('রহিম মিয়া');
        $this->assertNoNumber($this->get(route('admin.ad_chats.show', $chat))->assertOk()->assertSee('গোপনকথা')->assertSee('বিকাশে আগে টাকা চায়'));
        $this->get(route('admin.ad_chats.photo', [$chat, AdChatPhoto::query()->sole()]))->assertOk();
        $this->assertSame(1, $this->reads());
        $report = AdChatReport::query()->sole();
        $this->post(route('admin.ad_chats.close', [$chat, $report]), ['result' => 'stopped'])->assertSessionHasErrors('answer');
        $this->post(route('admin.ad_chats.close', [$chat, $report]), ['result' => 'stopped', 'answer' => 'তাঁর মেসেজ বন্ধ করা হলো'])->assertSessionHas('success');
        $this->post(route('admin.ad_chats.close', [$chat, $report]), ['result' => 'nothing', 'answer' => 'আবার'])->assertSessionHas('error');

        // The poster reaches nobody any more, and nobody asks them; the one who told reads the answer.
        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('তাঁর মেসেজ বন্ধ করা হলো')->assertSee('HisabDali এখানে যোগাযোগ বন্ধ রেখেছে।');
        $this->assertSame('stopped', AdContacts::whyNot($this->newPerson(), $chat->ad));
        $this->signInAdmin(['support']);
        $this->post(route('admin.ad_chats.let_again', $chat))->assertSessionHas('success');
        $this->assertNull(AdContacts::whyNot($this->asker, $chat->ad));

        // Apart and warned.
        AdChatReports::close(AdChatReports::report($chat, $this->asker, 'abuse', null), 'warned', 'সতর্ক করেছি', (string) $admin->id);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $this->person->id)->where('channel', 'in_app')->where('title', 'মেসেজের নিয়ম মানুন')->count());
        AdChatReports::close(AdChatReports::report($chat, $this->asker, 'abuse', null), 'apart', 'আলাদা রাখা হলো', (string) $admin->id);
        $this->assertSame(['stopped', null], [AdContacts::whyNot($this->asker, $chat->ad), AdContacts::whyNot($this->newPerson(), $chat->ad)]);
    }

    public function test_old_talks_go_with_their_pictures_but_not_one_that_is_being_looked_at(): void
    {
        $chat = $this->talk();
        $this->reply($chat, 'ছবি', ['photos' => [$this->picture(6)]]);
        AdChats::write($chat, $this->person, 'গালি', []);
        $report = AdChatReports::report($chat, $this->asker, 'abuse', null);
        $this->travel(11)->months();
        $this->assertSame(0, AdChats::run());
        $this->travel(2)->months();
        $this->assertSame(0, AdChats::run());
        AdChatReports::close($report, 'nothing', 'দেখা হয়েছে', (string) $this->newPerson()->id);
        $this->assertSame(1, AdChats::run());
        $this->assertModelMissing($chat);
        $this->assertSame([], AdChatPhotos::disk()->allFiles('platform/ad_chats'));
    }

    public function test_the_own_data_can_be_taken_along_and_go_with_the_account(): void
    {
        $ad = $this->liveAd();
        $chat = $this->talk($ad, 'আমার কথা');
        $this->post(route('ads.keep', $ad->getKey()));
        $this->post(route('ads.number', $ad->getKey()));
        $this->post(route('ads.call', $ad->getKey()), ['time' => 'any']);
        AdChats::write($chat, $this->person, 'অন্যের কথা', [$this->picture(9)]);
        $sets = collect(ExportSets::personal($this->asker))->keyBy('key');
        $this->assertSame(['আমার কথা'], $sets['ad_chat_messages']['query']->pluck('body')->all());
        foreach (['ad_chats', 'ad_looks', 'ad_calls', 'ad_saves'] as $key) {
            $this->assertSame(1, $sets[$key]['query']->count(), $key);
            foreach ($sets[$key]['columns'] as $column) {
                $this->assertTrue(Schema::hasColumn($key, $column), $key.'.'.$column);
            }
        }

        $request = AccountDeletion::request($this->asker, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        foreach (['ad_chats', 'ad_chat_messages', 'ad_chat_photos', 'ad_calls', 'ad_looks', 'ad_saves', 'ad_offers', 'ad_chat_blocks'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame([], AdChatPhotos::disk()->allFiles('platform/ad_chats'));
        $this->assertModelExists($ad);
    }

    public function test_every_page_in_english(): void
    {
        $ad = $this->liveAd();
        $chat = $this->talk($ad, 'আগে টাকা 01712345678 https://x.example.com OTP');
        foreach (['number' => [], 'offer' => ['price' => 15000], 'call' => ['time' => 'noon'], 'keep' => []] as $name => $data) {
            $this->post(route('ads.'.$name, $ad->getKey()), $data)->assertSessionHasNoErrors();
        }
        AdChats::write($chat, $this->person, 'আগে টাকা 01712345678 https://x.example.com OTP', []);
        AdChatReports::report($chat, $this->asker, 'cheat', null);
        $pages = [route('account.ad_chats.index'), route('account.ad_chats.show', $chat), route('account.saved_ads'), route('account.ad_calls.index'), route('ads.show', $ad->slug), route('account.home'), route('account.messages.edit')];
        foreach ([$this->asker, $this->person] as $who) {
            $this->as($who);
            $this->withSession(['locale' => 'en']);
            array_map($this->assertNoMissingWords(...), $pages);
        }
        $this->as($this->newPerson());
        $this->withSession(['locale' => 'en']);
        $this->assertNoMissingWords(route('account.ad_chats.create', $ad->getKey()));
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);
        $this->assertNoMissingWords(route('admin.ad_chats.index'));
        $this->assertNoMissingWords(route('admin.ad_chats.show', $chat));
        $keys = fn (string $l) => array_keys(\Arr::dot(require app_path('Modules/AdChats/lang/'.$l.'/ad_chat.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    public function test_the_tables_can_be_taken_away_and_made_again(): void
    {
        $this->talk();
        $migration = require app_path('Modules/AdChats/Database/Migrations/2026_12_25_103100_create_ad_chats_tables.php');
        // What came later and stands on it goes first, as in a real rollback (M80.15, batch 24).
        // Batch 48: safe deals, and what the AI proposed (M80.17, M80.18); the newest first.
        foreach (array_reverse([...glob(app_path('Modules/AdWriter/Database/Migrations/*.php')), ...glob(app_path('Modules/SafeDeals/Database/Migrations/*.php'))]) as $later) {
            (require $later)->down();
        }
        (require app_path('Modules/AdRatings/Database/Migrations/2026_12_29_108100_create_ad_ratings_tables.php'))->down();
        $migration->down();
        $this->assertFalse(Schema::hasTable('ad_chats') || Schema::hasTable('ad_looks') || Schema::hasTable('ad_saves'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('ad_chat_reports'));
    }
}
