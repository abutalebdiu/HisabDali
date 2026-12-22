<?php

namespace App\Modules\ShopChats\Tests;

use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Models\ModerationRule;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Models\ShopChatMessage;
use App\Modules\ShopChats\Models\ShopChatPhoto;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\ShopChats\Support\ChatText;
use App\Modules\ShopChats\Support\ShopChats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M20.04 Buyer and shop write to each other: beginning, answering, what is new, limits, contact details, blocks, who sees what, deletion. Added by hand (batch 17). */
class ShopChatTest extends TestCase
{
    use RefreshDatabase, ShopChatTestSetup;

    public function test_a_buyer_asks_about_a_product_and_the_shop_answers(): void
    {
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('বিক্রেতাকে মেসেজ দিন');
        $this->get(route('account.chats.create', ['listing' => $this->listing->slug]))->assertRedirect(route('login'));

        $this->asBuyer($this->buyer);
        $this->get(route('account.chats.create', ['listing' => $this->listing->slug]))->assertOk()->assertSee('মসুর ডাল');
        $this->assertSame(0, ShopChat::query()->count());
        $this->begin('')->assertSessionHasErrors('body');
        $this->begin('এই ডাল কি নতুন?', ['photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $chat = ShopChat::query()->sole();
        $this->assertSame([ShopChat::LISTING, 1, 1, 0], [$chat->kind, $chat->last_no, $chat->seller_unread, $chat->buyer_unread]);
        $this->assertSame(1, $this->files());

        // Again from the product page: the same talk, and one notice until the shop looks.
        $this->get(route('account.chats.create', ['listing' => $this->listing->slug]))->assertRedirect(route('account.chats.show', $chat));
        $this->begin('দাম কমবে?')->assertRedirect(route('account.chats.show', $chat).'#last');
        $this->assertSame([1, 2], [ShopChat::query()->count(), $chat->refresh()->seller_unread]);
        $this->assertSame(1, $this->heard($this->owner['user'], 'chat.for_seller'));

        $this->asSeller();
        $this->get(route('panel.shop_chats.index'))->assertOk()->assertSee('করিম মিয়া')->assertSee('২টা নতুন');
        $this->get(route('panel.shop_chats.index', ['q' => 'মসুর']))->assertOk()->assertSee('করিম মিয়া');
        $this->get(route('panel.shop_chats.index', ['q' => 'নেই']))->assertOk()->assertSee('খোঁজার সাথে কিছু মেলেনি।');
        $this->get(route('panel.shop_chats.show', $chat))->assertOk()->assertSee('এই ডাল কি নতুন?')->assertDontSee('01755667788')->assertDontSee('০১৭৫৫৬৬৭৭৮৮');
        $this->assertSame(0, $chat->refresh()->seller_unread);
        $photo = ShopChatPhoto::query()->sole();
        $this->get(route('panel.shop_chats.photo', [$chat, $photo]))->assertOk();
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'হ্যাঁ, এই মাসের'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->heard($this->buyer, 'chat.for_buyer'));

        $this->asBuyer($this->buyer);
        $this->get(route('account.home'))->assertOk()->assertSee('আমার মেসেজ')->assertSee('১টা নতুন');
        $this->get(route('account.chats.index'))->assertOk()->assertSee('১টা নতুন');
        // The page asks for what is new, and only that comes.
        $this->get(route('account.chats.fresh', $chat).'?after=2')->assertOk()->assertSee('হ্যাঁ, এই মাসের')->assertDontSee('এই ডাল কি নতুন?')->assertSee('পরীক্ষার দোকান');
        $this->assertSame(0, $chat->refresh()->buyer_unread);
        $this->assertSame('', trim($this->get(route('account.chats.fresh', $chat).'?after=3')->assertOk()->getContent()));
        $this->get(route('account.chats.photo', [$chat, $photo]))->assertOk();
    }

    public function test_about_the_shop_and_about_an_order(): void
    {
        $this->asBuyer($this->buyer);
        $this->get(route('shop.store', 'rahim-shop'))->assertOk()->assertSee(route('account.chats.create', ['shop' => 'rahim-shop']), false);
        $this->begin('কবে খোলা?', ['listing' => null, 'shop' => 'rahim-shop'])->assertSessionHasNoErrors();
        $this->add('1');
        $order = $this->place(160);
        $part = $order->parts()->sole();
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee(route('account.chats.create', ['order' => $part->number]), false);
        $this->begin('কখন আসবে? আমার নম্বর ০১৭৫৫-৬৬৭৭৮৮', ['listing' => null, 'order' => $part->number])->assertSessionHasNoErrors();
        $this->assertSame(['order', 'shop'], ShopChat::query()->orderBy('kind')->pluck('kind')->all());
        // With an order they need each other's number: no warning.
        $this->assertFalse(ShopChatMessage::query()->whereRelation('chat', 'kind', 'order')->sole()->contact);

        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee('ক্রেতাকে মেসেজ দিন');
        $this->get(route('panel.shop_chats.create', $part))->assertRedirect(route('panel.shop_chats.show', ShopChat::query()->where('kind', 'order')->sole()));

        // Another one's order, a product that is not there: nothing.
        $this->asBuyer();
        $this->get(route('account.chats.create', ['order' => $part->number]))->assertNotFound();
        $this->begin('আমার অর্ডার?', ['listing' => null, 'order' => $part->number])->assertNotFound();
        $this->get(route('account.chats.create', ['listing' => 'nai-kichu']))->assertNotFound();
        $this->get(route('account.chats.create'))->assertNotFound();
    }

    public function test_the_seller_writes_first_about_an_order_only_to_one_with_an_account(): void
    {
        $guest = $this->order(1);
        $this->asBuyer($this->buyer);
        $this->add('1');
        $part = $this->place(160)->parts()->sole();
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $guest))->assertOk()->assertDontSee('ক্রেতাকে মেসেজ দিন');
        $this->get(route('panel.shop_chats.create', $guest))->assertNotFound();
        $this->get(route('panel.shop_chats.create', $part))->assertOk();
        $this->post(route('panel.shop_chats.store', $part), ['body' => 'কাল পাঠাব'])->assertSessionHasNoErrors();
        $chat = ShopChat::query()->sole();
        $this->assertSame([ShopChat::SELLER, 1], [$chat->last_side, $chat->buyer_unread]);
        $this->assertSame(1, $this->heard($this->buyer, 'chat.for_buyer'));
    }

    public function test_only_the_two_of_them_and_the_right_staff(): void
    {
        $chat = $this->talk();
        $this->asBuyer();
        foreach (['account.chats.show', 'account.chats.fresh'] as $route) {
            $this->get(route($route, $chat))->assertNotFound();
        }
        $this->post(route('account.chats.write', $chat), ['body' => 'আমি কে?'])->assertNotFound();
        $this->get(route('account.chats.index'))->assertOk()->assertDontSee('মসুর ডাল');

        // The shop's own people do not write to it as buyers.
        $this->asSeller();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('বিক্রেতাকে মেসেজ দিন');
        $this->begin('নিজেকে লিখি')->assertSessionHasErrors('body');

        $this->visitor();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.shop_chats.show', $chat))->assertOk();
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'শুধু দেখি'])->assertForbidden();
        $this->visitor();
        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'জি বলুন'])->assertSessionHasNoErrors();

        $this->visitor();
        $this->seller();
        $this->get(route('panel.shop_chats.show', $chat))->assertNotFound();
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'অন্য দোকান'])->assertNotFound();
        $this->get(route('panel.shop_chats.index'))->assertOk()->assertDontSee('করিম মিয়া');
        $this->assertSame(2, $chat->refresh()->last_no);
    }

    public function test_contact_details_before_an_order(): void
    {
        foreach (['ফোন ০১৭১২-৩৪৫৬৭৮', 'ফোন +88 01712 345678', 'mail a.b@example.com', 'দেখুন www.example.com/abc', 'example.shop এ যান', '০ ১৭১২ ৩৪৫ ৬৭৮'] as $text) {
            $this->assertTrue(ChatText::clean($text, false)[1], $text);
            $this->assertFalse(ChatText::clean($text, true)[1], $text);
        }
        foreach (['দাম ১১০ টাকা, ৫ কেজি', 'অর্ডার HD-261222-0001', '১২৩৪৫৬৭৮৯০১২৩', 'কাল ১০টা থেকে ৫টা।আসেন', parse_url(config('app.url'), PHP_URL_HOST).'/shop'] as $text) {
            $this->assertFalse(ChatText::clean($text, false)[1], $text);
        }

        $chat = $this->talk('ফোন দেন ০১৭১২৩৪৫৬৭৮');
        $this->assertTrue($chat->messages()->sole()->contact);
        $this->get(route('account.chats.show', $chat))->assertOk()->assertSee('অর্ডারের আগে নম্বর বা লিংক দেওয়া ঝুঁকির');
        $this->asSeller();
        $this->get(route('panel.shop_chats.show', $chat))->assertOk()->assertSee('০১৭১২৩৪৫৬৭৮')->assertSee('সাবধান: এতে নম্বর বা লিংক আছে');

        ChatSettings::fake(['contacts' => 'hide']);
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'এখানে 01812345678 কল দিন'])->assertSessionHasNoErrors();
        $this->assertSame('এখানে ••••• কল দিন', $chat->messages()->reorder()->orderByDesc('message_no')->value('body'));
        ChatSettings::fake(['contacts' => 'allow']);
        $this->assertSame(['01812345678', false], ChatText::clean('01812345678', false));
    }

    public function test_blocked_words_limits_and_pressing_twice(): void
    {
        ModerationRule::query()->create(['title_bn' => 'মাদক', 'title_en' => 'Drugs', 'match_type' => 'words', 'terms' => 'ইয়াবা', 'action' => 'block', 'reason_bn' => 'না', 'reason_en' => 'no']);
        $this->asBuyer($this->buyer);
        $this->begin('ইয়াবা আছে?')->assertSessionHasErrors('body');
        $this->assertSame(0, ShopChat::query()->count());
        $this->begin('photo?', ['photos' => [$this->picture(), $this->picture(), $this->picture(), $this->picture()]])->assertSessionHasErrors('photos');
        $this->assertSame(0, $this->files());

        ChatSettings::fake(['per_minute' => 3, 'new_per_day' => 1]);
        $this->begin('এক')->assertSessionHasNoErrors();
        $chat = ShopChat::query()->sole();
        $this->post(route('account.chats.write', $chat), ['body' => 'দুই']);
        $this->post(route('account.chats.write', $chat), ['body' => 'দুই'])->assertSessionHasNoErrors();
        $this->assertSame(2, $chat->refresh()->last_no);
        $this->post(route('account.chats.write', $chat), ['body' => 'তিন'])->assertSessionHasNoErrors();
        $this->post(route('account.chats.write', $chat), ['body' => 'চার', 'photos' => [$this->picture()]])->assertSessionHasErrors('body');
        $this->assertSame([3, 0], [$chat->refresh()->last_no, $this->files()]);
        $this->travel(2)->minutes();
        $this->begin('দোকান কোথায়?', ['listing' => null, 'shop' => 'rahim-shop'])->assertSessionHasErrors('body');
        $this->travel(1)->days();
        $this->begin('দোকান কোথায়?', ['listing' => null, 'shop' => 'rahim-shop'])->assertSessionHasNoErrors();
    }

    public function test_either_side_can_block_the_other(): void
    {
        $chat = $this->talk();
        $this->asSeller();
        $this->post(route('panel.shop_chats.block', $chat), ['on' => 1])->assertSessionHas('success');
        $this->get(route('panel.shop_chats.show', $chat))->assertOk()->assertSee('আপনি ব্লক করে রেখেছেন');
        $this->asBuyer($this->buyer);
        $this->get(route('account.chats.show', $chat))->assertOk()->assertSee('অপর পক্ষ এখন মেসেজ নিচ্ছেন না।');
        $this->post(route('account.chats.write', $chat), ['body' => 'কেন?'])->assertSessionHasErrors('body');
        // The block is about the two of them, not about one talk.
        $this->begin('অন্য পথে', ['listing' => null, 'shop' => 'rahim-shop'])->assertSessionHasErrors('body');
        $this->asBuyer();
        $this->begin('আমি অন্য লোক')->assertSessionHasNoErrors();
        $this->asSeller();
        $this->post(route('panel.shop_chats.block', $chat), ['on' => 0])->assertSessionHas('success');
        $this->asBuyer($this->buyer);
        $this->post(route('account.chats.write', $chat), ['body' => 'ধন্যবাদ'])->assertSessionHasNoErrors();
    }

    public function test_switched_off_nobody_writes_but_the_old_ones_stay(): void
    {
        $chat = $this->talk();
        ChatSettings::fake(['enabled' => false]);
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('বিক্রেতাকে মেসেজ দিন');
        $this->get(route('account.chats.show', $chat))->assertOk()->assertSee('এই ডাল কি নতুন?')->assertSee('মেসেজ এখন বন্ধ আছে।');
        $this->post(route('account.chats.write', $chat), ['body' => 'আছেন?'])->assertSessionHasErrors('body');
    }

    public function test_long_talks_come_in_pages(): void
    {
        config(['hisabdali.shop_chats.messages' => 2]);
        $chat = $this->talk('প্রথম কথা');
        foreach (['মাঝের কথা', 'শেষ কথা'] as $body) {
            ShopChats::write($chat, ShopChat::BUYER, (string) $this->buyer->id, $body, []);
        }
        $this->get(route('account.chats.show', $chat))->assertOk()->assertDontSee('প্রথম কথা')->assertSee('শেষ কথা')->assertSee('আগের মেসেজ দেখুন');
        $this->get(route('account.chats.show', [$chat, 'before' => 2]))->assertOk()->assertSee('প্রথম কথা')->assertDontSee('শেষ কথা')->assertSee('শেষ মেসেজে যান');
    }

    public function test_old_talks_go_with_their_pictures(): void
    {
        $this->asBuyer($this->buyer);
        $this->begin('ছবি দেখুন', ['photos' => [$this->picture()]]);
        $this->assertSame(0, ShopChats::run());
        $this->travel(13)->months();
        $this->assertSame(1, ShopChats::run());
        $this->assertSame([0, 0, 0], [ShopChat::query()->count(), ShopChatMessage::query()->count(), $this->files()]);
    }

    public function test_the_exports_and_a_deleted_account(): void
    {
        $chat = $this->talk();
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([1, 1], [$sets['shop_chats']['query']->count(), $sets['shop_chat_messages']['query']->count()]);
        $mine = collect(ExportSets::personal($this->buyer))->keyBy('key');
        $this->assertSame([1, 1], [$mine['shop_chats']['query']->count(), $mine['shop_chat_messages']['query']->count()]);
        ShopChats::forget((string) User::factory()->create()->id);
        $this->assertModelExists($chat);
        ShopChats::forget((string) $this->buyer->id);
        $this->assertModelMissing($chat);
    }

    public function test_every_page_in_english(): void
    {
        $chat = $this->talk();
        ShopChats::write($chat, ShopChat::BUYER, (string) $this->buyer->id, 'call 01712345678', []);
        $this->add('1');
        $part = $this->place(160)->parts()->sole();
        $see = function (string $url, string $key) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee(__($key, [], 'en'))->getContent();
            $this->assertStringNotContainsString('shop_chat.', strip_tags((string) preg_replace('~<script.*?</script>~s', '', $html)), $url);
        };
        $see(route('account.chats.index'), 'shop_chat.buyer.intro');
        $see(route('account.chats.show', $chat), 'shop_chat.contact.sent');
        $see(route('account.chats.create', ['shop' => 'rahim-shop']), 'shop_chat.kinds.shop');
        $this->asSeller();
        $see(route('panel.shop_chats.index'), 'shop_chat.panel.intro');
        $see(route('panel.shop_chats.show', $chat), 'shop_chat.block_seller');
        $see(route('panel.shop_chats.create', $part), 'shop_chat.panel.first');
    }

    public function test_an_order_called_off_gives_no_right_to_numbers(): void
    {
        $chat = $this->talk('আছে?');
        $this->add('1');
        $part = $this->place(160)->parts()->sole();
        $this->post(route('account.chats.write', $chat), ['body' => 'আমার নম্বর ০১৭৫৫৬৬৭৭৮৮'])->assertSessionHasNoErrors();
        $this->assertFalse($chat->messages()->reorder()->orderByDesc('message_no')->first()->contact);
        SellerOrders::cancel($this->business, $part, 'mistake', (string) $this->buyer->id, 'buyer');
        $this->post(route('account.chats.write', $chat), ['body' => 'তাহলে ০১৭৫৫৬৬৭৭৮৮ তে কল দিন'])->assertSessionHasNoErrors();
        $this->assertTrue($chat->messages()->reorder()->orderByDesc('message_no')->first()->contact);
    }
}
