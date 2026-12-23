<?php

namespace App\Modules\ServiceWarranty\Tests;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceWarranty\Models\GoodsLine;
use App\Modules\ServiceWarranty\Models\GoodsList;
use App\Modules\ServiceWarranty\Support\Goods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M81.13 The list of goods: both write, both agree, then it is fixed; no work without it where it is needed; looking the goods over at the end. Added by hand (batch 24). */
class GoodsTest extends TestCase
{
    use RefreshDatabase, WarrantyTestSetup;

    private function need(): void
    {
        $this->item->category->forceFill(['goods_list' => true])->save();
    }

    /** @param array<string, mixed> $data */
    private function mineGoods(string $what, ServiceBooking $b, array $data = [], ?string $line = null)
    {
        return $this->post(route('services.goods.'.$what, array_filter([$b->number, $line])), $data);
    }

    /** @param array<string, mixed> $data */
    private function theirs(string $what, ServiceBooking $b, array $data = [], ?string $line = null)
    {
        return $this->post(route('panel.service_goods.'.$what, array_filter([$b->number, $line])), $data);
    }

    private function agreed(ServiceBooking $b): GoodsList
    {
        $list = Goods::add($this->buyer, $b->number, [['name' => 'ফ্রিজ', 'quantity' => 1, 'value_paisa' => 3000000], ['name' => 'চেয়ার', 'quantity' => 6]]);
        Goods::agree($this->buyer, $b->number, $list->version);

        return Goods::agree($this->cool->business->owner, $b->number, $list->version, (string) $this->cool->business_id, 'রহিম')->refresh();
    }

    public function test_the_flag_goes_from_the_option_to_the_kind(): void
    {
        $b = $this->job();
        $this->assertFalse(Goods::needed($b));
        $this->need();
        $this->assertTrue(Goods::needed($b->fresh()));
        $b->option->forceFill(['goods_list' => false])->save();
        $this->assertFalse(Goods::needed($b->fresh()));
    }

