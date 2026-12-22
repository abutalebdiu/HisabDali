<?php

namespace App\Modules\Disputes\Tests;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Support\OrderReturnException;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** M20.02 The steps of a dispute: how it starts, both sides, the decision, the appeal, goods going back, who may do what, and every page in both languages. Added by hand (batch 16). */
class DisputeFlowTest extends TestCase
{
    use DisputeTestSetup, RefreshDatabase;

    public function test_when_a_dispute_can_start(): void
    {
        $order = $this->atDoor();
        $form = route('shop.order.dispute', [$order->shopOrder->number, $order->number]);
        $this->assertSame('nothing_first', Disputes::whyNot($order));
        $this->get($form)->assertRedirect()->assertSessionHasErrors('order');
        $this->get(route('shop.order', $order->shopOrder->number))->assertOk()->assertDontSee(__('dispute.buyer.offer'));

        // A return under way first runs its course; late ones do not.
        $return = OrderReturns::ask($order, [$this->lineOf($order) => 1000], 'wrong', null, null);
        $this->assertSame('return_open', Disputes::whyNot($order));
        $this->travel(47)->hours();
        $this->assertFalse(OrderReturns::isLate($return));
        $this->travel(2)->hours();
        $this->assertNull(Disputes::whyNot($order));
        OrderReturns::agree($return, null, null);
        $this->assertSame('return_open', Disputes::whyNot($order));
        $this->travel(8)->days();
        $this->assertSame(Dispute::FROM_LATE, Disputes::basis($order)['source']);
        OrderReturns::refuse($return, 'পণ্য আসেনি', null);
        $this->assertSame(Dispute::FROM_REFUSED, Disputes::basis($order)['source']);
        $this->get(route('shop.order', $order->shopOrder->number))->assertOk()->assertSee(__('dispute.buyer.offer'));
        $this->travel(8)->days();
        $this->assertSame('nothing_first', Disputes::whyNot($order));

        // A complaint: the seller answers first, unless the buyer asked HisabDali to look.
        $complaint = Complaints::openForOrder($order->fresh(), 'less', 'ওজনে কম', [], (string) $this->buyer->id);
        $this->assertSame('seller_first', Disputes::whyNot($order));
        Complaints::askHelp($complaint, null);
        $this->get(route('complaints.show', $complaint->number))->assertOk()->assertSee(__('dispute.buyer.offer'));
        $this->get($form)->assertOk()->assertSee('৳৬০০')->assertSee('মসুর ডাল');
        $this->askFor($order, ['wants' => 'part'])->assertSessionHasErrors('wants_amount');
        $this->askFor($order, ['wants' => 'nothing'])->assertSessionHasErrors('wants');
        $this->askFor($order, ['body' => 'হ'])->assertSessionHasErrors('body');
        $this->assertSame(0, Dispute::query()->count());
        $dispute = $this->dispute($order, ['wants' => 'return', 'lines' => [$this->lineOf($order) => '১.৫']]);
        $this->assertSame([[$this->lineOf($order) => 1500], Dispute::FROM_COMPLAINT, 'DS-'.now('Asia/Dhaka')->format('y').'-000001'], [$dispute->lines, $dispute->source, $dispute->number]);

        // The complaint goes on as this dispute.
        $complaint->refresh();
        $this->assertSame([Complaint::DECIDED, 'dispute', 'dispute', true, false], [$complaint->state, $complaint->result, Complaints::whyNot($order), Complaints::holds($order), Complaints::mayReopen($complaint)]);
        $this->get(route('complaints.show', $complaint->number))->assertOk()->assertSee($dispute->number);
        try {
            Complaints::reopen($complaint, Complaint::SUPPORT, 'আবার দেখি', null);
            $this->fail('Opened again beside the dispute.');
        } catch (ComplaintException $e) {
            $this->assertSame('dispute', $e->reason);
        }
        $this->askFor($order)->assertSessionHasErrors('dispute');
        $this->assertSame(1, Dispute::query()->count());
        ShopRules::fake(['door_code' => false, 'wrong_days' => 60]);
        try {
            OrderReturns::ask($order, [$this->lineOf($order) => 1000], 'wrong', null, null);
            $this->fail('A return beside an open dispute.');
        } catch (OrderReturnException $e) {
            $this->assertSame('dispute', $e->reason);
        }

        // Taken back: the same complaint does not start another one.
        $this->asBuyer($this->buyer);
        $this->post(route('disputes.withdraw', $dispute->number))->assertSessionHasNoErrors();
        $this->assertSame([Dispute::WITHDRAWN, false, 'nothing_first'], [$dispute->refresh()->state, Complaints::holds($order), Disputes::whyNot($order)]);
    }

