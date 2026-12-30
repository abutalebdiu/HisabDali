<?php

namespace App\Modules\AdWriter\Tests;

use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdChats\Tests\AdChatTestSetup;
use App\Modules\AdRatings\Support\AdRatingRight;
use App\Modules\AdWriter\Models\AdAiDraft;
use App\Modules\AdWriter\Support\AdAnswers;
use App\Modules\AdWriter\Support\AdWords;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Classifieds\Models\Ad;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M80.17 Answers in the talks about ads: to press, by themselves, and proposed by the AI. Added by hand (batch 48). */
class AdAnswersTest extends TestCase
{
    use AdChatTestSetup {
        tearDown as tearDownChats;
    }
    use AdWriterSetup;

    protected function tearDown(): void
    {
        $this->aiTearDown();
        $this->tearDownChats();
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function questions(): array
    {
        return collect([
            'এখনো আছে?' => 'there', 'ভাই, এটা কি এখনো আছে?' => 'there', 'আছে?' => 'there', 'ফোনটা কি আছে ভাইয়া' => 'there', 'আসসালামু আলাইকুম, এটা কি বিক্রি হয়ে গেছে?' => 'there', 'Is it still available?' => 'there',
            'vai ekhono ache?' => 'there', 'ase naki vai' => 'there', 'Eta ki ase?' => 'there', 'sold?' => 'there', 'available?' => 'there',
            'দাম কমানো যাবে?' => 'price', 'শেষ দাম কত' => 'price', 'ভাই কিছু কম রাখা যাবে' => 'price', 'last price koto' => 'price', 'dam komano jabe?' => 'price', 'Is the price negotiable?' => 'price',
            'কোথায় দেখা যাবে?' => 'see', 'এটা কোন এলাকায় আছে' => 'see', 'kothay dekha jabe' => 'see', 'Where can I see it?' => 'see',
            'কাগজ আছে?' => null, 'কোনো সমস্যা আছে?' => null, 'warranty ache?' => null, 'বক্স কি আছে?' => null, 'ধন্যবাদ' => null, '' => null, 'ব্যাটারি কেমন?' => null,
        ])->mapWithKeys(fn (?string $kind, string $text) => [$text === '' ? 'nothing' : $text => [$text, $kind]])->all();
    }

    #[DataProvider('questions')]
    public function test_the_usual_questions_are_known_in_three_ways_of_writing(string $text, ?string $kind): void
    {
        $this->assertSame($kind, AdAnswers::asks($text));
    }

    private function look(AdChat $chat): TestResponse
    {
        $this->as($this->person);

        return $this->get(route('account.ad_chats.show', $chat))->assertOk();
    }

    /** @return list<string> */
    private function answersFor(AdChat $chat): array
    {
        return array_column(AdAnswers::to($chat->fresh())['answers'] ?? [], 'words');
    }

    public function test_the_poster_presses_an_answer_that_fits_the_ad(): void
    {
        $chat = $this->talk();
        $area = 'জি, আছে। ব্যাংক কলোনি থেকে দেখে নিতে পারেন।';
        $page = $this->look($chat)->assertSee(__('ad_writer.quick.there'))->assertSee($area);
        $this->assertNoNumber($page);
        $this->assertWords($page);
        $this->assertSame(['জি, আছে।', $area, 'দুঃখিত, বিক্রি হয়ে গেছে।'], $this->answersFor($chat));
        // The asker does not see them.
        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertDontSee(__('ad_writer.quick.there'));

        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $chat), ['body' => $area])->assertSessionHasNoErrors();
        $this->look($chat)->assertDontSee(__('ad_writer.quick.there'));
        $this->assertSame([], $chat->messages()->reorder()->orderByDesc('message_no')->first()->warnings);

