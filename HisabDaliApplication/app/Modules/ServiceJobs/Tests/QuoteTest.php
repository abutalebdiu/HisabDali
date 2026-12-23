<?php

namespace App\Modules\ServiceJobs\Tests;

use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Support\JobException;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.07 The price of the work after looking at it: sent, agreed to, refused, taken back. Added by hand (batch 23). */
class QuoteTest extends TestCase
{
    use JobTestSetup, RefreshDatabase;

    /** @param list<array<string, string>> $lines @return array<string, mixed> */
    private function form(array $lines, array $over = []): array
    {
        return array_replace(['do' => 'send', 'form_key' => (string) Str::uuid(), 'quote_note' => 'কম্প্রেসর ঠিক আছে', 'lines' => $lines], $over);
    }

    /** @return list<array<string, string>> ৳800 labour and 1.5 × ৳450.50 parts = ৳1,475.75 */
    private function lines(): array
    {
        return [['kind' => 'labour', 'name' => 'গ্যাস ভরা', 'qty' => '', 'unit' => '', 'price' => '৮০০'], ['kind' => 'part', 'name' => 'গ্যাস R32', 'qty' => '১.৫', 'unit' => 'কেজি', 'price' => '৪৫০.৫০'], ['kind' => 'part', 'name' => '', 'qty' => '', 'unit' => '', 'price' => '']];
    }

    private function quote(): ServiceQuote
    {
        return ServiceQuote::query()->orderByDesc('no')->firstOrFail();
    }

    public function test_looked_at_priced_agreed_and_billed(): void
    {
        $this->quoted();
        $this->rules(['sms_quote' => 1]);
        $b = $this->job('started');
        $this->asProvider();
        $page = route('panel.service_bookings.show', $b->number);
        $this->get($page)->assertOk()->assertSee(__('service_job.form.title'))->assertSee(__('service_job.form.visit_apart', ['amount' => '৳৩০০.০০']))->assertSee(__('service_job.panel.finish_visit'))->assertSee(__('service_job.panel.preview_visit'));

        $this->work('quote', $b, $this->form([]))->assertSessionHasErrors('lines');
        $this->work('quote', $b, $this->form([['kind' => 'labour', 'name' => 'গ্যাস ভরা', 'price' => '']]))->assertSessionHasErrors('lines.0.price');
        $this->work('quote', $b, $this->form([['kind' => 'labour', 'name' => '', 'price' => '৫০']]))->assertSessionHasErrors('lines.0.name');
        $this->work('quote', $b, $this->form([['kind' => 'labour', 'name' => 'গ্যাস ভরা', 'price' => '0']]))->assertSessionHasErrors('lines');
        $form = $this->form($this->lines());
        $this->work('quote', $b, $form)->assertSessionHasNoErrors();
        $this->work('quote', $b, $form)->assertSessionHasNoErrors();
        $quote = ServiceQuote::query()->with('lines')->sole();
        $this->assertSame([80000, 67575, 147575, 'sent', 1, 2], [$quote->labour_paisa, $quote->parts_paisa, $quote->total_paisa, $quote->state, $quote->no, $quote->lines->count()]);
        $this->assertSame(['1.000', '1.500'], $quote->lines->pluck('qty')->all());
        $this->work('quote', $b, $this->form($this->lines()))->assertSessionHasErrors(['quote' => __('service_job.errors.quote_waits')]);
        $this->assertSame([1, 1], [$this->title((string) $this->buyer->getKey(), 'কাজের দাম দেখে উত্তর দিন'), ServiceSms::query()->where('event', 'quote')->count()]);
        $this->assertStringContainsString('৳১,৪৭৫.৭৫', ServiceSms::query()->where('event', 'quote')->sole()->body);

        // The buyer sees both kinds, and that the visit comes on top.
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('গ্যাস R32')->assertSee('৳১,৪৭৫.৭৫')->assertSee(__('service_job.quote.after', ['amount' => '৳১,৭৭৫.৭৫']))->assertSee(__('service_job.quote.after_visit', ['amount' => '৳৩০০.০০']))
            ->assertSee(__('service_job.quote.visit_only', ['amount' => '৳৩০০.০০']))->assertDontSee(__('service_job.quote.all_in'))->assertSee(__('service_job.buyer.finish_waits'));
        $this->withSession(['locale' => 'en'])->get(route('services.booking', $b->number))->assertOk()->assertSee('I agree, do the work')->assertDontSee('service_job.quote');

        // The provider has no button for it, and the other pages of the booking are not theirs.
        $this->asProvider();
        $this->get($page)->assertOk()->assertDontSee(route('services.job.quote_yes', [$b->number, $quote->getKey()]))->assertSee(__('service_job.form.waits'))->assertSee(__('service_job.panel.preview_waits'));
        $this->mine('quote_yes', $b, [], (string) $quote->getKey())->assertNotFound();
        $this->asBuyer(User::factory()->create());
        $this->mine('quote_yes', $b, [], (string) $quote->getKey())->assertNotFound();
        $this->assertSame('sent', $quote->refresh()->state);

        $this->asBuyer();
        $this->mine('quote_yes', $b, [], (string) $quote->getKey())->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->mine('quote_yes', $b, [], (string) $quote->getKey())->assertSessionHasNoErrors();
        $this->mine('quote_no', $b, [], (string) $quote->getKey())->assertSessionHasErrors(['quote' => __('service_job.errors.quote_gone')]);
        $this->assertSame(['approved', (string) $this->buyer->getKey(), 1], [$quote->refresh()->state, (string) $quote->answered_by, $b->steps()->where('action', 'quote_approved')->count()]);
        $this->assertSame(1, $this->title((string) $this->cool->business->owner->getKey(), 'ক্রেতা দামে রাজি'));

        Jobs::finish((string) $this->cool->business_id, $b->number, $this->cool->business->owner, ['code' => $this->code($b, JobCode::FINISH)]);
        $bill = ServiceBill::query()->sole();
        $this->assertSame(['work', 30000, 80000, 67575, 177575], [$b->refresh()->result, $bill->visit_paisa, $bill->labour_paisa, $bill->parts_paisa, $bill->total_paisa]);
        $this->asProvider();
        $this->withSession(['locale' => 'en'])->get($page)->assertOk()->assertSee('The buyer agreed')->assertDontSee('service_job.');
    }

