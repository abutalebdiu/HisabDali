<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Models\Voucher;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPhoto;
use App\Modules\FurnitureOrders\Support\DueNews;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\FurnitureOrders\Support\OrderPhotos;
use App\Modules\FurnitureOrders\Support\OrderReport;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71.01 The pages of orders: forms in Bangla digits, who sees what, papers, pictures, figures, the notice. Added by hand (batch 42). */
class FurnitureOrderPagesTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrders();
    }

    private function to(string $name, mixed ...$with): string
    {
        return route('panel.furniture_orders.'.$name, ...$with);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function sent(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'quote' => '0', 'name' => 'নতুন গ্রাহক করিম', 'mobile' => '০১৮১১২২২৩৩৩', 'ready_on' => '2027-02-01', 'place' => 'বাড়ি ১২, মিরপুর', 'rows' => '0', 'paid' => '৫,০০০', 'account_id' => $this->cash,
            'pieces' => [['what' => 'আলমারি', 'qty' => '২', 'price' => '১৫,৫০০.৫০', 'length' => '৭', 'height' => '৬ ফুট ৭ ইঞ্চি', 'unit' => 'ft', 'wood' => 'সেগুন'], ['what' => '', 'qty' => '1', 'unit' => 'inch']], 'discount_value' => '১', 'discount_type' => 'amount'];
    }

    public function test_an_order_from_the_form_to_the_delivery(): void
    {
        $this->clean($this->get($this->to('create')));
        $sent = $this->sent();
        $this->post($this->to('store'), $sent)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($this->to('store'), $sent)->assertRedirect();
        $order = FurnitureOrder::query()->sole();
        $this->assertSame([3100000, 500000, 2], [$order->total_paisa, FurnitureMoney::figures($order)['paid'], $order->pieces->first()->qty]);
        $page = $this->clean($this->get($this->to('show', $order)))->assertSee('৬ ফুট ৭ ইঞ্চি')->assertDontSee('1811222333')->assertDontSee('১৮১১২২২৩৩৩');
        $page->assertSee('২৬,০০০');

        $this->post($this->to('step', $order), ['to' => 'making'])->assertRedirect($this->to('show', $order));
        $this->post($this->to('fits', $order), ['yes' => 1])->assertSessionHasNoErrors();
        $this->clean($this->get($this->to('edit', $order)))->assertSee('আলমারি');
        $piece = $order->pieces->first();
        $this->put($this->to('update', $order), ['pieces' => [['id' => (string) $piece->id, 'what' => 'আলমারি', 'qty' => '২', 'price' => '১৬০০০', 'unit' => 'ft']], 'discount_type' => 'amount', 'discount_value' => '', 'reason' => 'তাক বাড়ল', 'ready_on' => '2027-02-05'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(3200000, $order->fresh()->total_paisa);
        $this->clean($this->get($this->to('show', $order)))->assertSee('তাক বাড়ল');

        $this->clean($this->get($this->to('bill', $order)));
        $this->post($this->to('bill.save', $order), ['form_key' => (string) Str::uuid(), 'billed_on' => '2027-01-16', 'delivered' => 1, 'paid' => '৭০০০', 'account_id' => $this->cash])->assertSessionHasNoErrors()->assertRedirect($this->to('show', $order));
        $this->assertSame([FurnitureOrder::DELIVERED, 2000000], [$order->fresh()->state, FurnitureMoney::figures($order->fresh())['due']]);
        $this->clean($this->get($this->to('show', $order)))->assertSee(route('panel.sale_plans.create', ['sale' => $order->fresh()->voucher_id]), false);
        $this->clean($this->get($this->to('index', ['tab' => 'owe'])))->assertSee('নতুন গ্রাহক করিম');
        $this->post($this->to('undeliver', $order))->assertSessionHasNoErrors();
        $this->clean($this->get($this->to('ready')))->assertSee('নতুন গ্রাহক করিম');
        $this->post($this->to('deliver', $order))->assertSessionHasNoErrors();
        $this->post($this->to('unbill', $order), ['form_key' => (string) Str::uuid(), 'reason' => 'দাম ভুল ছিল'])->assertSessionHasNoErrors();
        $this->clean($this->get($this->to('cancel', $order)));
        $this->post($this->to('cancel.save', $order), ['form_key' => (string) Str::uuid(), 'keep' => '২০০০', 'back' => '৯০০০', 'reason' => 'আর লাগবে না', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame(100000, FurnitureMoney::figures($order->fresh())['over']);
        $this->clean($this->get($this->to('show', $order)))->assertSee('আর লাগবে না');
        $this->post($this->to('settle', $order), ['form_key' => (string) Str::uuid(), 'back' => '১০০০', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        $this->assertSame(0, FurnitureMoney::figures($order->fresh())['over']);
        $this->assertBooks();
    }

    public function test_a_quote_its_text_and_its_papers(): void
    {
        $this->get($this->to('create', ['quote' => 1]))->assertOk();
        $this->post($this->to('store'), $this->sent(['quote' => '1', 'mobile' => '', 'name' => 'রফিক', 'valid_until' => '2027-01-25']))->assertSessionHasNoErrors();
        $quote = FurnitureOrder::query()->sole();
        $this->assertSame([FurnitureOrder::QUOTE, null, 0], [$quote->state, $quote->party_id, Voucher::query()->count()]);
        $this->clean($this->get($this->to('show', $quote)))->assertSee('২৫-০১-২০২৭')->assertSee('অর্ডার হলো');
        $this->clean($this->get($this->to('paper', $quote)))->assertSee('রফিক')->assertDontSee('মিরপুর');
        $this->clean($this->get($this->to('quotes')))->assertSee('রফিক');
        // No mobile, no name that is there: said under the field.
        $this->post($this->to('order', $quote), ['name' => 'হাসান সাহেব'])->assertSessionHasErrors('name');
        $this->post($this->to('order', $quote), ['name' => 'রফিক', 'mobile' => '০১৭১১৫৫৫১১১'])->assertSessionHasErrors('same_person');
        $this->post($this->to('order', $quote), ['party_id' => (string) $this->hasan->id])->assertSessionHasNoErrors();
        $this->clean($this->get($this->to('paper', $quote)))->assertSee('হাসান সাহেব');
        $sheet = $this->clean($this->get($this->to('sheet', $quote)))->assertSee('হাসান সাহেব')->assertSee('সেগুন');
        foreach (['১৫,৫০০', '15500', '৳'] as $price) {
            $sheet->assertDontSee($price);
        }
        $this->post($this->to('copy', $quote), ['form_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(2, FurnitureOrder::query()->count());
        $this->post($this->to('decline', FurnitureOrder::query()->where('state', 'quote')->sole()), ['reason' => 'দাম বেশি'])->assertSessionHasNoErrors();
        $this->clean($this->get($this->to('quotes', ['tab' => 'answered'])));
        $this->clean($this->get($this->to('index', ['q' => 'হাসান'])))->assertSee('হাসান সাহেব');
    }

    public function test_refusals_are_said_at_the_field(): void
    {
        $this->post($this->to('store'), $this->sent(['pieces' => [['what' => 'খাট', 'qty' => '1', 'price' => '']]]))->assertSessionHasErrors('pieces.0.price');
        $this->post($this->to('store'), $this->sent(['pieces' => [['what' => 'খাট', 'price' => '100', 'length' => 'অনেক লম্বা']]]))->assertSessionHasErrors('pieces.0.length');
        $this->post($this->to('store'), $this->sent(['pieces' => [['what' => 'খাট', 'price' => '100', 'design' => 'ফোন ০১৭১১৫৫৫১১১']]]))->assertSessionHasErrors('pieces.0.design');
        $this->post($this->to('store'), $this->sent(['paid' => '৯৯৯৯৯৯']))->assertSessionHasErrors('paid');
        $this->assertSame(0, FurnitureOrder::query()->count());
        // More boxes: everything typed comes back.
        $this->from($this->to('create'))->post($this->to('store'), ['more' => 1, 'rows' => 0] + $this->sent())->assertRedirect($this->to('create'));
        $this->get($this->to('create'))->assertSee('আলমারি')->assertSee('pieces[5][what]', false);
        // A list where one value belongs.
        $this->post($this->to('store'), $this->sent(['name' => ['x'], 'pieces' => 'x']))->assertSessionHasErrors();
        $this->get($this->to('create'))->assertOk();
    }

    public function test_who_does_not_see_the_money_finds_no_price(): void
    {
        $order = $this->order(['amount' => '12345', 'discount_type' => 'amount', 'discount_value' => '777']);
        $pieces = $order->pieces->map(fn ($p) => ['id' => (string) $p->id, 'what' => $p->what, 'qty' => $p->qty, 'price_paisa' => 4567800])->all();
        FurnitureOrders::change($order, ['pieces' => $pieces, 'reason' => 'দাম বাড়ল'], $this->by);
        $quote = $this->order(['quote' => true]);
        $this->only(['commerce.furniture.order.view', 'commerce.furniture.order.manage']);

        foreach ([$this->to('index'), $this->to('quotes'), $this->to('create'), $this->to('show', $order), $this->to('show', $quote), $this->to('edit', $order), $this->to('sheet', $order), $this->to('report'), $this->to('report', ['by' => 'what'])] as $url) {
            $page = $this->clean($this->get($url));
            foreach (['৳', '40000', '৪০,০০০', '45678', '৪৫,৬৭৮', '12,345', '১২,৩৪৫', '12345', '৭৭৭', 'name="discount_value"', 'name="paid"', '[price]'] as $price) {
                $this->assertStringNotContainsString($price, (string) $page->getContent(), $url);
            }
        }

        $this->get($this->to('paper', $order))->assertForbidden();
        $this->get($this->to('bill', $order))->assertForbidden();
        $this->post($this->to('pay', $order), $this->form(['paid' => '1']))->assertForbidden();
        // A size changed by them leaves the price; a price they send counts nothing.
        $this->put($this->to('update', $order), ['pieces' => [['id' => (string) $order->fresh()->pieces->first()->id, 'what' => 'খাট', 'qty' => '1', 'price' => '1', 'length' => '80']], 'discount_value' => '40000'])->assertSessionHasNoErrors();
        $this->assertSame([4567800, 77700], [$order->fresh()->pieces->first()->price_paisa, $order->fresh()->discount_paisa]);
        // What they write new is a quote without a price.
        $this->post($this->to('store'), $this->sent(['paid' => '']))->assertSessionHasNoErrors();
        $new = FurnitureOrder::query()->latest('created_at')->orderByDesc('id')->first();
        $this->assertSame([FurnitureOrder::QUOTE, null], [$new->state, $new->pieces->first()->price_paisa]);

        // Who only takes money is not told what is left.
        $this->only(['commerce.furniture.order.view', 'commerce.furniture.money.take']);
        $page = $this->clean($this->get($this->to('show', $order)))->assertSee('name="paid"', false);
        $this->assertStringNotContainsString('৳', (string) $page->getContent());
        $this->post($this->to('pay', $order), $this->form(['paid' => '999999']))->assertSessionHasErrors(['paid' => __('furniture_orders.errors.over_hidden')]);
        $this->post($this->to('step', $order), ['to' => 'making'])->assertForbidden();
        $this->get($this->to('create'))->assertForbidden();
        // Cost needs its own key.
        $this->only(['commerce.furniture.order.view', 'commerce.furniture.money.view']);
        $this->clean($this->get($this->to('show', $order)))->assertDontSee(__('furniture_orders.result.title'));
    }

    public function test_another_business_and_the_module_off(): void
    {
        $order = $this->order();
        $photo = $this->photo($order);
        $this->signInOwner('furniture');
        $this->get($this->to('show', $order))->assertNotFound();
        $this->get($this->to('photo', [$order, $photo]))->assertNotFound();
        $this->post($this->to('step', $order), ['to' => 'making'])->assertNotFound();
        $this->signInOwner('grocery');
        $this->get($this->to('index'))->assertRedirect(route('panel.home'));
    }

    private function photo(FurnitureOrder $order): FurnitureOrderPhoto
    {
        Storage::fake('local');
        $this->post($this->to('photos', $order), ['photos' => [UploadedFile::fake()->image('khat.jpg', 900, 600)]])->assertSessionHasNoErrors();

        return $order->photos()->sole();
    }

    public function test_pictures_of_the_design(): void
    {
        $order = $this->order();
        $photo = $this->photo($order);
        $this->assertTrue(OrderPhotos::disk()->exists($photo->path));
        $this->get($this->to('photo', [$order, $photo]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($this->to('photo', [$this->order(), $photo]))->assertNotFound();
        $this->clean($this->get($this->to('show', $order)))->assertSee($this->to('photo', [$order, $photo]), false);
        $many = fn (int $n) => ['photos' => array_map(fn ($i) => UploadedFile::fake()->image("p$i.png", 50, 50), range(1, $n))];
        $this->post($this->to('photos', $order), $many(4))->assertSessionHasErrors('photos');
        $this->assertCount(1, OrderPhotos::disk()->allFiles());
        $this->post($this->to('photos', $order), ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->post($this->to('photos', $order), $many(3))->assertSessionHasNoErrors();
        $this->assertSame(4, $order->photos()->count());
        $this->delete($this->to('photos.drop', [$order, $photo]))->assertRedirect();
        $this->assertFalse(OrderPhotos::disk()->exists($photo->path));

        // The owner's account goes: words and pictures of the closed workshop too.
        DB::table('businesses')->where('id', $this->shop->id)->update(['status' => 'closed']);
        FurnitureOrders::forget($this->by);
        $this->assertSame([0, 0], [FurnitureOrderPhoto::query()->withoutGlobalScopes()->count(), count(OrderPhotos::disk()->allFiles())]);
    }

    public function test_the_figures_agree_with_the_orders(): void
    {
        $first = $this->order(['amount' => '10000', 'discount_type' => 'amount', 'discount_value' => '1000']);
        FurnitureMoney::bill($first, $this->form(['delivered' => true]), $this->by);
        $this->order();
        $off = $this->order(['amount' => '2000']);
        FurnitureMoney::callOff($off, $this->form(['reason' => 'লাগবে না', 'keep_paisa' => 200000]), $this->by);
        $this->order(['quote' => true]);
        $period = ReportPeriod::fromRequest(request()->merge(['from' => '2027-01-01', 'to' => '2027-01-31', 'period' => 'custom']));
        $month = OrderReport::report($this->shop, $period, 'month', true);
        $this->assertSame(['n' => 2, 'pieces' => 6, 'done' => 1, 'worth' => 9900000, 'paid' => 1000000, 'due' => 8900000, 'price' => 4900000, 'cost' => 0, 'left' => 4900000], $month['sums']);
        $this->assertSame(['n' => 1, 'kept' => 200000, 'cost' => 0], $month['off']);
        $what = OrderReport::report($this->shop, $period, 'what', false);
        $this->assertSame([9900000, 6], [$what['sums']['worth'], $what['sums']['pieces']]);

        foreach (['month', 'what'] as $by) {
            $this->clean($this->get($this->to('report', ['by' => $by, 'period' => 'this_month'])));
            $this->get($this->to('report', ['by' => $by, 'export' => 'xlsx']))->assertOk();
        }

        $this->clean($this->get($this->to('report', ['export' => 'pdf'])));
        ReportRegistry::flush();
        $this->assertSame([], ReportRegistry::errors());
    }

    public function test_the_notice_in_the_morning_has_numbers_only(): void
    {
        $this->order(['ready_on' => '2027-01-17']);
        $this->order(['ready_on' => '2027-01-16']);
        $this->order(['ready_on' => '2027-01-20']);
        $this->assertSame(0, DueNews::run());
        $this->clock('2027-01-17 08:31');
        $this->assertSame(1, DueNews::run());
        DueNews::run();
        $told = Notification::query()->where('type', 'furniture.day')->where('channel', Notification::IN_APP)->get();
        $this->assertCount(1, $told);
        $this->assertStringContainsString('১', json_encode($told[0]->toArray(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('হাসান', json_encode($told[0]->toArray(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('furniture_orders.', json_encode($told[0]->toArray(), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_pages_in_english(): void
    {
        $quote = $this->order(['quote' => true, 'valid_until' => '2027-01-25']);
        $order = $this->order(['amount' => '100']);
        FurnitureOrders::change($order, ['note' => 'x', 'ready_on' => '2027-02-02'], $this->by);
        FurnitureOrders::step($order, 'ready');
        app()->setLocale('en');
        $this->owner->forceFill(['locale' => 'en'])->save();

        foreach (['index', 'quotes', 'ready', 'report', 'create'] as $page) {
            $this->clean($this->get($this->to($page).'?lang=en'));
        }
        foreach (['late', 'ordered', 'making', 'delivered', 'owe', 'cancelled'] as $tab) {
            $this->clean($this->get($this->to('index', ['tab' => $tab])));
        }
        foreach (['show', 'edit', 'sheet', 'paper', 'bill', 'cancel'] as $page) {
            $this->clean($this->get($this->to($page, $order)));
        }

        $this->clean($this->get($this->to('show', $quote)));
        FurnitureMoney::bill($order, $this->form(), $this->by);
        $this->clean($this->get($this->to('show', $order)));
        $this->assertSame($this->keys('bn'), $this->keys('en'));
    }

    /** @return list<string> */
    private function keys(string $locale): array
    {
        $keys = array_keys(Arr::dot((array) require app_path('Modules/FurnitureOrders/lang/'.$locale.'/furniture_orders.php')));
        sort($keys);

        return $keys;
    }
}