    public function test_goods_go_back_by_decision_and_the_seller_cannot_say_no(): void
    {
        $order = $this->atDoor();
        $return = $this->refused($order);
        $dispute = $this->answered($this->dispute($order, ['wants' => 'return']));
        $this->asAdmin(['support']);
        $this->decide($dispute, 'part', ['amount' => '10'])->assertForbidden();
        $this->decide($dispute, 'return')->assertSessionHasErrors('way_back_by');
        $this->decide($dispute, 'return', ['way_back_by' => 'seller'])->assertSessionHasNoErrors();
        $this->asSeller();
        $this->post(route('panel.disputes.agree', $dispute->number))->assertSessionHasNoErrors();
        $return->refresh();
        $this->assertSame([Dispute::DONE, OrderReturn::AGREED, 'seller', (string) $dispute->id], [$dispute->refresh()->state, $return->state, $return->way_back_by, (string) $return->dispute_id]);

        $this->get(route('panel.order_returns.show', $return))->assertOk()->assertSee(__('dispute.way_back.seller'))->assertDontSee(__('order_return.refuse_title'));
        $this->post(route('panel.order_returns.refuse', $return), ['reason' => 'তবু নেব না'])->assertSessionHas('error');
        $this->assertSame(OrderReturn::AGREED, $return->refresh()->state);
        $this->post(route('panel.order_returns.receive', $return), ['account_id' => $this->cash])->assertSessionHasNoErrors()->assertSessionHas('success');
        // 2 kg of 5: ৳220 back and two fifths of the commission.
        $this->assertSame([22000, 38000, 3300], [$return->refresh()->refund_paisa, $this->inBooks($this->cash), $this->balance()]);
    }

    public function test_a_return_made_by_a_decision_and_never_sent_can_be_refused_later(): void
    {
        $order = $this->atDoor();
        $this->complained($order, 'damaged');
        $dispute = $this->dispute($order, ['wants' => 'return']);
        Disputes::give($dispute, $this->ownerId);
        $return = OrderReturns::current($order);
        // Nothing was named, so all five kilos.
        $this->assertSame(['damaged', '5.000', 'seller'], [$return->reason, (string) $return->lines->sole()->qty, $return->way_back_by]);
        $this->assertSame('return_open', Disputes::whyNot($order));
        $this->travel(8)->days();
        $this->assertSame(Dispute::FROM_LATE, Disputes::basis($order)['source']);
        $this->assertSame(OrderReturn::REFUSED, OrderReturns::refuse($return, 'ক্রেতা পাঠাননি', null)->state);
    }

    public function test_an_appeal_is_decided_by_another_admin_and_is_the_last_word(): void
    {
        $order = $this->online();
        $this->refused($order);
        $dispute = $this->dispute($order);
        $first = $this->asAdmin();
        $this->get(route('admin.disputes.show', $dispute->number))->assertOk()->assertDontSee(__('dispute.admin.decide_do'));
        $this->decide($dispute, 'nothing')->assertSessionHas('error');
        $this->travel(48)->hours();
        $this->assertSame(1, Disputes::run()['passed_on']);
        $this->assertSame([Dispute::SUPPORT, 1], [$dispute->refresh()->state, $this->heard((string) $first->id, 'dispute.for_support')]);
        $this->asSeller();
        $this->post(route('panel.disputes.appeal', $dispute->number), ['body' => 'এখনই আপত্তি'])->assertSessionHas('error');

        $this->backTo($first);
        $this->decide($dispute, 'nothing', ['note' => 'প্রমাণ নেই'])->assertSessionHasNoErrors();
        $this->assertFalse(Disputes::mayAppeal($dispute->refresh(), 'seller'));
        $this->asBuyer($this->buyer);
        $this->get(route('disputes.show', $dispute->number))->assertOk()->assertSee('প্রমাণ নেই')->assertSee(__('dispute.appeal.no'));
        $this->post(route('disputes.appeal', $dispute->number), ['body' => 'ছবি দেখুন, স্পষ্ট পোকা'])->assertSessionHasNoErrors();
        $this->assertSame([Dispute::APPEAL, 'buyer', 'nothing', (string) $first->id], [$dispute->refresh()->state, $dispute->appeal_side, $dispute->first_decision, (string) $dispute->first_decided_by]);

        // Nobody else may decide money: the first one can. With another one there, not any more.
        PlatformAdmin::query()->where('user_id', '!=', $first->id)->update(['status' => 'suspended']);
        $this->travel(73)->hours();
        $this->assertSame([1, 0], [Disputes::run()['undecided'], Disputes::run()['undecided']]);
        $second = $this->asAdmin(['finance']);
        $this->backTo($first);
        $this->decide($dispute, 'part', ['amount' => '50'])->assertSessionHas('error');
        $this->assertSame(Dispute::APPEAL, $dispute->refresh()->state);
        $this->backTo($second);
        $this->decide($dispute, 'return', ['way_back_by' => 'buyer'])->assertForbidden();
        $this->decide($dispute, 'part', ['amount' => '50', 'note' => 'ছবিতে পোকা দেখা যায়'])->assertSessionHasNoErrors();
        // Final at once: no second appeal.
        $this->assertSame([Dispute::DONE, 5000, 55000], [$dispute->refresh()->state, $dispute->given_paisa, $this->hold($order)->left()]);
        $this->asBuyer($this->buyer);
        $this->post(route('disputes.appeal', $dispute->number), ['body' => 'আবার আপত্তি'])->assertSessionHasErrors('dispute');
        $this->get(route('disputes.show', $dispute->number))->assertOk()->assertSee('৳৫০')->assertSee(__('dispute.first_decision'));
    }

