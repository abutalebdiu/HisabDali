<?php

namespace App\Modules\LaunchReview\Tests;

use App\Models\User;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Couriers\Database\Seeders\CourierSeeder;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Support\Parcels;
use App\Modules\Couriers\Support\SellerAccounts;
use App\Modules\Delivery\Database\Seeders\DeliveryClassSeeder;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Support\PriceTalks;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Support\ChatPhotos;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M26.05 The review of the marketplace (batches 12 to 17) as tests that
 * attack it: a stranger, another seller, another agent and a false courier
 * try what is not theirs. The routes are read from the router, so a new
 * page of an order, a talk or a dispute is tried here without being named.
 * Added by hand (batch 18).
 */
class MarketplaceAttackTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private User $buyer;

    protected function setUp(): void
    {
        $this->setUpShop();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        $this->buyer = User::factory()->create(['name' => 'করিম মিয়া', 'district' => null, 'upazila' => null, 'mobile' => '+8801755667788']);
    }

    protected function tearDown(): void
    {
        AgentSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** @return array{0: ShopOrder, 1: SellerOrder} five kilos of the buyer, not answered yet */
    private function bought(array $over = []): array
    {
        $this->asBuyer($this->buyer);
        $this->add('5');
        $order = $this->place(600, $over);

        return [$order, $order->parts()->withoutGlobalScope('business')->sole()];
    }

    /** Another verified seller, at the panel with the own business open. */
    private function rival(): array
    {
        $rival = $this->seller();
        BusinessBooks::setUp($rival['business']);
        $this->approveSeller($rival['business'], $rival['user'], User::factory()->create());
        $this->backAs($rival);

        return $rival;
    }

    /**
     * Every route that takes one of these names, called with the values given. A page must answer 404; a form may also send the
     * visitor back because something is missing, but it never does what it says (the caller looks at the row).
     *
     * @param  array<string, string>  $values  name in the address => value
     * @param  string  $names  pattern of the route names to try
     */
    private function tryAll(array $values, string $names, string $secret): int
    {
        $n = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var OneRoute $route */
            $name = (string) $route->getName();

            if (preg_match($names, $name) !== 1 || array_diff($route->parameterNames(), array_keys($values)) !== [] || $route->parameterNames() === []) {
                continue;
            }

            $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
            // The brake has its own test; here every door must hold by itself.
            Cache::flush();
            $response = $this->call($method, route($name, array_intersect_key($values, array_flip($route->parameterNames()))));
            $n++;

            if ($method === 'GET') {
                $this->assertContains($response->getStatusCode(), [403, 404], $name);
            } else {
                $this->assertContains($response->getStatusCode(), [302, 403, 404], $name);
                $this->assertNull(session('success'), $name);
                session()->forget(['errors', 'success', 'status', 'error', '_old_input', '_flash']);
            }

            $this->assertStringNotContainsString($secret, (string) $response->getContent(), $name);
        }

        return $n;
    }

    // ------------------------------------------------------------- orders

    public function test_a_stranger_opens_and_changes_no_order(): void
    {
        [$order, $part] = $this->bought();
        $line = (string) $part->lines()->withoutGlobalScopes()->value('id');
        $values = ['number' => $order->number, 'part' => $part->number, 'line' => $line];
        $before = [$part->refresh()->state, $part->updated_at->toIso8601String(), DB::table('seller_order_steps')->count()];

        // Not signed in, and signed in as somebody else.
        foreach ([fn () => $this->flushSession() && $this->visitor(), fn () => $this->asBuyer()] as $who) {
            $who();
            $this->assertGreaterThan(12, $this->tryAll($values, '/^(shop\.order(\.|$)|account\.order_books)/', 'কলেজ রোড'));
        }

        $this->assertSame($before, [$part->refresh()->state, $part->updated_at->toIso8601String(), DB::table('seller_order_steps')->count()]);
        // The buyer still sees it, so the doors were tried with the right addresses.
        $this->asBuyer($this->buyer);
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee('কলেজ রোড');
        $this->get(route('shop.order.invoice', [$order->number, $part->number]))->assertOk();
    }

    public function test_an_order_of_a_visitor_belongs_to_that_browser_only(): void
    {
        $this->visitor();
        $this->add('5');
        $order = $this->place(600);
        $this->get(route('shop.order', $order->number))->assertOk();
        $this->flushSession();
        $this->get(route('shop.order', $order->number))->assertNotFound();
        // Number and mobile show the steps, never the name, the address or the whole number.
        $this->post(route('shop.order_status.show'), ['number' => $order->number, 'mobile' => '01712345678'])->assertDontSee('কলেজ রোড')->assertDontSee('করিম মিয়া');
        $this->post(route('shop.order_status.show'), ['number' => $order->number, 'mobile' => '01712345679'])->assertDontSee($order->parts()->withoutGlobalScope('business')->value('number'));
        // Trying numbers one after another is stopped.
        $codes = collect(range(1, 12))->map(fn ($i) => $this->post(route('shop.order_status.show'), ['number' => $order->number, 'mobile' => '0171234500'.($i % 10)])->getStatusCode());
        $this->assertContains(429, $codes);
    }

    public function test_the_price_is_the_shops_and_not_the_browsers(): void
    {
        $this->asBuyer($this->buyer);
        $this->add('5');

        foreach ([1, 0, 59900] as $total) {
            $this->post(route('shop.checkout.store'), $this->form(0, ['total' => $total, 'price' => 1, 'lines' => [['price' => 1]], 'payment_state' => 'paid', 'state' => 'delivered']));
        }

        $this->assertSame(0, ShopOrder::query()->count());

        // Less than nothing, or half a letter, is not a quantity.
        foreach (['-5', '0', '1e9', 'abc', '99999999999999999999'] as $qty) {
            $this->post(route('shop.cart.add'), ['slug' => $this->listing->slug, 'qty' => $qty])->assertRedirect();
        }

        $order = $this->place(600, ['payment_state' => 'paid', 'buyer_user_id' => (string) User::factory()->create()->id]);
        $part = $order->parts()->withoutGlobalScope('business')->sole();
        $this->assertSame([60000, SellerOrder::NEW, (string) $this->buyer->id], [(int) $order->total_paisa, $part->state, (string) $order->buyer_user_id]);
        $this->assertNotSame(SellerOrder::PAID, $part->payment_state);
        // The same form twice is one order.
        $this->add('5');
        $form = $this->form(600);
        $this->post(route('shop.checkout.store'), $form);
        $this->post(route('shop.checkout.store'), $form);
        $this->assertSame(2, ShopOrder::query()->count());
    }

    public function test_another_seller_opens_and_changes_no_order(): void
    {
        [, $part] = $this->bought();
        $this->rival();
        $this->assertGreaterThan(15, $this->tryAll(['sellerOrder' => (string) $part->id], '/^panel\./', 'কলেজ রোড'));
        $this->get(route('panel.seller_orders.index'))->assertOk()->assertDontSee('করিম মিয়া')->assertDontSee($part->number);
        $this->assertSame(SellerOrder::NEW, $part->refresh()->state);
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee('কলেজ রোড');
        // Staff who may only look do not accept.
        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.seller_orders.accept', $part))->assertForbidden();
        $this->post(route('panel.seller_orders.cancel', $part))->assertForbidden();
        $this->assertSame(SellerOrder::NEW, $part->refresh()->state);
    }

    // --------------------------------------------- complaints and disputes

    public function test_complaints_disputes_and_their_pictures_stay_between_the_two(): void
    {
        [$order, $part] = $this->bought();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $part = SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $this->asBuyer($this->buyer);
        $this->post(route('shop.order.complaint', [$order->number, $part->number]), ['kind' => 'wrong', 'body' => 'মসুর চেয়ে গোপনকথা পেয়েছি', 'photos' => [UploadedFile::fake()->image('a.jpg', 300, 200)]])->assertSessionHasNoErrors();
        Complaints::askHelp(Complaint::query()->withoutGlobalScopes()->sole(), (string) $this->buyer->id);
        $this->post(route('shop.order.dispute.store', [$order->number, $part->number]), ['wants' => 'all', 'body' => 'অর্ধেক ডাল গোপনকথা', 'photos' => [UploadedFile::fake()->image('b.jpg', 300, 200)]])->assertSessionHasNoErrors();
        $complaint = Complaint::query()->withoutGlobalScopes()->sole();
        $dispute = Dispute::query()->withoutGlobalScopes()->sole();
        $values = ['complaint' => $complaint->number, 'dispute' => $dispute->number];
        $photos = [[$complaint, 'complaint', (string) DB::table('complaint_photos')->value('id')], [$dispute, 'dispute', (string) DB::table('dispute_photos')->value('id')]];
        $before = [$complaint->state, $dispute->state, DB::table('complaint_messages')->count(), DB::table('dispute_messages')->count()];

        $strangers = ['/^(complaints|disputes)\./' => fn () => $this->asBuyer(), '/^panel\.(complaints|disputes)\./' => fn () => $this->rival()];

        foreach ($strangers as $names => $who) {
            $who();
            $this->assertGreaterThan(5, $this->tryAll($values, $names, 'গোপনকথা'));

            foreach ($photos as [$row, $key, $photo]) {
                $this->assertNotSame('', $photo);
                $this->tryAll([$key => $row->number, 'photo' => $photo], $names, 'গোপনকথা');
            }
        }

        // An admin whose work it is not.
        $this->signInAdmin(['content']);
        $this->tryAll($values, '/^admin\.(complaints|disputes)\./', 'গোপনকথা');
        $this->assertSame($before, [$complaint->refresh()->state, $dispute->refresh()->state, DB::table('complaint_messages')->count(), DB::table('dispute_messages')->count()]);
        // The buyer sees both.
        $this->asBuyer($this->buyer);
        $this->get(route('complaints.show', $complaint->number))->assertOk()->assertSee('গোপনকথা');
        $this->get(route('disputes.show', $dispute->number))->assertOk()->assertSee('গোপনকথা');
    }

    // ------------------------------------------------------ chat and offers

    public function test_a_talk_and_an_offer_stay_between_the_two(): void
    {
        SellerStores::save($this->business, ['is_published' => true, 'name' => 'রহিমের দোকান', 'slug' => 'rahim-shop', 'district' => 'dhaka', 'upazila' => null, 'show_phone' => false, 'has_pickup' => true], [], []);
        $variant = (string) $this->listing->variants()->value('id');
        PriceTalks::save($this->business, $this->listing->load('variants.item'), [$variant => ['is_on' => true, 'min_qty' => '10', 'lowest' => '95', 'auto_accept' => false]], $this->ownerId);
        $this->asBuyer($this->buyer);
        $this->post(route('account.chats.store'), ['listing' => $this->listing->slug, 'body' => 'গোপনকথা বলি', 'photos' => [UploadedFile::fake()->image('c.jpg', 300, 200)]])->assertSessionHasNoErrors();
        $page = $this->post(route('shop.offer.store', $this->listing->slug), ['variant' => $variant, 'qty' => '20', 'rate' => '90', 'district' => 'dhaka', 'note' => 'গোপনকথা হোটেলের'])->assertSessionHasNoErrors();
        $chat = ShopChat::query()->sole();
        $offer = PriceOffer::query()->sole();
        $photo = (string) DB::table('shop_chat_photos')->value('id');
        $offerKey = (string) basename((string) parse_url((string) $page->headers->get('Location'), PHP_URL_PATH));
        $before = [$offer->refresh()->state, DB::table('shop_chat_messages')->count(), DB::table('shop_chat_blocks')->count(), DB::table('shop_chat_reports')->count()];

        // The lowest price the seller takes is told to no buyer.
        $this->get(route('account.offers.show', $offerKey))->assertOk()->assertDontSee('৯৫')->assertDontSee('"lowest"', false);

        foreach (['/^account\.(chats|offers)\./' => fn () => $this->asBuyer(), '/^panel\.(shop_chats|price_offers)\./' => fn () => $this->rival()] as $names => $who) {
            $who();
            $this->assertGreaterThan(6, $this->tryAll(['chat' => (string) $chat->id, 'offer' => $offerKey, 'photo' => $photo], $names, 'গোপনকথা'));
        }

        // HisabDali reads a talk only when it was reported or there is a dispute.
        $this->signInAdmin(['support']);
        $this->tryAll(['chat' => (string) $chat->id, 'photo' => $photo], '/^admin\.shop_chats\.(show|photo)$/', 'গোপনকথা');
        $this->assertSame($before, [$offer->refresh()->state, DB::table('shop_chat_messages')->count(), DB::table('shop_chat_blocks')->count(), DB::table('shop_chat_reports')->count()]);
        $this->asBuyer($this->buyer);
        $this->get(route('account.chats.show', $chat))->assertOk()->assertSee('গোপনকথা');
    }

    // -------------------------------------------------- agents and couriers

    private function agent(string $name): DeliveryAgent
    {
        $user = User::factory()->create(['name' => $name]);
        $zones = [['district' => 'dhaka', 'upazila' => 'সাভার', 'unions' => []], ['district' => 'dhaka', 'upazila' => 'ধামরাই', 'unions' => []]];
        $picture = fn () => UploadedFile::fake()->image('p.jpg', 40, 30);
        $agent = Agents::apply($user, ['name' => $name, 'nid' => (string) random_int(1000000000, 9999999999), 'birth_date' => '1995-04-10', 'relative_name' => 'রহিমা বেগম', 'relative_mobile' => '+8801811223344', 'transport' => 'motorcycle',
            'days' => ['sat', 'sun'], 'from_time' => '09:00', 'to_time' => '18:00', 'note' => null], $zones, ['photo' => $picture(), 'nid_front' => $picture(), 'nid_back' => $picture()]);

        return Agents::approve($agent, $zones, 500000, 5, (string) User::factory()->create()->id);
    }

    public function test_an_agent_sees_only_the_own_work_and_the_papers_are_locked(): void
    {
        AgentSettings::fake(['enabled' => 1]);
        $mine = $this->agent('সোহেল রানা');
        $other = $this->agent('জামাল হোসেন');
        [, $part] = $this->bought();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        $job = AgentJobs::take($mine, AgentJobs::offer($this->business, $part->refresh(), (string) $mine->id, $this->ownerId));
        $state = $job->state;

        // Another agent, somebody who is none, and nobody.
        foreach ([fn () => $this->asBuyer(User::query()->findOrFail($other->user_id)), fn () => $this->asBuyer()] as $who) {
            $who();
            $this->assertGreaterThan(5, $this->tryAll(['job' => (string) $job->id], '/^agent\.jobs\./', 'কলেজ রোড'));
        }

        $this->asBuyer(User::query()->findOrFail($mine->user_id));
        $this->get(route('agent.jobs.show', $job))->assertOk()->assertSee('কলেজ রোড');
        $this->rival();
        $this->tryAll(['sellerOrder' => (string) $part->id, 'job' => (string) $job->id], '/^panel\.order_agent\./', 'কলেজ রোড');
        $this->assertSame($state, AgentJob::query()->withoutGlobalScopes()->findOrFail($job->id)->state);

        // The NID picture: its owner, and the admin who decides. On the disk nobody can look at it.
        $this->signInAdmin(['support']);
        $this->get(route('admin.delivery_agents.paper', [$mine, 'nid_front']))->assertForbidden();
        $this->asBuyer();
        $this->assertContains($this->get(route('agent.paper', 'nid_front'))->getStatusCode(), [302, 403, 404]);
        $this->asBuyer(User::query()->findOrFail($mine->user_id));
        $this->get(route('agent.paper', 'nid_front'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        foreach (Storage::disk(config('filesystems.default'))->allFiles() as $file) {
            if (str_contains($file, 'agent')) {
                $this->assertStringStartsNotWith("\xFF\xD8", (string) Storage::disk(config('filesystems.default'))->get($file), $file);
            }
        }

        $row = (array) DB::table('delivery_agents')->where('id', $mine->id)->first();
        $this->assertStringNotContainsString((string) $mine->nid, implode('|', array_diff_key($row, ['nid_last4' => 1])));
    }

    public function test_a_false_courier_finishes_no_order(): void
    {
        $this->seed([DeliveryClassSeeder::class, CourierSeeder::class]);
        $courier = Courier::query()->where('key', 'steadfast')->firstOrFail();
        $account = SellerAccounts::save($this->business, $courier, ['enabled' => true, 'sandbox' => false, 'auto_finish' => true], ['api_key' => 'ak-111', 'secret_key' => 'sk-222'], $this->ownerId);
        [, $part] = $this->bought();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        Http::fake(['portal.packzy.com/api/v1/create_order' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 1424107, 'invoice' => 'x', 'tracking_code' => 'TC1', 'status' => 'in_review']]),
            // What the company itself says: still on the way.
            'portal.packzy.com/*' => Http::response(['status' => 200, 'delivery_status' => 'pending'])]);
        Parcels::book($this->business, $part->refresh(), $courier, ['grams' => 5200, 'note' => null], $this->ownerId);
        SellerOrders::handOver($this->business, $part->refresh(), ['carrier_kind' => 'courier', 'carrier_name' => 'Steadfast'], $this->ownerId);
        $before = $part->refresh()->state;

        $this->postJson(route('courier.notice', str_repeat('x', 40)), ['consignment_id' => 1424107, 'status' => 'delivered'])->assertNotFound();
        // Even with the right address the words of the notice are not believed.
        $this->postJson(route('courier.notice', $account->refresh()->notice_key), ['consignment_id' => 1424107, 'status' => 'delivered', 'cod_amount' => 0])->assertOk();
        $this->assertSame($before, $part->refresh()->state);
        $this->rival();
        $parcel = Parcel::query()->withoutGlobalScopes()->sole();
        $this->assertGreaterThan(3, $this->tryAll(['parcel' => (string) $parcel->id], '/^panel\.parcels\./', 'TC1'));
        // The keys come back on no page.
        $this->asSeller();
        $this->get(route('panel.parcels.show', $parcel))->assertOk()->assertSee('TC1');
        $this->get(route('panel.seller_couriers.index'))->assertOk()->assertDontSee('sk-222')->assertDontSee('ak-111');
    }

    // ----------------------------------------------------------- what is typed

    public function test_a_script_in_a_name_or_a_note_stays_text(): void
    {
        [$order, $part] = $this->bought(['address' => 'বাসা <script>alert(1)</script>', 'note' => '"><img src=x onerror=alert(1)>']);
        SellerOrders::accept($this->business, $part, $this->ownerId);
        $pages = [route('shop.order', $order->number), route('shop.order.invoice', [$order->number, $part->number])];
        $this->asSeller();
        array_push($pages, route('panel.seller_orders.show', $part), route('panel.seller_orders.slip', $part), route('panel.seller_orders.invoice', $part));

        foreach ($pages as $i => $url) {
            $i < 2 ? $this->asBuyer($this->buyer) : $this->asSeller();
            $this->assertSame(200, ($page = $this->get($url))->getStatusCode(), $url);
            $page->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false);
        }

        $this->signInAdmin();
        $this->get(route('admin.shop_orders.show', $part->number))->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false);
    }

    public function test_a_file_that_only_calls_itself_a_picture_is_refused(): void
    {
        [$order, $part] = $this->bought();
        $url = route('shop.order.complaint', [$order->number, $part->number]);

        foreach ([UploadedFile::fake()->createWithContent('x.jpg', '<?php system($_GET["c"]);'), UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'), UploadedFile::fake()->createWithContent('x.html', '<script>1</script>')] as $file) {
            $this->post($url, ['kind' => 'wrong', 'body' => 'ভুল পণ্য এসেছে', 'photos' => [$file]])->assertSessionHasErrors();
        }

        $this->assertSame(0, Complaint::query()->withoutGlobalScopes()->count());
        $this->assertSame([], ComplaintPhotos::disk()->allFiles('platform/complaints'));

        // A real picture with a script behind it, and where it was taken in front: drawn again, both are gone.
        ob_start();
        imagejpeg(imagecreatetruecolor(60, 40));
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0GPSLatitude 23.8583";
        $dirty = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2).'<?php echo 1;';
        SellerStores::save($this->business, ['is_published' => true, 'name' => 'রহিমের দোকান', 'slug' => 'rahim-shop', 'district' => 'dhaka', 'upazila' => null, 'show_phone' => false, 'has_pickup' => true], [], []);
        $this->asBuyer($this->buyer);
        $this->post($url, ['kind' => 'wrong', 'body' => 'ভুল পণ্য এসেছে', 'photos' => [UploadedFile::fake()->createWithContent('d.jpg', $dirty)]])->assertSessionHasNoErrors();
        $this->post(route('account.chats.store'), ['listing' => $this->listing->slug, 'body' => 'ছবি দেখুন', 'photos' => [UploadedFile::fake()->createWithContent('d.jpg', $dirty)]])->assertSessionHasNoErrors();
        $files = [...array_map(fn ($f) => ComplaintPhotos::disk()->get($f), ComplaintPhotos::disk()->allFiles('platform/complaints')), ...array_map(fn ($f) => ChatPhotos::disk()->get($f), ChatPhotos::disk()->allFiles('platform/shop_chats'))];
        $this->assertGreaterThanOrEqual(2, count($files));

        foreach ($files as $bytes) {
            $this->assertStringStartsWith("\xFF\xD8", (string) $bytes);
            $this->assertStringNotContainsString('GPSLatitude', (string) $bytes);
            $this->assertStringNotContainsString('<?php', (string) $bytes);
        }
    }

    public function test_private_files_have_no_address_and_nobody_is_sent_away(): void
    {
        Storage::disk('local')->put('platform/secret.txt', 'গোপন');
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));

        foreach (['/storage/platform/secret.txt', '/storage/../app/private/platform/secret.txt', '/storage/platform%2Fsecret.txt?signature=1'] as $path) {
            $this->get($path)->assertNotFound();
        }

        // After signing in people come to a page of ours, whatever the address asks for.
        $this->visitor();
        $this->buyer->forceFill(['password' => 'Nobody-knows-1'])->save();
        $to = $this->post(route('login.store').'?redirect=https://evil.example&next=//evil.example', ['mobile' => '01755667788', 'password' => 'Nobody-knows-1', 'redirect' => 'https://evil.example', 'intended' => 'https://evil.example'])->headers->get('Location');
        $this->assertStringNotContainsString('evil', (string) $to);
    }

    public function test_forms_open_to_strangers_are_braked(): void
    {
        $this->visitor();

        foreach ([[route('shop.cart.add'), ['slug' => 'x', 'qty' => '1'], 120], [route('site.contact.store'), [], 10], [route('shop.location'), ['district' => ''], 60]] as [$url, $data, $most]) {
            for ($i = 0; $i < $most; $i++) {
                $this->assertNotSame(429, $this->post($url, $data)->getStatusCode(), $url.' '.$i);
            }

            $this->post($url, $data)->assertStatus(429);
        }
    }

    public function test_the_page_for_a_forgotten_password_does_not_say_what_it_did_not_do(): void
    {
        $this->visitor();
        $old = $this->buyer->password;
        $this->post(route('password.store'), ['mobile' => '01755667788', 'otp' => '123456', 'password' => 'Taken-over-1', 'password_confirmation' => 'Taken-over-1'])
            ->assertRedirect(route('password.request'))->assertSessionHasErrors('mobile')->assertSessionMissing('status');
        $this->assertSame($old, $this->buyer->refresh()->password);
    }

    public function test_a_name_like_a_formula_stays_text_in_a_spreadsheet(): void
    {
        $this->assertSame(["'=HYPERLINK(\"http://evil\")", "'+cmd|calc", "'@SUM(A1)", "'-cmd", '-', '-12.50', '+8801712345678', 'রহিম'],
            array_map(ReportExport::safeCell(...), ['=HYPERLINK("http://evil")', '+cmd|calc', '@SUM(A1)', '-cmd', '-', '-12.50', '+8801712345678', 'রহিম']));
    }
}