    public function test_the_visit_charge_can_be_part_of_the_price(): void
    {
        $this->quoted();
        $this->rules(['visit_in_quote' => 1]);
        $b = $this->job('started');
        $this->asProvider();
        $this->work('quote', $b, $this->form($this->lines()))->assertSessionHasNoErrors();
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.quote.visit_off', ['amount' => '৳৩০০.০০']))->assertSee(__('service_job.quote.all_in'))->assertDontSee('৳১,৭৭৫.৭৫');
        $this->mine('quote_yes', $b, [], (string) $this->quote()->getKey())->assertSessionHasNoErrors();
        Jobs::finish((string) $this->cool->business_id, $b->number, $this->cool->business->owner, ['code' => $this->code($b, JobCode::FINISH)]);
        $this->assertSame(147575, ServiceBill::query()->sole()->total_paisa);
    }

    public function test_a_no_leaves_the_visit_charge_alone(): void
    {
        $this->quoted();
        $b = $this->job('started');
        $this->asProvider();
        $this->work('quote', $b, $this->form($this->lines()));
        $first = $this->quote();
        $this->asBuyer();
        $this->mine('quote_no', $b, ['why' => 'দাম বেশি মনে হচ্ছে'], (string) $first->getKey())->assertSessionHasNoErrors();
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('দাম বেশি মনে হচ্ছে')->assertSee(__('service_job.form.title_more'));

        // Another one, taken back, and a third that nobody answers.
        $this->work('quote', $b, $this->form($this->lines()))->assertSessionHasNoErrors();
        $second = $this->quote();
        $this->work('quote_back', $b, [], (string) $second->getKey())->assertSessionHasNoErrors();
        $this->asBuyer();
        $this->mine('quote_yes', $b, [], (string) $second->getKey())->assertSessionHasErrors('quote');
        $this->asProvider();
        $this->work('quote', $b, $this->form($this->lines()))->assertSessionHasNoErrors();
        $this->work('finish', $b, ['code' => $this->code($b, JobCode::FINISH)])->assertSessionHasNoErrors();
        $this->assertSame(['refused', 'taken_back', 'lapsed'], $b->quotes()->pluck('state')->all());
        $bill = ServiceBill::query()->sole();
        $this->assertSame(['visit_only', 30000, 30000], [$b->refresh()->result, $bill->visit_paisa, $bill->total_paisa]);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.now.done_visit_only'));
        $this->mine('quote_yes', $b, [], (string) $this->quote()->getKey())->assertSessionHasErrors('quote');
        $this->assertSame(0, Quotes::approved($b)->count());
    }