    private function backTo(User $admin): void
    {
        $this->actingAs($admin, 'admin');
        $this->freshAccess();
    }

    public function test_hisabdali_starts_one_from_a_complaint(): void
    {
        $order = $this->atDoor();
        $complaint = Complaints::openForOrder($order->fresh(), 'damaged', 'পোকা ধরা', [], (string) $this->buyer->id);
        $this->asAdmin(['support']);
        $page = route('admin.complaints.show', $complaint->number);
        $this->get($page)->assertOk()->assertDontSee(__('dispute.admin.open'));
        Complaints::take($complaint, (string) auth('admin')->id());
        $this->get($page)->assertOk()->assertSee(__('dispute.admin.open'));
        $this->post(route('admin.disputes.open', $complaint->number), ['wants' => 'part', 'wants_amount' => '700', 'body' => 'ক্রেতা টাকা চান'])->assertSessionHasErrors('wants_amount');
        $this->post(route('admin.disputes.open', $complaint->number), ['wants' => 'part', 'wants_amount' => '১০০', 'body' => 'ক্রেতা টাকা চান'])->assertSessionHasNoErrors()->assertRedirect();
        $dispute = $this->newest();
        $this->assertSame(['support', 10000, (string) $complaint->id], [$dispute->opened_side, $dispute->wants_paisa, (string) $dispute->complaint_id]);
        $this->assertSame([1, 1], [$this->heard($this->ownerId, 'dispute.for_seller'), $this->heard((string) $this->buyer->id, 'dispute.for_buyer')]);
        $this->get($page)->assertOk()->assertSee($dispute->number)->assertDontSee(__('dispute.admin.open'));
        $this->asAdmin(['finance']);
        $this->post(route('admin.disputes.open', $complaint->number), ['wants' => 'all', 'body' => 'আবার চাই'])->assertForbidden();
        $this->asAdmin(['content']);
        $this->get(route('admin.disputes.index'))->assertForbidden();
    }

