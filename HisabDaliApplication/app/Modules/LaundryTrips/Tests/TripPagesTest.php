<?php

namespace App\Modules\LaundryTrips\Tests;

use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryPrices\Database\Seeders\LaundryDemoSeeder;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Support\TripMoney;
use App\Modules\LaundryTrips\Support\Trips;
use App\Modules\LaundryWork\Support\Work;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.04 The pages of fetching and bringing as people use them. Added by hand (batch 27). */
class TripPagesTest extends TestCase
{
    use RefreshDatabase, TripSetup;

    private function step(LaundryTrip $trip, string $step, array $data = [])
    {
        return $this->post(route('panel.laundry_trips.step', [$trip, $step]), $data);
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['kind' => 'fetch', 'party_id' => (string) $this->rasheda->id, 'address' => 'বাসা ৫, রোড ২', 'day' => '2026-12-23', 'from_time' => '১০:০০', 'to_time' => '১২:৩০', 'who' => 'p:'.$this->jamal->id, 'fee' => '', 'key' => (string) Str::uuid()];
    }

    public function test_from_the_call_to_the_new_order(): void
    {
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertSee(__('laundry_trips.empty'));
        $this->get(route('panel.laundry_trips.create', ['kind' => 'fetch', 'q' => 'রাশেদা']))->assertOk()->assertSee('রাশেদা বেগম');
        $this->get(route('panel.laundry_trips.create', ['kind' => 'fetch', 'party' => $this->rasheda->id]))->assertOk()->assertSee(__('laundry_trips.form.customer', ['name' => 'রাশেদা বেগম']))->assertSee('জামাল মিয়া');
        $form = $this->form(['fee' => '৩০']);
        $this->post(route('panel.laundry_trips.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.laundry_trips.store'), $form)->assertSessionHasNoErrors();
        $trip = LaundryTrip::query()->sole();
        $this->assertSame([3000, '10:00', '12:30', 'সকাল ১০:০০ থেকে দুপুর ১২:৩০'], [$trip->fee_paisa, $trip->from_time, $trip->to_time, $trip->timeText()]);
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertSee('বাসা ৫, রোড ২')->assertSee('tel:+8801711556677', false)->assertSee(__('laundry_trips.press.start'));

        $this->step($trip, 'start', ['to' => 'sheet'])->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_trips.sheet', ['day' => '2026-12-23', 'who' => $trip->who()]).'#t-'.$trip->id);
        $next = $this->step($trip, 'fetched')->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_orders.create', ['trip' => $trip->id, 'party' => $this->rasheda->id]));
        $page = $this->get($next->headers->get('Location'))->assertOk()->assertSee('রাশেদা বেগম');
        $this->assertStringContainsString('value="'.$trip->id.'"', (string) $page->getContent());
        $order = $this->laundryOrder(null, ['trip_id' => (string) $trip->id]);
        $this->assertSame(3000, $order->fresh()->carry_paisa);
        $this->get(route('panel.laundry_orders.show', $order))->assertOk()->assertSee(__('laundry_trips.title'))->assertSee(__('laundry_trips.kinds.fetch'));
        // Somebody new, without a customer page: name and mobile go into the order form.
        $new = $this->fetch(['party_id' => null, 'name' => 'হালিমা খাতুন', 'mobile' => '+8801911000635']);
        $this->get(route('panel.laundry_orders.create', ['trip' => $new->id]))->assertOk()->assertSee('হালিমা খাতুন')->assertSee('1911000635');
    }

    public function test_refusals_come_back_to_the_form(): void
    {
        $post = fn (array $more) => $this->post(route('panel.laundry_trips.store'), $this->form($more));
        $post(['day' => '2026-12-01'])->assertSessionHasErrors('day');
        $post(['day' => ''])->assertSessionHasErrors('day');
        $post(['from_time' => '25:00'])->assertSessionHasErrors('from_time');
        $post(['who' => 'somebody'])->assertSessionHasErrors('who');
        $post(['kind' => 'bring'])->assertSessionHasErrors('order_id');
        $post(['party_id' => '', 'name' => 'ক খ', 'mobile' => '123'])->assertSessionHasErrors('mobile');
        $post(['address' => ''])->assertSessionHasErrors('address');
        $this->assertSame(0, LaundryTrip::query()->count());
    }