    public function test_extra_work_on_a_service_with_a_fixed_price(): void
    {
        $b = $this->job('started');
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_job.form.title_extra'))->assertSee(__('service_job.form.extra'));
        $this->work('quote', $b, $this->form([['kind' => 'part', 'name' => 'ক্যাপাসিটর', 'price' => '350']]))->assertSessionHasNoErrors();
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_job.quote.after', ['amount' => '৳৮৫০.০০']))->assertSee(__('service_job.quote.after_base', ['amount' => '৳৫০০.০০']));
        $this->mine('quote_yes', $b, [], (string) $this->quote()->getKey())->assertSessionHasNoErrors();
        Jobs::finish((string) $this->cool->business_id, $b->number, $this->cool->business->owner, ['code' => $this->code($b, JobCode::FINISH)]);
        $this->assertSame([85000, 'work'], [ServiceBill::query()->sole()->total_paisa, $b->refresh()->result]);
    }

    public function test_only_while_the_work_goes_on(): void
    {
        $b = $this->job('on_the_way');
        $this->asProvider();
        $this->work('quote', $b, $this->form($this->lines()))->assertSessionHasErrors('booking');
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee(__('service_job.form.title_extra'));
        $this->assertSame(0, ServiceQuote::query()->count());
        $this->signInStaff($this->cool->business, 'viewer');
        $this->work('quote', $b, $this->form($this->lines()))->assertForbidden();
    }

    public function test_the_buttons_of_the_form_fill_in_rows_without_sending(): void
    {
        $b = $this->job('started');
        $rate = (new ServiceRate)->forceFill(['service_provider_id' => $this->cool->getKey(), 'kind' => 'labour', 'name' => 'তার বদল', 'unit' => 'মিটার', 'price_paisa' => 12050]);
        $rate->save();
        $this->asProvider();
        $page = route('panel.service_bookings.show', $b->number);
        $this->get($page)->assertOk()->assertSee('তার বদল')->assertSee('value="'.$rate->getKey().'"', false);
        $typed = $this->form([['kind' => 'part', 'name' => 'সুইচ', 'qty' => '২', 'unit' => '', 'price' => '৪০', 'rate' => '', 'item' => '']], ['do' => null, 'add_rate' => (string) $rate->getKey()]);
        $this->work('quote', $b, $typed)->assertRedirect($page.'#quote')->assertSessionHasNoErrors();
        $lines = session()->getOldInput('lines');
        $this->assertSame([['সুইচ', '2'], ['তার বদল', '1']], array_map(fn ($l) => [$l['name'], $l['qty']], $lines));
        $this->assertSame([$typed['form_key'], 'কম্প্রেসর ঠিক আছে', '120.50'], [session()->getOldInput('form_key'), session()->getOldInput('quote_note'), $lines[1]['price']]);
        $this->get($page)->assertOk()->assertSee('value="সুইচ"', false)->assertSee('value="তার বদল"', false);
        // Pressed once more: two of them; more rows; nothing is sent until "send".
        $this->work('quote', $b, ['lines' => $lines, 'add_rate' => (string) $rate->getKey()] + $typed);
        $this->assertSame('2', session()->getOldInput('lines')[1]['qty']);
        $this->work('quote', $b, ['do' => 'more', 'add_rate' => null] + $typed);
        $this->assertCount(4, session()->getOldInput('lines'));
        $this->assertSame(0, ServiceQuote::query()->count());
        $this->work('quote', $b, $this->form($lines))->assertSessionHasNoErrors();
        $this->assertSame([12050 + 8000, (string) $rate->getKey()], [$this->quote()->total_paisa, (string) $this->quote()->lines[1]->service_rate_id]);
        // Somebody else's list is out of reach.
        $this->asProvider($this->cold);
        $this->work('quote', $b, $typed);
        $this->assertCount(1, session()->getOldInput('lines'));
    }