    public function test_words_pictures_and_notes_and_who_sees_them(): void
    {
        $order = $this->atDoor();
        $this->refused($order);
        $picture = fn () => UploadedFile::fake()->image('p.jpg', 300, 200);
        $this->askFor($order, ['photos' => [$picture(), $picture(), $picture(), $picture()]])->assertSessionHasErrors('photos');
        $this->askFor($order, ['photos' => [UploadedFile::fake()->create('x.pdf', 10)]])->assertSessionHasErrors('photos.0');
        $dispute = $this->dispute($order, ['photos' => [$picture(), $picture()]]);
        $files = fn () => count(ComplaintPhotos::disk()->allFiles('platform/complaints'));
        $this->assertSame(2, $files());
        $photo = (string) $dispute->messages()->first()->photos()->first()->id;
        $this->get(route('disputes.photo', [$dispute->number, $photo]))->assertOk();
        // Refused after the pictures were kept: they go again.
        $this->askFor($order, ['photos' => [$picture()]])->assertSessionHasErrors('dispute');
        $this->assertSame(2, $files());

        $this->asSeller();
        $this->get(route('panel.disputes.photo', [$dispute->number, $photo]))->assertOk();
        $this->post(route('panel.disputes.write', $dispute->number), ['body' => 'আমার ছবি', 'photos' => [$picture()]])->assertSessionHasNoErrors();
        $this->asAdmin(['support']);
        $this->post(route('admin.disputes.write', $dispute->number), ['body' => 'গোপন কথা ভেতরে', 'own_note' => '1', 'photos' => [$picture()]])->assertSessionHasNoErrors();
        $this->post(route('admin.disputes.write', $dispute->number), ['body' => 'আরও ছবি দিন'])->assertSessionHasNoErrors();
        $this->get(route('admin.disputes.show', $dispute->number))->assertOk()->assertSee('গোপন কথা ভেতরে');
        $secret = (string) $dispute->messages()->where('action', 'note')->sole()->photos()->sole()->id;

        $this->asBuyer($this->buyer);
        $this->get(route('disputes.show', $dispute->number))->assertOk()->assertDontSee('গোপন কথা ভেতরে')->assertSee('আরও ছবি দিন')->assertSee('আমার ছবি');
        $this->get(route('disputes.photo', [$dispute->number, $secret]))->assertNotFound();
        $this->post(route('disputes.write', $dispute->number), ['body' => 'এই যে দেখুন'])->assertSessionHasNoErrors();
        $this->assertSame(Dispute::SUPPORT, $dispute->refresh()->state);

        // Somebody else, and nobody at all.
        $this->asBuyer();
        $this->get(route('disputes.show', $dispute->number))->assertNotFound();
        $this->post(route('disputes.got', $dispute->number))->assertNotFound();
        $this->visitor();
        $this->get(route('disputes.show', $dispute->number))->assertNotFound();
        $this->get(route('shop.order.dispute', [$order->shopOrder->number, $order->number]))->assertNotFound();
        $this->seller();
        $this->get(route('panel.disputes.show', $dispute->number))->assertNotFound();
        $this->get(route('panel.disputes.index'))->assertOk()->assertDontSee($dispute->number);
    }

    public function test_what_staff_may_do(): void
    {
        $order = $this->atDoor();
        $this->refused($order);
        $dispute = $this->dispute($order);
        $this->visitor();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.disputes.show', $dispute->number))->assertOk()->assertDontSee(__('dispute.panel.give_do'));
        $this->post(route('panel.disputes.give', $dispute->number))->assertForbidden();
        $this->post(route('panel.disputes.write', $dispute->number), ['body' => 'কর্মচারীর কথা'])->assertSessionHasNoErrors();
        $this->visitor();
        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.disputes.write', $dispute->number), ['body' => 'শুধু দেখি'])->assertForbidden();
    }

    public function test_a_visitor_without_an_account_can_ask_too(): void
    {
        $this->visitor();
        $this->add('5');
        $order = $this->bring($this->place(600)->parts()->withoutGlobalScope('business')->sole(), $this->cash);
        OrderReturns::refuse(OrderReturns::ask($order, [$this->lineOf($order) => 1000], 'wrong', null, null), 'না', null);
        $this->post(route('shop.order.dispute.store', [$order->shopOrder->number, $order->number]), ['wants' => 'all', 'body' => 'ভুল পণ্য'])->assertSessionHasNoErrors();
        $dispute = $this->newest();
        $this->assertNull($dispute->user_id);
        $this->get(route('disputes.show', $dispute->number))->assertOk()->assertSee($dispute->number);
    }

    public function test_the_admin_sets_the_time_limits(): void
    {
        $url = route('admin.disputes.settings');
        $this->asAdmin(['operations']);
        $this->get($url)->assertOk()->assertSee('৪৮');
        $this->put($url, DisputeSettings::all())->assertForbidden();
        $this->asAdmin();
        $this->put($url, array_replace(DisputeSettings::all(), ['answer_hours' => '০']))->assertSessionHasErrors('answer_hours');
        $this->put($url, array_replace(DisputeSettings::all(), ['answer_hours' => '২৪', 'appeal_days' => '০']))->assertSessionHasNoErrors();
        DisputeSettings::fake(null);
        $this->assertSame([24, 0, 72], [DisputeSettings::get('answer_hours'), DisputeSettings::get('appeal_days'), DisputeSettings::get('decide_hours')]);
    }

