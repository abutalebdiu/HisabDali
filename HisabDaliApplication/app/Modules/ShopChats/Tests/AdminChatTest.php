<?php

namespace App\Modules\ShopChats\Tests;

use App\Models\AuditLog;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Models\ShopChatPhoto;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Modules\ShopChats\Support\ChatReports;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\ShopChats\Support\ShopChats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M20.04 Telling HisabDali about a talk, and what an admin may read, decide and set. Added by hand (batch 17). */
class AdminChatTest extends TestCase
{
    use RefreshDatabase, ShopChatTestSetup;

    private function reads(): int
    {
        return AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.shop_chat.read')->count();
    }

    /** The shop wrote something bad and the buyer tells. */
    private function reported(): ShopChat
    {
        $chat = $this->talk();
        $this->post(route('account.chats.report', $chat), ['reason' => 'abuse'])->assertSessionHasErrors('reason');
        ShopChats::write($chat, ShopChat::SELLER, $this->ownerId, 'বাইরে টাকা পাঠান', [$this->picture()]);
        $this->post(route('account.chats.report', $chat), ['reason' => 'other'])->assertSessionHasErrors('note');
        $this->post(route('account.chats.report', $chat), ['reason' => 'outside', 'note' => 'বিকাশে আগে টাকা চায়'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->post(route('account.chats.report', $chat), ['reason' => 'outside'])->assertSessionHasErrors('reason');

        return $chat->refresh();
    }

    public function test_nobody_reads_a_talk_that_was_not_reported(): void
    {
        $chat = $this->talk();
        $this->signInAdmin();
        $this->get(route('admin.shop_chats.show', $chat))->assertNotFound();
        $this->get(route('admin.shop_chats.index'))->assertOk()->assertDontSee('করিম মিয়া');
        $this->assertSame(0, $this->reads());
    }

    public function test_a_reported_talk_is_read_with_a_trace_and_decided(): void
    {
        $admin = $this->signInAdmin(['support']);
        $chat = $this->reported();
        $this->assertSame(1, $this->heard($admin, 'chat.for_support'));
        $this->signInAdmin(['support']);
        $this->get(route('admin.shop_chats.index'))->assertOk()->assertSee('করিম মিয়া')->assertSee('HisabDali-র বাইরে টাকা চায়');
        $this->get(route('admin.shop_chats.show', $chat))->assertOk()->assertSee('বাইরে টাকা পাঠান')->assertSee('বিকাশে আগে টাকা চায়');
        $this->get(route('admin.shop_chats.photo', [$chat, ShopChatPhoto::query()->sole()]))->assertOk();
        $this->assertSame(1, $this->reads());

        $report = ShopChatReport::query()->sole();
        $this->post(route('admin.shop_chats.close', [$chat, $report]), ['result' => 'stopped'])->assertSessionHasErrors('answer');
        $this->post(route('admin.shop_chats.close', [$chat, $report]), ['result' => 'stopped', 'answer' => 'দোকানের মেসেজ বন্ধ করা হলো'])->assertSessionHas('success');
        $this->assertSame(['closed', 'stopped'], [$report->refresh()->state, $report->result]);
        $this->post(route('admin.shop_chats.close', [$chat, $report]), ['result' => 'nothing', 'answer' => 'আবার'])->assertSessionHas('error');
        $this->get(route('admin.shop_chats.index', ['status' => 'closed']))->assertOk()->assertSee('করিম মিয়া');

        // The shop writes to nobody any more; the buyer reads what was said.
        $this->assertSame(1, $this->heard($this->buyer, 'chat.for_buyer') - 1);
        $this->asBuyer($this->buyer);
        $this->get(route('account.chats.show', $chat))->assertOk()->assertSee('দোকানের মেসেজ বন্ধ করা হলো')->assertSee('HisabDali এখানে মেসেজ বন্ধ রেখেছে।');
        $this->asSeller();
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'কেন?'])->assertSessionHasErrors('body');
        $this->asBuyer();
        $this->begin('আমি অন্য ক্রেতা')->assertSessionHasErrors('body');

        $this->signInAdmin(['support']);
        $this->get(route('admin.shop_chats.show', $chat))->assertOk()->assertSee('HisabDali এই মেসেজ বন্ধ রেখেছে।');
        $this->post(route('admin.shop_chats.let_again', $chat))->assertSessionHas('success');
        $this->asSeller();
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'ধন্যবাদ'])->assertSessionHasNoErrors();
    }

    public function test_a_warning_and_keeping_the_two_apart(): void
    {
        $chat = $this->reported();
        $admin = $this->signInAdmin(['support']);
        ChatReports::close(ShopChatReport::query()->sole(), 'warned', 'সতর্ক করেছি', (string) $admin->id);
        $before = $this->heard($this->owner['user'], 'chat.for_seller');
        $this->assertSame(2, $before);

        $this->asSeller();
        $this->post(route('panel.shop_chats.report', $chat), ['reason' => 'abuse'])->assertSessionHas('success');
        ChatReports::close(ShopChatReport::query()->where('side', 'seller')->sole(), 'apart', 'দুজনকে আলাদা রাখা হলো', (string) $admin->id);
        $this->post(route('panel.shop_chats.write', $chat), ['body' => 'কেন?'])->assertSessionHasErrors('body');
        $this->asBuyer();
        $this->begin('আমি অন্য ক্রেতা')->assertSessionHasNoErrors();
    }

    public function test_a_complaint_about_the_order_opens_its_talk(): void
    {
        $this->asBuyer($this->buyer);
        $this->add('1');
        $part = $this->place(160)->parts()->sole();
        $this->begin('কোথায় আছে?', ['listing' => null, 'order' => $part->number])->assertSessionHasNoErrors();
        $this->begin('পণ্য নিয়ে কথা')->assertSessionHasNoErrors();
        [$about, $other] = [ShopChat::query()->where('kind', 'order')->sole(), ShopChat::query()->where('kind', 'listing')->sole()];
        $complaint = Complaints::openForOrder($part, 'not_come', 'এখনো আসেনি ভাই', [], (string) $this->buyer->id);

        $this->signInAdmin(['support']);
        $this->get(route('admin.complaints.show', $complaint->number))->assertOk()->assertSee(route('admin.shop_chats.show', $about), false);
        $this->get(route('admin.shop_chats.show', $about))->assertOk()->assertSee('কোথায় আছে?');
        $this->get(route('admin.shop_chats.show', $other))->assertNotFound();
        $this->assertSame(1, $this->reads());

        // It stays as long as the complaint is open, also when the account goes.
        ShopChats::forget((string) $this->buyer->id);
        $this->assertModelExists($about);
        $this->assertModelMissing($other);
        Complaints::solve($complaint, (string) $this->buyer->id);
        ShopChats::run();
        $this->assertModelMissing($about);
    }

    public function test_the_rules_and_who_may_do_what(): void
    {
        $chat = $this->reported();
        $this->signInAdmin(['content']);
        $this->get(route('admin.shop_chats.index'))->assertForbidden();
        $this->get(route('admin.shop_chats.show', $chat))->assertForbidden();

        ChatSettings::fake(null);
        $form = ['enabled' => '1', 'contacts' => 'hide', 'per_minute' => '৫', 'new_per_day' => '১০', 'keep_months' => '৬', 'poll_seconds' => '১৫'];
        $this->signInAdmin(['support']);
        $this->put(route('admin.shop_chats.settings.save'), $form)->assertForbidden();
        $this->signInAdmin();
        $this->get(route('admin.shop_chats.settings'))->assertOk();
        $this->put(route('admin.shop_chats.settings.save'), ['contacts' => 'maybe', 'per_minute' => '0'] + $form)->assertSessionHasErrors(['contacts', 'per_minute']);
        $this->put(route('admin.shop_chats.settings.save'), $form)->assertSessionHasNoErrors();
        ChatSettings::fake(null);
        $this->assertSame([true, 'hide', false, 5, 6, 15], array_map(ChatSettings::get(...), ['enabled', 'contacts', 'check_words', 'per_minute', 'keep_months', 'poll_seconds']));
        foreach ([route('admin.shop_chats.settings'), route('admin.shop_chats.index'), route('admin.shop_chats.show', $chat)] as $url) {
            $this->withSession(['locale' => 'en']);
            $this->assertStringNotContainsString('shop_chat.', strip_tags((string) $this->get($url)->assertOk()->getContent()), $url);
        }
    }
}
