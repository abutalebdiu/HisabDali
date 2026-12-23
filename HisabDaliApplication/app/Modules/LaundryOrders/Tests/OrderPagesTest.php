<?php

namespace App\Modules\LaundryOrders\Tests;

use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPhoto;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryOrders\Support\Photos;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.01 The pages: taking in clothes, one order, changes, tags, receipt, finding a piece, pictures, rights. Added by hand (batch 27). */
class OrderPagesTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
        Storage::fake((string) \App\Modules\Sellers\Support\SellerSettings::get('paper_disk'));
    }

    /** @return array<string, mixed> 3 shirts and 2.5 kilos in 2 pieces, as the page sends them */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'name' => 'করিম মিয়া', 'mobile' => '০১৭১১০০০০৫৫', 'lines' => [
            ['what' => $this->shirt->getKey().':'.$this->washIron->getKey(), 'qty' => '৩', 'note' => 'কলারে দাগ'],
            ['what' => ':'.$this->kiloWash->getKey(), 'qty' => '২.৫', 'pieces' => '২'],
            ['what' => '', 'qty' => '1'],
        ], 'due_on' => '', 'due_time' => ''];
    }

    public function test_clothes_are_taken_in_with_bangla_digits(): void
    {
        $this->get(route('panel.laundry_orders.create'))->assertOk()->assertSee('শার্ট, ধোয়া ও ইস্ত্রি')->assertSee('৳৮০');
        $this->post(route('panel.laundry_orders.store'), $form = $this->form())->assertSessionHasNoErrors();
        $order = LaundryOrder::query()->sole();
        $this->assertSame([29000, '2026-12-26', 5], [$order->total_paisa, $order->due_on->toDateString(), $order->pieces()->count()]);
        $this->assertSame('+8801711000055', $order->party->mobile);
        $this->post(route('panel.laundry_orders.store'), $form)->assertRedirect(route('panel.laundry_orders.show', $order));
        $this->assertSame(1, LaundryOrder::query()->count());

        $this->get(route('panel.laundry_orders.show', $order))->assertOk()->assertSee('কলারে দাগ')->assertSee('১-৫')->assertSee('৳২৯০');
        $this->get(route('panel.laundry_orders.index'))->assertOk()->assertSee('করিম মিয়া')->assertDontSee('1711000055');
        foreach (['ready', 'today', 'delivered', 'cancelled'] as $tab) {
            $this->get(route('panel.laundry_orders.index', ['tab' => $tab]))->assertOk();
        }
        $this->get(route('panel.laundry_orders.index', ['q' => '১']))->assertOk()->assertSee('করিম মিয়া');
    }

    public function test_the_total_is_shown_and_nothing_is_written(): void
    {
        $url = route('panel.laundry_orders.create');
        $this->from($url)->post(route('panel.laundry_orders.store'), $this->form(['look' => '1']))->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('মোট হিসাব')->assertSee('৳২৯০')->assertSee('value="2026-12-26"', false)->assertSee('value="৩"', false);
        $this->assertSame([0, 1], [LaundryOrder::query()->count(), Party::query()->count()]);
        $this->from($url)->post(route('panel.laundry_orders.store'), $this->form(['more' => '1']))->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('name="lines[13][what]"', false)->assertSee('করিম মিয়া');
        $this->post(route('panel.laundry_orders.store'), $this->form(['lines' => []]))->assertSessionHasErrors('lines');
        $this->post(route('panel.laundry_orders.store'), $this->form(['name' => '', 'mobile' => '']))->assertSessionHasErrors('name');
        $this->post(route('panel.laundry_orders.store'), $this->form(['mobile' => '12']))->assertSessionHasErrors('mobile');
    }

    public function test_an_express_charge_is_asked_about_once(): void
    {
        LaundrySettings::save($this->laundry, ['express_rules' => [['id' => 'a', 'hours' => 24, 'type' => 'percent', 'value' => 5000]]]);
        $url = route('panel.laundry_orders.create');
        $form = $this->form(['express' => '1', 'due_on' => '2026-12-23', 'due_time' => '20:00']);
        $this->from($url)->post(route('panel.laundry_orders.store'), $form)->assertRedirect($url)->assertSessionHasErrors('express');
        $this->assertSame(0, LaundryOrder::query()->count());
        $this->get($url)->assertSee('জরুরি চার্জ (২৪ ঘণ্টার মধ্যে)')->assertSee('name="express_seen" value="14500"', false);
        $this->post(route('panel.laundry_orders.store'), ['express_seen' => '14500'] + $form)->assertSessionHasNoErrors();
        $this->assertSame([14500, 43500], [LaundryOrder::query()->sole()->express_paisa, LaundryOrder::query()->sole()->total_paisa]);
    }

    public function test_a_known_customer_can_have_the_same_again(): void
    {
        $order = $this->laundryOrder();
        $this->get(route('panel.laundry_orders.create', ['q' => 'রাশেদা']))->assertOk()->assertSee('…৬৭৭')->assertDontSee('1711556677');
        $this->get(route('panel.laundry_orders.create', ['party' => $this->rasheda->getKey()]))->assertOk()->assertSee('আগের মতো');
        $this->get(route('panel.laundry_orders.create', ['like' => $order->getKey()]))->assertOk()->assertSee('value="৩"', false)
            ->assertSee('value="'.$this->saree->getKey().':'.$this->dryWash->getKey().'" selected', false);
        $this->post(route('panel.laundry_orders.store'), $this->form(['name' => '', 'mobile' => '', 'party_id' => (string) $this->rasheda->getKey()]))->assertSessionHasNoErrors();
        $this->assertSame($this->rasheda->getKey(), LaundryOrder::query()->where('serial', 2)->sole()->party_id);
        $this->post(route('panel.laundry_orders.store'), $this->form(['mobile' => '01711556677']))->assertSessionHasErrors('same_person');
        $this->post(route('panel.laundry_orders.store'), $this->form(['mobile' => '01711556677', 'same_person' => '1']))->assertSessionHasNoErrors();
    }

    public function test_an_order_is_changed_and_called_off(): void
    {
        $order = $this->laundryOrder();
        $lines = $order->lines->map(fn ($l) => ['line_id' => $l->getKey(), 'qty' => $l->position === 0 ? '২' : '১', 'note' => ''])->all();
        $this->get(route('panel.laundry_orders.edit', $order))->assertOk()->assertSee('শাড়ি, ড্রাই ওয়াশ')->assertSee('value="2026-12-25"', false);
        $change = ['lines' => [...$lines, ['what' => $this->shirt->getKey().':'.$this->washIron->getKey(), 'qty' => '1']], 'due_on' => '2026-12-27', 'due_time' => '17:00', 'discount_type' => 'amount', 'discount_value' => '৪০', 'notes' => 'বিকালে আসবেন'];
        $this->from(route('panel.laundry_orders.edit', $order))->put(route('panel.laundry_orders.update', $order), $change + ['look' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(24000, $order->fresh()->total_paisa);
        $this->put(route('panel.laundry_orders.update', $order), $change)->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_orders.show', $order));
        $this->assertSame([20000, '2026-12-27', ['1-1', '1-2', '1-4', '1-5']], [$order->refresh()->total_paisa, $order->due_on->toDateString(), $order->pieces()->pluck('tag')->all()]);

        // Emptied: the line goes. Everything emptied is no order.
        $this->put(route('panel.laundry_orders.update', $order), ['lines' => [['line_id' => $lines[0]['line_id'], 'qty' => '0'], $lines[1]]])->assertSessionHasNoErrors();
        $this->assertSame(1, $order->lines()->count());
        $this->put(route('panel.laundry_orders.update', $order), ['lines' => [['line_id' => $lines[1]['line_id'], 'qty' => '']]])->assertSessionHasErrors('lines');

        $this->post(route('panel.laundry_orders.cancel', $order), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.laundry_orders.cancel', $order), ['reason' => 'কাপড় ফেরত নিয়েছেন'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->state);
        $this->get(route('panel.laundry_orders.show', $order))->assertOk()->assertSee('কাপড় ফেরত নিয়েছেন');
        $this->get(route('panel.laundry_orders.edit', $order))->assertRedirect(route('panel.laundry_orders.show', $order));
    }

    public function test_tags_carry_no_name_and_no_mobile_and_the_receipt_has_two_copies(): void
    {
        $order = $this->laundryOrder(null, ['notes' => 'শুধু দোকানের জন্য']);
        $html = $this->get(route('panel.laundry_orders.tags', $order))->assertOk()->assertSee('১-৪')->assertSee($this->laundry->name)->getContent();
        $this->assertStringNotContainsString('রাশেদা', $html);
        $this->assertStringNotContainsString('1711556677', $html);
        $this->assertSame(4, substr_count($html, '<svg'));
        $one = $this->get(route('panel.laundry_orders.tags', ['laundryOrder' => $order, 'size' => 'roll', 'piece' => $order->pieces[1]->getKey()]))->assertOk()->assertSee('50mm 30mm')->getContent();
        $this->assertSame(1, substr_count($one, '<svg'));

        $this->get(route('panel.laundry_orders.receipt', $order))->assertOk()->assertSee('গ্রাহকের কপি')->assertSee('দোকানের কপি')->assertDontSee('শর্ত');
        LaundrySettings::save($this->laundry, ['terms' => 'রসিদ সঙ্গে আনুন']);
        foreach (['a4', 'a5', 'thermal80'] as $paper) {
            $this->get(route('panel.laundry_orders.receipt', ['laundryOrder' => $order, 'paper' => $paper, 'copies' => 1]))->assertOk()->assertSee('রসিদ সঙ্গে আনুন')->assertDontSee('দোকানের কপি')->assertDontSee('শুধু দোকানের জন্য');
        }
    }

    public function test_a_tag_opens_its_piece(): void
    {
        $order = $this->laundryOrder();
        $this->put(route('panel.laundry_orders.notes', $order), ['notes' => [(string) $order->pieces[3]->getKey() => 'আঁচলে দাগ']])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_pieces.index'))->assertOk();
        $this->get(route('panel.laundry_pieces.index', ['q' => '১-৪']))->assertOk()->assertSee('শাড়ি, ড্রাই ওয়াশ')->assertSee('আঁচলে দাগ')->assertSee(route('panel.laundry_orders.show', $order));
        $this->get(route('panel.laundry_pieces.index', ['q' => '9-9']))->assertOk()->assertSee('কোনো কাপড় পাওয়া যায়নি');
        $this->get(route('panel.laundry_pieces.index', ['q' => '6677']))->assertOk()->assertSee('রাশেদা বেগম')->assertDontSee('1711556677');
        $this->get(route('panel.laundry_pieces.index', ['q' => 'কেউ না']))->assertOk()->assertSee('এমন কোনো অর্ডার পাওয়া যায়নি');
    }

    public function test_pictures_are_private_few_and_go_after_some_months(): void
    {
        $order = $this->laundryOrder();
        $add = fn (int $n) => $this->post(route('panel.laundry_orders.photos.store', $order), ['photos' => array_map(fn () => UploadedFile::fake()->image('a.jpg', 1600, 900), range(1, $n))]);
        $add(3)->assertSessionHasNoErrors();
        $add(3)->assertSessionHasErrors('photos');
        $this->post(route('panel.laundry_orders.photos.store', $order), ['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors();
        $this->assertSame([3, 3], [LaundryPhoto::query()->count(), count(Photos::disk()->allFiles('laundry'))]);
        $photo = LaundryPhoto::query()->first();
        $this->get($url = route('panel.laundry_orders.photos.show', [$order, $photo]))->assertOk();
        $this->assertSame(1280, getimagesizefromstring((string) Photos::disk()->get($photo->path))[0]);
        $this->get(route('panel.laundry_orders.photos.show', [$this->laundryOrder(), $photo]))->assertNotFound();
        $this->get(route('panel.laundry_orders.show', $order))->assertOk()->assertSee($url);
        $this->delete(route('panel.laundry_orders.photos.destroy', [$order, $photo]))->assertRedirect();
        $this->assertSame(2, count(Photos::disk()->allFiles('laundry')));

        Orders::cancel($order, 'ভুল', $this->laundryUserId);
        $this->laundryClock('2027-03-20 11:00');
        $this->assertSame(0, Photos::purge());
        $this->laundryClock('2027-03-25 11:00');
        $this->assertSame([2, 0], [Photos::purge(), count(Photos::disk()->allFiles('laundry'))]);

        // With the account of the owner.
        Photos::add($this->laundryOrder(null, ['due_on' => '2027-03-26']), [UploadedFile::fake()->image('b.jpg')], $this->laundryUserId);
        $this->laundry->forceFill(['status' => 'closed'])->save();
        DB::transaction(fn () => Photos::forget($this->laundryUserId));
        $this->assertSame([0, 0], [LaundryPhoto::query()->withoutGlobalScopes()->count(), count(Photos::disk()->allFiles('laundry'))]);
    }

    public function test_pictures_come_with_a_new_order(): void
    {
        $this->post(route('panel.laundry_orders.store'), $this->form(['photos' => [UploadedFile::fake()->image('a.jpg')]]))->assertSessionHasNoErrors();
        $this->assertSame(1, LaundryOrder::query()->sole()->photos()->count());
    }

    public function test_rights_and_another_laundry(): void
    {
        $order = $this->laundryOrder();
        $this->asLaundryStaff('data_entry');
        $this->get(route('panel.laundry_orders.create'))->assertOk()->assertDontSee('name="lines[0][price]"', false);
        $low = $this->form();
        $low['lines'][0]['price'] = '1';
        $this->post(route('panel.laundry_orders.store'), $low)->assertSessionHasErrors('lines.0.price');
        $this->get(route('panel.laundry_orders.edit', $order))->assertForbidden();
        $this->put(route('panel.laundry_orders.update', $order), [])->assertForbidden();
        $this->post(route('panel.laundry_orders.cancel', $order), ['reason' => 'x'])->assertForbidden();

        $this->asLaundryStaff('viewer');
        $this->get(route('panel.laundry_orders.show', $order))->assertOk();
        $this->get(route('panel.laundry_orders.create'))->assertForbidden();
        $this->post(route('panel.laundry_orders.store'), $this->form())->assertForbidden();

        $this->signInOwner('laundry');
        foreach (['show', 'tags', 'receipt', 'edit'] as $page) {
            $this->get(route('panel.laundry_orders.'.$page, $order))->assertNotFound();
        }
        $this->get(route('panel.laundry_pieces.index', ['q' => '1-1']))->assertOk()->assertDontSee('শার্ট');
        $this->post(route('panel.laundry_orders.store'), $this->form())->assertSessionHasErrors();
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        LaundrySettings::save($this->laundry, ['express_rules' => [['id' => 'a', 'hours' => 24, 'type' => 'percent', 'value' => 5000]]]);
        $order = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron, 2, ['price_paisa' => 2000]), $this->kilos('1.5')], ['express' => true, 'due_on' => '2026-12-24', 'due_time' => '09:30', 'discount_value' => '10', 'notes' => 'note']);
        Orders::setCarry($order, 5000);

        foreach (['bn', 'en'] as $locale) {
            foreach (['laundry_orders.index' => [], 'laundry_orders.create' => ['like' => $order->getKey()], 'laundry_orders.show' => $order, 'laundry_orders.edit' => $order, 'laundry_orders.tags' => $order, 'laundry_orders.receipt' => $order, 'laundry_pieces.index' => ['q' => '1-1']] as $page => $with) {
                $html = $this->withSession(['locale' => $locale])->get(route('panel.'.$page, $with))->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\blaundry_(orders|prices|garments|works)\.[a-z_]+/', strip_tags($html), $page.' '.$locale);
            }
        }

        $this->withSession(['locale' => 'en'])->get(route('panel.laundry_orders.show', $order))->assertSee('Shirt, Wash and iron')->assertSee('Blanket, Wash by the kilo')->assertSee('9:30 am');
    }

    public function test_money_taken_with_the_order(): void
    {
        $this->post(route('panel.laundry_orders.store'), $this->form(['account_id' => $this->laundryCash, 'paid' => '১০০']))->assertSessionHasNoErrors();
        $order = LaundryOrder::query()->sole();
        $this->assertFalse($order->isBilled());
        $this->assertSame([10000, 19000], [Bills::figures($order)['paid'], Bills::figures($order)['due']]);
        $this->assertSame(10000, $this->laundryBalance('1010'));

        // Paid whole at once by somebody without a mobile: the bill is there.
        $this->post(route('panel.laundry_orders.store'), $this->form(['mobile' => '', 'account_id' => $this->laundryCash, 'paid' => '', 'bill_now' => '1']))->assertSessionHasNoErrors();
        $order = LaundryOrder::query()->where('serial', 2)->sole();
        $this->assertTrue($order->isBilled());
        $this->assertSame(0, Bills::figures($order)['due']);

        // An advance of somebody without an account is refused, and the order with it.
        $this->post(route('panel.laundry_orders.store'), $this->form(['mobile' => '', 'account_id' => $this->laundryCash, 'paid' => '50']))->assertSessionHasErrors();
        $this->assertSame(2, LaundryOrder::query()->count());
    }
}