    public function test_every_page_has_its_words_in_both_languages(): void
    {
        $order = $this->online();
        $this->refused($order);
        $clean = function (string $url) {
            $html = $this->get($url)->assertOk()->getContent();
            foreach (['dispute.', 'order_return.', 'complaint.'] as $file) {
                $this->assertDoesNotMatchRegularExpression('/(?<![\w\/.-])'.preg_quote($file, '/').'[a-z_]+\.[a-z_.]+/', strip_tags($html), $url);
            }
            app()->getLocale() !== 'en' || $this->assertDoesNotMatchRegularExpression('/[ক-হ]{3,}[^<]*(বিরোধ|সিদ্ধান্ত|আপত্তি)/u', '', $url);
        };
        $dispute = null;

        foreach (['bn', 'en'] as $locale) {
            $as = function (string $who) use ($locale) {
                match ($who) {
                    'buyer' => $this->asBuyer($this->buyer), 'seller' => $this->asSeller(), default => $this->asAdmin()
                };
                $this->withSession(['locale' => $locale]);
            };

            if ($dispute === null) {
                $as('buyer');
                $clean(route('shop.order.dispute', [$order->shopOrder->number, $order->number]));
                $dispute = $this->dispute($order, ['wants' => 'part', 'wants_amount' => '100']);
            }

            foreach ([Dispute::SELLER, Dispute::SUPPORT, Dispute::DECIDED, Dispute::APPEAL, Dispute::PAYING, Dispute::PAID, Dispute::CHECK, Dispute::DONE] as $state) {
                // Only for the look of the page.
                $money = in_array($state, [Dispute::PAYING, Dispute::PAID, Dispute::CHECK, Dispute::DONE], true);
                $dispute->refresh()->forceFill([
                    'state' => $state, 'decide_by' => now()->addDay(), 'decision' => $state === Dispute::SELLER ? null : 'part', 'decision_paisa' => 5000, 'decided_side' => 'support', 'decision_note' => 'কারণ',
                    'appeal_by' => now()->addDay(), 'money_by' => $money ? 'seller' : null, 'given_paisa' => $money ? 5000 : 0, 'pay_by' => now()->addDay(), 'confirm_by' => now()->addDay(), 'not_come_at' => now(),
                    'paid_at' => $money ? now() : null, 'paid_on' => $money ? now()->toDateString() : null, 'paid_how' => $money ? 'cash' : null, 'closed_at' => $state === Dispute::DONE ? now() : null, 'closed_how' => $state === Dispute::DONE ? 'hold' : null,
                ])->save();
                $as('buyer');
                $clean(route('disputes.show', $dispute->number));
                $as('seller');
                $clean(route('panel.disputes.show', $dispute->number));
                $as('admin');
                $clean(route('admin.disputes.show', $dispute->number));
            }

            $as('buyer');
            $clean(route('shop.order', $order->shopOrder->number));
            $as('seller');
            foreach ([route('panel.disputes.index', ['status' => 'over']), route('panel.disputes.index', ['q' => 'DS-']), route('panel.seller_orders.show', $order)] as $url) {
                $clean($url);
            }
            $as('admin');
            foreach ([route('admin.disputes.index', ['status' => 'over']), route('admin.disputes.index', ['q' => 'DS-']), route('admin.disputes.settings'), route('admin.shop_orders.show', $order->number)] as $url) {
                $clean($url);
            }
        }

        // Words chosen by what is in the database, and the two files have the same keys.
        $bn = \Illuminate\Support\Arr::dot(require app_path('Modules/Disputes/lang/bn/dispute.php'));
        $en = \Illuminate\Support\Arr::dot(require app_path('Modules/Disputes/lang/en/dispute.php'));
        $this->assertSame([], array_merge(array_diff_key($bn, $en), array_diff_key($en, $bn)));
        $this->assertSame([], array_filter($en, fn ($text) => preg_match('/\p{Bengali}/u', $text)));
        $this->assertSame([], array_filter([...$bn, ...$en], fn ($text) => str_contains($text, '—')));
        $keys = [
            'states' => [Dispute::SELLER, Dispute::SUPPORT, Dispute::DECIDED, Dispute::APPEAL, Dispute::PAYING, Dispute::PAID, Dispute::CHECK, Dispute::DONE, Dispute::WITHDRAWN], 'what' => Dispute::DECISIONS, 'how' => Dispute::HOW,
            'sources' => [Dispute::FROM_REFUSED, Dispute::FROM_LATE, Dispute::FROM_COMPLAINT], 'settings.fields' => array_keys(DisputeSettings::EDITABLE),
        ];
        foreach ($keys as $group => $names) {
            $this->assertSame([], array_values(array_filter($names, fn ($n) => ! isset($bn[$group.'.'.$n]))), $group);
        }
        preg_match_all("/(?:self::close\(.*?'(\w+)', '\w+', |self::say\([^;]*?'(?:system|support|buyer|seller)', '(\w+)')/", (string) file_get_contents(app_path('Modules/Disputes/Support/Disputes.php')), $m);
        foreach (array_filter($m[2]) as $action) {
            $this->assertArrayHasKey('actions.'.$action, $bn);
        }
        foreach (array_keys(__('dispute.ends')) as $how) {
            $this->assertArrayHasKey('actions.end_'.$how, $bn);
        }
    }
}