    public function test_bringing_at_the_door_and_the_counter_takes_the_money(): void
    {
        $order = $this->laundryOrder();
        $this->get(route('panel.laundry_trips.create', ['order' => $order->id]))->assertOk()->assertSee($order->number().' · রাশেদা বেগম');
        $this->post(route('panel.laundry_trips.store'), $this->form(['kind' => 'bring', 'order_id' => (string) $order->id]))->assertSessionHasNoErrors();
        $trip = LaundryTrip::query()->sole();
        $this->get(route('panel.laundry_trips.show', $trip))->assertOk()->assertSee(__('laundry_trips.not_ready_yet'));
        $this->step($trip, 'start')->assertSessionHasErrors('trip');
        Work::ready($order, $this->laundryUserId);
        $this->step($trip, 'start')->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.sheet', ['who' => $trip->who()]))->assertOk()->assertSee(__('laundry_trips.to_take', ['sum' => '৳২৪০.০০']));
        $this->step($trip, 'brought', ['taken' => '২৪০'])->assertSessionHasErrors('pieces');
        $this->step($trip, 'brought', ['taken' => '২৪০', 'person' => 'মেয়ে', 'pieces' => $this->pieces($order)])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.show', $trip))->assertOk()->assertSee(__('laundry_trips.money.not_in_books'))->assertSee('মেয়ে');
        $this->get(route('panel.laundry_trips.sheet', ['who' => $trip->who()]))->assertOk()->assertSee(__('laundry_trips.money.hand', ['sum' => '৳২৪০.০০']));
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertSee(__('laundry_trips.money.short', ['count' => '১']));

        $this->get(route('panel.laundry_trips.money'))->assertOk()->assertSee('জামাল মিয়া')->assertSee('value="২৪০"', false)->assertSee(__('laundry_trips.money.no_bill'));
        $receive = fn (string $sum) => $this->post(route('panel.laundry_trips.receive', $trip), ['amount' => $sum, 'account_id' => $this->laundryCash, 'form_key' => (string) Str::uuid()]);
        $receive('৫০০')->assertSessionHasErrors('amount')->assertRedirect(route('panel.laundry_trips.money', ['open' => $trip->id]).'#t-'.$trip->id);
        $this->get(route('panel.laundry_trips.money', ['open' => $trip->id]))->assertOk()->assertSee(__('laundry_trips.errors.too_much', ['due' => '৳২৪০.০০']));
        $receive('২০০')->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.money'))->assertOk()->assertSee(__('laundry_trips.money.less', ['sum' => '৳৪০.০০', 'taken' => '৳২৪০.০০']))->assertSee(__('laundry_trips.money.settle'));
        $this->post(route('panel.laundry_trips.settle', $trip), ['settle_note' => ''])->assertSessionHasErrors('settle_note');
        $this->post(route('panel.laundry_trips.settle', $trip), ['settle_note' => 'গ্রাহক কাল দেবেন'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.money'))->assertOk()->assertSee(__('laundry_trips.money.none'));
        $this->get(route('panel.laundry_trips.show', $trip))->assertOk()->assertSee('গ্রাহক কাল দেবেন');
        $this->assertSame(4000, Bills::figures($order->fresh())['due']);
    }

    public function test_the_order_of_the_stops_and_another_day(): void
    {
        [$one, $two] = [$this->fetch(), $this->fetch(['party_id' => null, 'name' => 'হালিমা খাতুন', 'mobile' => '+8801911000635'])];
        $names = fn () => preg_match_all('/id="t-([0-9a-f-]{36})"/', (string) $this->get(route('panel.laundry_trips.sheet', ['who' => $one->who()]))->assertOk()->getContent(), $m) ? $m[1] : [];
        $this->assertSame([(string) $one->id, (string) $two->id], $names());
        $this->post(route('panel.laundry_trips.sort'), ['day' => '2026-12-23', 'who' => $one->who(), 'place' => [(string) $one->id => '২', (string) $two->id => '১']])->assertSessionHas('success');
        $this->assertSame([(string) $two->id, (string) $one->id], $names());

        $this->step($one, 'not_home', ['to' => 'day'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertSee(__('laundry_trips.press.again'));
        $this->step($one, 'again', [])->assertSessionHasErrors('day');
        $this->step($one, 'again', ['day' => '2026-12-24'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.edit', $one))->assertOk()->assertSee('বাসা ৫, রোড ২');
        $this->put(route('panel.laundry_trips.update', $one), $this->form(['day' => '2026-12-25', 'who' => '', 'mobile' => '01711556677']))->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-25', ''], [$one->fresh()->dayText(), $one->fresh()->who()]);
        $this->step($one, 'cancel', ['reason' => 'লাগবে না'])->assertSessionHasNoErrors();
        $this->get(route('panel.laundry_trips.edit', $one))->assertRedirect(route('panel.laundry_trips.show', $one));
        // What was not done yesterday stands on today's page.
        $this->laundryClock('2026-12-24 09:00');
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertSee(__('laundry_trips.earlier'))->assertSee('হালিমা খাতুন');
    }

    public function test_addresses_are_for_the_day_and_for_this_laundry(): void
    {
        [$today, $later] = [$this->fetch(), $this->fetch(['day' => '2026-12-24'])];
        $this->asLaundryStaff('viewer');
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertSee('বাসা ৫')->assertDontSee(__('laundry_trips.press.start'));
        $this->get(route('panel.laundry_trips.index', ['day' => '2026-12-24']))->assertOk()->assertSee('রাশেদা বেগম')->assertDontSee('বাসা ৫')->assertDontSee('1711556677');
        $this->get(route('panel.laundry_trips.show', $later))->assertOk()->assertDontSee('বাসা ৫')->assertDontSee('1711556677')->assertSee(__('laundry_trips.show.address_that_day'));
        $this->get(route('panel.laundry_trips.sheet', ['day' => '2026-12-24', 'who' => $later->who(), 'print' => 1]))->assertOk()->assertDontSee('বাসা ৫');
        $this->step($today, 'start')->assertForbidden();
        $this->get(route('panel.laundry_trips.create'))->assertForbidden();
        $this->get(route('panel.laundry_areas.index'))->assertOk();
        $this->get(route('panel.laundry_areas.create'))->assertForbidden();

        // Data entry writes trips and takes money, but a difference is settled by the manager. The sheet opens with the own stops.
        $user = $this->asLaundryStaff('data_entry');
        $own = $this->fetch(['who' => 'm:'.CurrentBusiness::membership()->getKey()]);
        $this->get(route('panel.laundry_trips.sheet'))->assertOk()->assertSee('id="t-'.$own->id.'"', false)->assertDontSee('id="t-'.$today->id.'"', false)->assertSee($user->name);
        $this->step($today, 'start')->assertSessionHasNoErrors();
        [, $trip] = $this->brought(1000);
        $this->post(route('panel.laundry_trips.settle', $trip), ['settle_note' => 'মিটে গেছে'])->assertForbidden();
        $this->get(route('panel.laundry_trips.money'))->assertOk();

        $this->signInOwner('laundry');
        $this->get(route('panel.laundry_trips.show', $today))->assertNotFound();
        $this->step($today, 'cancel')->assertNotFound();
        $this->post(route('panel.laundry_trips.receive', $trip), [])->assertNotFound();
        $this->get(route('panel.laundry_trips.index'))->assertOk()->assertDontSee('রাশেদা');
        $this->post(route('panel.laundry_trips.sort'), ['place' => [(string) $today->id => '9']]);
        $this->assertNotSame(9, $today->fresh()->sort);
        $this->get(route('panel.laundry_trips.create', ['order' => $trip->order_id, 'party' => $this->rasheda->id]))->assertOk()->assertDontSee('রাশেদা');
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->laundry->forceFill(['name' => 'Clean Laundry'])->save();
        DB::table('parties')->where('id', $this->rasheda->id)->update(['name' => 'Rasheda']);
        DB::table('parties')->where('id', $this->jamal->id)->update(['name' => 'Jamal']);
        $this->laundryOwner->forceFill(['name' => 'Owner'])->save();
        $area = $this->area('Road 5', 40, 1000);
        $where = ['address' => 'House 5, Road 2', 'area_id' => $area->id, 'from_time' => '10:00', 'to_time' => '12:00', 'note' => 'red gate'];
        $trips = [$this->fetch($where), $this->fetch(['who' => null] + $where), $this->fetch($where), $this->fetch(['party_id' => null, 'name' => 'Halima', 'mobile' => '+8801911000635'] + $where)];
        Trips::start($trips[0]);
        Trips::notHome($trips[1]);
        Trips::fetched($trips[2], $this->laundryUserId);
        Trips::cancel($trips[3], 'not needed');
        [, $trips[]] = $this->bring($where);
        [$order, $done] = $this->bring($where);
        Work::ready($order, $this->laundryUserId);
        Trips::brought($done, $this->pieces($order), 'Karim', 24000, $this->laundryUserId);
        TripMoney::receive($done, 20000, $this->laundryCash, (string) Str::uuid(), $this->laundryUserId);
        [$order, $trips[]] = $this->bring($where);
        Work::ready($order, $this->laundryUserId);
        $trips[] = $done;
        $who = 'p:'.$this->jamal->id;
        $pages = [route('panel.laundry_trips.index'), route('panel.laundry_trips.index', ['day' => '2026-12-24']), route('panel.laundry_trips.sheet'), route('panel.laundry_trips.sheet', ['who' => $who]), route('panel.laundry_trips.sheet', ['who' => $who, 'print' => 1]), route('panel.laundry_trips.money'),
            route('panel.laundry_trips.create', ['kind' => 'fetch']), route('panel.laundry_trips.create', ['kind' => 'fetch', 'q' => 'Rash']), route('panel.laundry_trips.create', ['kind' => 'bring']), route('panel.laundry_areas.index'), route('panel.laundry_areas.show', $area), route('panel.laundry_areas.edit', $area), route('panel.laundry_trips.edit', $trips[0])];

        foreach ($trips as $trip) {
            $pages[] = route('panel.laundry_trips.show', $trip);
        }

        foreach (['bn', 'en'] as $locale) {
            $this->laundryOwner->forceFill(['locale' => $locale])->save();
            $this->actingAs($this->laundryOwner->fresh())->withSession(['locale' => $locale, CurrentBusiness::SESSION_KEY => $this->laundry->getKey()]);

            foreach ($pages as $url) {
                $html = (string) $this->get($url)->assertOk()->getContent();
                $body = (string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', substr($html, (int) strpos($html, '<body')));
                $this->assertDoesNotMatchRegularExpression('/\b(laundry_work|laundry_orders|laundry_prices|laundry_bills|laundry_trips|laundry_areas)\.[a-z_]+/', strip_tags($body), $url);

                if ($locale === 'en') {
                    $main = preg_match('/<main\b.*<\/main>/s', $body, $m) === 1 ? $m[0] : $body;
                    $main = (string) preg_replace('/<select\b.*?<\/select>/s', '', $main);
                    $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]/u', strip_tags($main), $url);
                }
            }
        }
    }

    public function test_the_tables_go_with_the_export_and_away_with_the_migration(): void
    {
        $this->brought(1000);
        $sets = collect(ExportSets::business($this->laundry->fresh())['sets'])->keyBy('key');
        foreach (['laundry_areas', 'laundry_trips', 'laundry_trip_receipts'] as $key) {
            $this->assertArrayHasKey($key, $sets->all());
        }
        foreach (array_reverse(glob(app_path('Modules/LaundryTrips/Database/Migrations/*.php'))) as $file) {
            (require $file)->down();
        }
        $this->assertFalse(Schema::hasTable('laundry_trips') || Schema::hasTable('laundry_trip_receipts') || Schema::hasTable('laundry_areas'));
    }

    public function test_the_demo_is_made_once(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(LaundryDemoSeeder::class);
        $this->seed(LaundryDemoSeeder::class);
        $demo = LaundryDemoSeeder::business();
        $this->assertSame(['bring', 'fetch'], Trips::query($demo)->orderBy('no')->pluck('kind')->all());
        $this->assertSame(1, LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $demo->id)->where('state', 'active')->count());
    }
}