    public function test_a_part_out_of_the_own_stock(): void
    {
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $b = $this->job('started');
        $business = $this->cool->business;
        $owner = $this->asProvider();
        CurrentBusiness::set($business, CurrentBusiness::membership() ?? $business->memberships()->where('user_id', $owner->getKey())->firstOrFail());
        $item = (new Item)->forceFill(['business_id' => $business->getKey(), 'item_type' => 'goods', 'name' => 'ক্যাপাসিটর ৪৫', 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id') ?? Unit::query()->value('id'), 'sell_price' => '350.00', 'opening_qty' => '7']);
        $item->save();
        CurrentBusiness::clear();
        $m09 = fn (bool $on) => BusinessModule::withoutGlobalScope('business')->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M09'], ['enabled' => $on]);
        $page = route('panel.service_bookings.show', $b->number);
        $row = ['kind' => 'labour', 'name' => 'ক্যাপাসিটর ৪৫', 'qty' => '2', 'price' => '350', 'item' => (string) $item->getKey()];

        $m09(false);
        $this->asProvider();
        $this->get($page)->assertOk()->assertDontSee(__('service_job.form.stock'));
        $this->work('quote', $b, $this->form([$row]))->assertSessionHasErrors(['lines' => __('service_job.errors.no_stock')]);

        $m09(true);
        $this->asProvider();
        $this->work('quote', $b, $this->form([], ['do' => 'find', 'find' => 'ক্যাপা']));
        $this->get($page)->assertOk()->assertSee('ক্যাপাসিটর ৪৫')->assertSee(__('service_job.form.in_stock', ['qty' => '৭']));
        $this->work('quote', $b, $this->form([], ['do' => null, 'add_item' => (string) $item->getKey()]));
        $this->assertSame(['part', 'ক্যাপাসিটর ৪৫', '350', (string) $item->getKey()], array_values(array_intersect_key(session()->getOldInput('lines')[0], array_flip(['kind', 'name', 'price', 'item']))));
        $this->work('quote', $b, $this->form([$row]))->assertSessionHasNoErrors();
        $line = $this->quote()->lines()->sole();
        $this->assertSame(['part', 70000, (string) $item->getKey()], [$line->kind, $line->amount_paisa, (string) $line->item_id]);
        // A thing of another business is not there.
        $this->work('quote_back', $b, [], (string) $this->quote()->getKey());
        $item->forceFill(['business_id' => $this->cold->business_id])->saveQuietly();
        $this->work('quote', $b, $this->form([$row]))->assertSessionHasErrors('lines');
    }

    public function test_limits_and_a_second_booking(): void
    {
        config(['hisabdali.services.booking.quotes_max' => 1, 'hisabdali.services.booking.quote_most' => 100000]);
        $b = $this->job('started');
        [$id, $by] = [(string) $this->cool->business_id, $this->cool->business->owner];
        $line = fn (int $paisa) => [['kind' => 'labour', 'name' => 'কাজ', 'qty' => '1', 'unit_paisa' => $paisa]];
        $refused = function (callable $do, string $why): void {
            try {
                $do();
                $this->fail($why);
            } catch (JobException $e) {
                $this->assertSame($why, $e->reason);
                $this->assertStringNotContainsString('service_job.', $e->userMessage());
            }
        };
        $refused(fn () => Quotes::send($id, $b->number, $by, $line(100001), null, (string) Str::uuid()), 'quote_most');
        $key = (string) Str::uuid();
        $quote = Quotes::send($id, $b->number, $by, $line(5000), null, $key);
        Quotes::takeBack($id, $b->number, $by, (string) $quote->getKey());
        $refused(fn () => Quotes::send($id, $b->number, $by, $line(5000), null, (string) Str::uuid()), 'quotes_max');
        // The key of one booking is no use for another.
        $c = $this->booking(['slot' => '16-18']);
        Bookings::confirm($id, $c->number, $by);
        $refused(fn () => Quotes::send($id, $c->number, $by, $line(5000), null, $key), 'again');
        $this->assertSame(ServiceBooking::CONFIRMED, $c->refresh()->state);
    }
}