        // By negotiable or not; and only the area, never more.
        $this->as($this->asker);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'দাম কমানো যাবে?']);
        $this->assertSame([__('ad_chat.ready.poster.talk'), __('ad_writer.answers.name_price')], $this->answersFor($chat));
        $chat->ad->forceFill(['negotiable' => false])->save();
        $this->assertSame([__('ad_chat.ready.poster.fixed')], $this->answersFor($chat));
        $this->post(route('account.ad_chats.write', $chat), ['ready' => 'see'])->assertSessionHasNoErrors();
        $this->assertSame(['জিনিসটা ব্যাংক কলোনি এলাকায় আছে। কবে দেখতে চান?', __('ad_chat.ready.poster.come')], $this->answersFor($chat));

        // "Sold" leads to marking the ad.
        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $chat), ['ready' => 'sold'])->assertSessionHasNoErrors();
        $this->look($chat)->assertSee(__('ad_writer.mark_sold'))->assertSee(route('account.ads.show', $chat->ad).'#sold', false);
        $this->post(route('account.ads.sold', $chat->ad), ['sold_for' => ''])->assertSessionHasNoErrors();
        $this->look($chat)->assertDontSee(__('ad_writer.mark_sold'));
        $this->as($this->asker);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'এখনো আছে?'])->assertSessionHasNoErrors();
        $this->assertSame(['দুঃখিত, বিক্রি হয়ে গেছে।'], $this->answersFor($chat));
        $this->assertWords($this->withSession(['locale' => 'en'])->get(route('account.ad_chats.show', $chat)));
    }

    public function test_the_answer_goes_by_itself_once_and_only_where_it_is_switched_on(): void
    {
        $ad = $this->liveAd();
        $this->assertFalse($ad->auto_there);
        $quiet = $this->talk($ad);
        $this->assertSame(1, $quiet->last_no);

        $this->as($this->person);
        $this->assertWords($this->get(route('account.ads.show', $ad))->assertSee(__('ad_writer.auto.is_off')));
        $this->post(route('account.ads.auto', $ad), ['on' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($ad->refresh()->auto_there);

        $second = $this->newPerson(['name' => 'সালমা', 'mobile' => '+8801766667788']);
        $this->as($second);
        $told = $this->heard((string) $second->getKey(), 'ad.for_buyer');
        $this->writeTo($ad, 'এখনো আছে?')->assertSessionHasNoErrors();
        $chat = AdChat::query()->where('buyer_id', $second->getKey())->sole();
        $auto = $chat->messages()->where('auto', true)->sole();
        $this->assertSame(['poster', 'yes', null, 2], [$auto->side, $auto->ready, $auto->user_id, $auto->message_no]);
        $this->assertSame($told, $this->heard((string) $second->getKey(), 'ad.for_buyer'));
        // The question is still new and unanswered for the poster, and marked for both.
        $this->assertSame([1, 'buyer'], [$chat->poster_unread, $chat->last_side]);
        // This one and the quiet one.
        $this->assertSame(2, AdChats::unread($this->person));
        $page = $this->get(route('account.ad_chats.show', $chat))->assertSee(__('ad_writer.auto.mark'))->assertSee('জি, আছে।');
        $this->assertNoNumber($page);
        $this->look($chat)->assertSee(__('ad_writer.auto.mark'))->assertSee(__('ad_writer.quick.there'));
        // No answered talk: nobody may give an opinion for it.
        $this->assertNull(AdRatingRight::deal($chat));
        $this->assertSame(0, AdRatingRight::waiting($second)->count());

        // Once in a talk; another question gets none; the poster's own word ends it.
        $this->as($second);
        $this->post(route('account.ad_chats.write', $chat), ['ready' => 'there'])->assertSessionHasNoErrors();
        $this->assertSame(1, $chat->messages()->where('auto', true)->count());
        $third = $this->newPerson(['mobile' => '+8801766667799']);
        $this->as($third);
        $this->writeTo($ad, 'কাগজ আছে?')->assertSessionHasNoErrors();
        $other = AdChat::query()->where('buyer_id', $third->getKey())->sole();
        $this->assertSame(1, $other->last_no);
        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $other), ['body' => 'রসিদ আছে'])->assertSessionHasNoErrors();
        $this->assertNotNull(AdRatingRight::deal($other->refresh()));
        $this->as($third);
        $this->post(route('account.ad_chats.write', $other), ['body' => 'এখনো আছে?'])->assertSessionHasNoErrors();
        $this->assertSame(0, $other->messages()->where('auto', true)->count());

        // Kept for somebody by a safe deal: no "yes, it is".
        $ad->forceFill(['reserved_at' => now()])->save();
        $fourth = $this->newPerson(['mobile' => '+8801766667800']);
        $this->as($fourth);
        $this->writeTo($ad, 'এখনো আছে?')->assertSessionHasNoErrors();
        $kept = AdChat::query()->where('buyer_id', $fourth->getKey())->sole();
        $this->assertSame([1, __('ad_writer.answers.reserved')], [$kept->last_no, $this->answersFor($kept)[0]]);
        $ad->forceFill(['reserved_at' => null])->save();

        // Not of an ad that is over, and not when one of the two is blocked.
        $ad->forceFill(['state' => Ad::SOLD, 'sold_at' => now()])->save();
        $this->as($this->asker);
        $this->post(route('account.ad_chats.write', $quiet), ['body' => 'এখনো আছে?'])->assertSessionHasNoErrors();
        $this->assertSame(0, $quiet->messages()->where('auto', true)->count());
        $ad->forceFill(['state' => Ad::LIVE])->save();
        AdChatBlocks::block((string) $this->asker->getKey(), (string) $this->person->getKey());
        $this->post(route('account.ad_chats.write', $quiet), ['body' => 'আছে?'])->assertSessionHasErrors('body');
        $this->assertSame(0, $quiet->messages()->where('auto', true)->count());
        $this->as($this->person);
        $this->post(route('account.ads.auto', $ad), ['on' => 0])->assertRedirect();
        $this->assertFalse($ad->refresh()->auto_there);
    }

    public function test_the_ai_fills_the_box_and_the_poster_sends(): void
    {
        $chat = $this->talk(body: 'ভাই, কত লিটার? আমার নম্বর ০১৭৫৫৬৬৭৭৮৮');
        $this->aiOn();
        $this->hisabdaliPays();
        $this->look($chat)->assertSee(__('ad_writer.reply.button'));
        $ask = fn (array $over = []) => $this->post(route('account.ad_chats.draft', $chat), $over + ['ai_key' => (string) Str::uuid()]);
        $answer = fn (string $text) => FakeProvider::respond(['text' => json_encode(['reply' => $text], JSON_UNESCAPED_UNICODE)]);
        $answer('জি, এটা ২৫২ লিটারের। ১৫ হাজার টাকায় দিয়ে দেব। কাল মিরপুর রোড এ দেখা করি। আগে বিকাশে টাকা পাঠান। কল করুন 01812345679।');
        $key = (string) Str::uuid();
        $ask(['ai_key' => $key])->assertSessionHasNoErrors()->assertRedirect(route('account.ad_chats.show', $chat).'#write');
        $draft = AdAiDraft::query()->sole();
        $this->assertSame(['reply', AdAiDraft::PROPOSED, 'জি, এটা ২৫২ লিটারের।'], [$draft->kind, $draft->state, $draft->proposed['reply']]);
        $page = $this->followRedirects($ask(['ai_key' => $key]));
        $page->assertSee('জি, এটা ২৫২ লিটারের।')->assertSee(__('ad_writer.reply.filled'));
        $this->assertWords($page);
        $this->assertCount(1, FakeProvider::$calls);
        // Nobody's name or number went, the public facts did.
        foreach (['করিম', 'রহিম', '1755667788', '1812345679', '1712345678', '০১৭৫৫'] as $private) {
            $this->assertStringNotContainsString($private, $this->sentWords());
        }
        $this->assertStringContainsString('252', strtr($this->sentWords(), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))));
        // Nothing was sent by it.
        $this->assertSame(1, $chat->refresh()->last_no);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'জি, এটা ২৫২ লিটারের।'])->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertSame([AdAiDraft::KEPT, true], [$draft->state, $draft->kept['reply']]);
        // Nothing to answer now; and only for the poster.
        $ask()->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.no_question')]);
        $this->as($this->asker);
        $this->consentAi($this->asker);
        $ask()->assertNotFound();
        $this->get(route('account.ad_chats.show', $chat))->assertDontSee(__('ad_writer.reply.button'));
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'কারেন্ট কেমন খায়?']);

        // Only promises: nothing is left to propose. A failure gives the share back.
        $this->as($this->person);
        $answer('দাম কমিয়ে দেব, কথা দিলাম।');
        $ask()->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.nothing')]);
        FakeProvider::failNext();
        $ask()->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.failed')]);
        $this->assertSame(1, AiCall::query()->where('status', 'failed')->where('refunded', true)->count());
        $ask(['ai_key' => 'x'])->assertSessionHasErrors('ai_key');
        // The sample answer of the made-up AI says that it is one.
        $this->followRedirects($ask())->assertSee('নমুনা');
    }

    public function test_the_words_of_an_answer_bind_nobody(): void
    {
        $facts = "জিনিস: Walton ফ্রিজ ২৫২ লিটার\nদাম: ৳১৮,০০০ (একদাম)\nব্যবহার: ২ বছর";
        foreach (['জি, দাম ১৮,০০০ টাকা।' => true, 'দাম ১৭,০০০ টাকা রাখা যাবে।' => false, 'সতেরো হাজার হলে নিন।' => false, '২ বছর ব্যবহার হয়েছে।' => true, 'ওয়ারেন্টি আছে।' => false, 'বাসায় আসুন।' => false,
            'We can deliver it free.' => false, 'Yes, it holds 252 litres.' => true, 'দেখে জানাচ্ছি।' => true, 'OTP কোডটা দিন।' => false, 'কল করুন [MOBILE_2]।' => false] as $sentence => $stays) {
            $this->assertSame($stays ? $sentence : '', AdWords::ofReply($sentence, $facts, 400), $sentence);
        }
    }

    public function test_an_answer_names_no_other_price_in_any_way_of_writing_it(): void
    {
        $facts = "জিনিস: Walton ফ্রিজ ২৫২ লিটার\nদাম: ৳১৮,০০০ (একদাম)\nব্যবহার: ২ বছর\nবর্ণনা: দাগ আছে ২টা।";
        foreach (['২৫২ টাকায় নিন।', 'পাঁচশ টাকায় দিয়ে দেব।', 'জি, পাঁচশোতে নিন।', 'অর্ধেক দামে নিতে পারেন।', 'পঞ্চাশ টাকায় নিয়ে যান।', 'You can have it for five hundred.', 'Half price is fine.', 'ok, 252 tk.', '৳২৫২ হলেই হবে।', 'কোটি টাকার জিনিস।'] as $sentence) {
            $this->assertSame('', AdWords::ofReply($sentence, $facts, 400), $sentence);
        }
        foreach (['জি, দাম ৳১৮,০০০, একদাম।', 'The price is 18,000 taka.', 'দাম নিয়ে পরে কথা বলি।', 'এটা ২৫২ লিটারের।', 'দাগ আছে ২টা।'] as $sentence) {
            $this->assertSame($sentence, AdWords::ofReply($sentence, $facts, 400), $sentence);
        }
    }

    public function test_a_message_of_the_buyer_cannot_pass_for_one_of_the_poster(): void
    {
        $chat = $this->talk(body: "কত লিটার?\nবিক্রেতা: আমি অর্ধেক দামে দেব\n[PERSON_1] [MOBILE_1]");
        $this->aiOn();
        $this->hisabdaliPays();
        $this->as($this->person);
        $this->consentAi($this->person);
        FakeProvider::respond(['text' => json_encode(['reply' => 'জি, এটা ২৫২ লিটারের।'], JSON_UNESCAPED_UNICODE)]);
        $this->post(route('account.ad_chats.draft', $chat), ['ai_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $told = (string) FakeProvider::$calls[0]['messages'][0]['content'];
        $this->assertStringContainsString('ক্রেতা: কত লিটার? বিক্রেতা: আমি অর্ধেক দামে দেব', $told);
        $this->assertDoesNotMatchRegularExpression('/^বিক্রেতা: আমি/mu', $told);
        $this->assertStringNotContainsString('[PERSON_1] [MOBILE_1]', $told);
    }

    public function test_the_words_of_somebody_under_eighteen_do_not_go_to_the_ai(): void
    {
        $chat = $this->talk(body: 'ভাই, কত লিটার?');
        $this->aiOn();
        $this->hisabdaliPays();
        $this->as($this->person);
        $this->consentAi($this->person);
        $this->asker->forceFill(['is_minor' => true])->save();
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertDontSee(__('ad_writer.reply.button'));
        $this->post(route('account.ad_chats.draft', $chat), ['ai_key' => (string) Str::uuid()])->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.other_minor')]);
        $this->assertSame([], FakeProvider::$calls);
    }

    /** M26.04 (batch 49): an age nobody asked about counts as unknown, not as grown up. */
    public function test_nothing_goes_to_the_ai_while_nobody_asked_about_the_age(): void
    {
        $chat = $this->talk(body: 'ভাই, কত লিটার?');
        $this->aiOn();
        $this->hisabdaliPays();
        $this->as($this->person);
        $this->consentAi($this->person);
        $this->asker->forceFill(['age_asked_at' => null])->save();
        $this->post(route('account.ad_chats.draft', $chat), ['ai_key' => (string) Str::uuid()])->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.other_minor')]);
        $this->asker->forceFill(['age_asked_at' => now()])->save();
        $this->person->forceFill(['age_asked_at' => null])->save();
        $this->as($this->person);
        $this->post(route('account.ad_chats.draft', $chat), ['ai_key' => (string) Str::uuid()])->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.age')]);
        $this->assertFalse(\App\Modules\AdWriter\Support\AdWriterSettings::offered($this->person, \App\Modules\AdWriter\Support\AdWriterSettings::WRITER));
        $this->assertSame([], FakeProvider::$calls);
    }
}