    public function test_both_write_and_agree_and_then_it_is_fixed(): void
    {
        $b = $this->job();
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_warranty.goods.make'));
        $this->mineGoods('add', $b, ['goods_many' => "ফ্রিজ\n\n- চেয়ার ৬টা\nটিভি ৩২\nBox x 4\nবইয়ের কার্টন, ১২ টি"])->assertSessionHasNoErrors();
        $this->assertSame([['ফ্রিজ', 1], ['চেয়ার', 6], ['টিভি ৩২', 1], ['Box', 4], ['বইয়ের কার্টন', 12]], GoodsLine::query()->orderBy('position')->get()->map(fn ($l) => [$l->name, $l->quantity])->all());
        $this->mineGoods('add', $b, ['goods_name' => 'আলমারি', 'goods_quantity' => '২', 'goods_state' => 'marked', 'goods_note' => 'ডান পাশে দাগ', 'goods_value' => '১৫,০০০', 'goods_photo' => $this->picture()])->assertSessionHasNoErrors();
        $line = GoodsLine::query()->where('name', 'আলমারি')->sole();
        $this->assertSame([2, 1500000, 'marked', 'buyer'], [$line->quantity, $line->value_paisa, $line->state, $line->side]);
        $this->get(route('services.goods.photo', [$b->number, $line->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->mineGoods('remove', $b, [], (string) GoodsLine::query()->where('name', 'Box')->value('id'))->assertSessionHasNoErrors();
        $seen = GoodsList::query()->sole()->version;
        $this->mineGoods('agree', $b, ['version' => $seen])->assertSessionHasNoErrors();
        $this->assertNotNull(GoodsList::query()->sole()->buyer_agreed_at);

        // The provider writes one more: the buyer's yes was to another list.
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('আলমারি')->assertSee(__('service_warranty.goods.other_agreed'));
        $this->get(route('panel.service_goods.photo', [$b->number, $line->id]))->assertOk();
        $this->theirs('add', $b, ['goods_name' => 'খাট', 'goods_quantity' => '1', 'goods_state' => 'broken', 'goods_value' => '99'])->assertSessionHasNoErrors();
        $list = GoodsList::query()->sole();
        $this->assertSame([null, $seen + 1, null], [$list->buyer_agreed_at, $list->version, GoodsLine::query()->where('name', 'খাট')->sole()->value_paisa]);
        $this->theirs('agree', $b, ['version' => $seen, 'person' => 'রহিম মিয়া'])->assertSessionHasErrors('goods');
        $this->theirs('agree', $b, ['version' => $list->version])->assertSessionHasErrors('person');
        $this->theirs('agree', $b, ['version' => $list->version, 'person' => 'রহিম মিয়া'])->assertSessionHasNoErrors();
        $this->assertFalse($list->refresh()->isAgreed());
        $this->asBuyer();
        $this->mineGoods('agree', $b, ['version' => (string) $list->version])->assertSessionHasNoErrors();
        $this->assertSame([GoodsList::AGREED, 'রহিম মিয়া'], [$list->refresh()->state, $list->provider_person]);

        // From now on nothing changes.
        $this->mineGoods('add', $b, ['goods_many' => 'আরও একটা'])->assertSessionHasErrors('goods');
        $this->mineGoods('remove', $b, [], (string) $line->id)->assertSessionHasErrors('goods');
        $this->asProvider();
        $this->theirs('add', $b, ['goods_many' => 'আরও একটা'])->assertSessionHasErrors('goods');
        $this->assertSame(6, GoodsLine::query()->count());
        $this->get(route('panel.service_goods.paper', $b->number))->assertOk()->assertSee('রহিম মিয়া')->assertSee(__('service_warranty.goods.law'))->assertSee(__('service_warranty.goods.paper.sign_buyer'))->assertSee(__('service_warranty.goods.paper.sign_provider'))->assertDontSee('01755667788')->assertDontSee('০১৭৫৫৬৬৭৭৮৮');
    }

    public function test_a_move_does_not_begin_without_an_agreed_list_and_the_code_is_not_used_up(): void
    {
        $this->need();
        $b = $this->job('on_the_way');
        $this->at('2026-12-28 11:10');
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_warranty.goods.needed'));
        $code = $this->code($b, JobCode::START);
        $this->work('start', $b, ['code' => $code])->assertSessionHasErrors('job');
        $this->work('start', $b, ['why' => 'no_code'])->assertSessionHasErrors('job');
        $this->assertSame([ServiceBooking::ON_THE_WAY, $code], [$b->refresh()->state, $this->code($b, JobCode::START)]);
        $list = Goods::add($this->buyer, $b->number, [['name' => 'ফ্রিজ', 'quantity' => 1]]);
        Goods::agree($this->buyer, $b->number, $list->version);
        $this->work('start', $b, ['code' => $code])->assertSessionHasErrors('job');
        Goods::agree($this->cool->business->owner, $b->number, $list->version, (string) $this->cool->business_id, 'রহিম');
        $this->work('start', $b, ['code' => $code])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::STARTED, true], [$b->refresh()->state, $list->refresh()->start_code]);
        $this->assertNotNull($list->started_at);
    }

    public function test_a_free_visit_needs_no_list(): void
    {
        $b = $this->job('done');
        $this->need();
        $visit = $this->visited($this->accept($this->claim($b)));
        $this->assertSame([ServiceBooking::DONE, 0], [$visit->state, GoodsList::query()->count()]);
    }

    public function test_the_buyer_looks_the_goods_over_once_and_complains_about_what_is_broken(): void
    {
        $this->need();
        $b = $this->job();
        $list = $this->agreed($b);
        [$id, $by] = [(string) $this->cool->business_id, $this->cool->business->owner];
        $this->at('2026-12-28 10:30');
        Jobs::depart($id, $b->number, $by);
        $this->at('2026-12-28 11:10');
        Jobs::start($id, $b->number, $by, ['why' => 'no_phone']);
        $this->assertFalse($list->refresh()->start_code);
        [$fridge, $chairs] = $list->lines->modelKeys();
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_warranty.goods.check_note'));
        $this->mineGoods('check', $b, ['results' => [$fridge => ['result' => 'arrived']]])->assertSessionHasErrors('results');
        $this->assertNull(GoodsLine::query()->find($fridge)->result);
        $this->mineGoods('complain', $b)->assertSessionHasErrors('goods');
        $this->mineGoods('check', $b, ['results' => [$fridge => ['result' => 'broken', 'note' => 'দরজা ভেঙেছে'], $chairs => ['result' => 'arrived']]])->assertSessionHasNoErrors();
        $this->mineGoods('check', $b, ['results' => [$fridge => ['result' => 'arrived'], $chairs => ['result' => 'arrived']]])->assertSessionHasNoErrors();
        $this->assertSame('broken', GoodsLine::query()->find($fridge)->result);
        $this->assertSame(1, $this->title($by->id, __('service_warranty.notice.provider.goods_bad.title', [], 'bn')));
        $this->mineGoods('complain', $b, ['complain_words' => 'ওঠানোর সময় পড়ে গেছে'])->assertRedirect();
        $c = Complaint::query()->sole();
        $body = $c->messages()->sole()->body;
        $this->assertSame('damage', $c->kind);
        foreach (['ফ্রিজ', 'দরজা ভেঙেছে', '৳৩০,০০০', 'ওঠানোর সময় পড়ে গেছে'] as $word) {
            $this->assertStringContainsString($word, $body);
        }
        $this->assertStringNotContainsString('চেয়ার', $body);
        $this->mineGoods('complain', $b)->assertRedirect(route('complaints.show', $c->number));
        $this->assertSame(1, Complaint::query()->count());
        $this->get(route('services.goods.paper', $b->number))->assertOk()->assertSee('দরজা ভেঙেছে');
    }

    public function test_another_provider_gets_the_things_but_not_the_yes(): void
    {
        $b = $this->job();
        $old = $this->agreed($b);
        $old->lines[0]->forceFill(['photo_path' => 'platform/service_bookings/x.jpg'])->save();
        BookingPhotos::disk()->put('platform/service_bookings/x.jpg', 'x');
        Bookings::callOff((string) $this->cool->business_id, $b->number, $this->cool->business->owner, 'ill');
        Bookings::pick($this->buyer, $b->number, $this->cold->slug, '2026-12-28', '11-13');
        Bookings::confirm((string) $this->cold->business_id, $b->number, $this->cold->business->owner);
        $this->assertNull(Goods::of($b->refresh()));
        $new = Goods::add($this->buyer, $b->number, [['name' => 'টেবিল', 'quantity' => 1]]);
        $this->assertSame([3, false, (string) $this->cold->business_id], [$new->lines->count(), $new->isAgreed(), (string) $new->business_id]);
        // The picture of the copied line stays with the old list.
        Goods::remove($this->buyer, $b->number, (string) $new->lines[0]->id);
        $this->assertTrue(BookingPhotos::disk()->exists('platform/service_bookings/x.jpg'));
        $this->assertTrue($old->refresh()->isAgreed());
        // The one that is out of it can neither read nor write it.
        $this->asProvider();
        $this->theirs('add', $b, ['goods_many' => 'খাট'])->assertSessionHasErrors('booking');
        $this->get(route('panel.service_goods.paper', $b->number))->assertNotFound();
    }

    public function test_other_people_find_nothing_and_a_worker_without_the_right_writes_nothing(): void
    {
        $b = $this->job();
        $list = $this->agreed($b);
        $line = (string) $list->lines[0]->id;
        $this->asBuyer(User::factory()->create());

        foreach (['add' => ['goods_many' => 'খাট'], 'agree' => ['version' => 2], 'check' => ['results' => [$line => ['result' => 'arrived']]], 'complain' => []] as $what => $data) {
            $this->mineGoods($what, $b, $data)->assertNotFound();
        }

        $this->get(route('services.goods.paper', $b->number))->assertNotFound();
        $this->get(route('services.goods.photo', [$b->number, $line]))->assertNotFound();
        $this->asProvider($this->cold);
        $this->theirs('add', $b, ['goods_many' => 'খাট'])->assertNotFound();
        $this->get(route('panel.service_goods.paper', $b->number))->assertNotFound();
        $this->assertSame(2, GoodsLine::query()->count());
    }

    public function test_the_list_has_an_end_and_english_pages_have_every_word(): void
    {
        config(['hisabdali.services.warranty.goods_lines' => 3]);
        $this->need();
        $b = $this->job();
        $this->agreedDraft($b);
        try {
            Goods::add($this->buyer, $b->number, [['name' => 'a', 'quantity' => 1], ['name' => 'b', 'quantity' => 1]]);
            $this->fail('too many');
        } catch (BookingException $e) {
            $this->assertSame('service_warranty.errors.goods_many', $e->reason);
        }
        app()->setLocale('en');
        $this->buyer->forceFill(['locale' => 'en'])->save();
        $this->cool->business->owner->forceFill(['locale' => 'en'])->save();
        $clean = fn ($page) => $this->assertDoesNotMatchRegularExpression('/service_warranty\.[a-z_]+/', preg_replace('/(href|action|src)="[^"]*"/', '', $page->assertOk()->getContent()));
        $this->asBuyer();
        $clean($this->get(route('services.booking', $b->number))->assertSee('I agree'));
        $clean($this->get(route('services.goods.paper', $b->number))->assertSee('Draft'));
        $this->asProvider();
        $clean($this->get(route('panel.service_bookings.show', $b->number))->assertSee('I agree'));
        $this->signInAdmin();
        $clean($this->get(route('admin.service_board.show', $b->number))->assertSee('List of goods'));
    }

    private function agreedDraft(ServiceBooking $b): GoodsList
    {
        return Goods::add($this->buyer, $b->number, [['name' => 'Fridge', 'quantity' => 1], ['name' => 'Chair', 'quantity' => 6]]);
    }
}
