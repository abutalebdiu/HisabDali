<?php

namespace App\Modules\QrCodes\Tests;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\ProductCategory;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\User;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotSplits;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrConsent;
use App\Modules\QrCodes\Support\LotTrail;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrConsents;
use App\Modules\QrCodes\Support\QrFields;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\SellerOrders\Tests\SellerOrderTestSetup;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Stock\Support\OpeningStock;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M35.03 Where a crop lot comes from: harvest, area without the plot, the
 * farm's name only when agreed, the pesticide line, split lots, lots bought
 * from another business, and the link in the shop. Added by hand (batch 18).
 */
class QrLotTest extends TestCase
{
    use QrTestSetup;
    use RefreshDatabase;
    use SellerOrderTestSetup;

    private const FARM = 'সবুজ খামার';

    private Asset $plot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
        $this->seed(CropSeeder::class);
        LotTracker::forget();
        $this->business->forceFill(['name' => self::FARM, 'address' => 'গোপন গলি ৩'])->save();
        $this->switchOn($this->business);
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার'], $this->ownerId);
        $this->plot = $this->makeAsset($this->business, 'নদীর ধারের জমি', 'land', ['lat' => 23.858231, 'lng' => 90.266712]);
    }

    private function day(int $ago = 0): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
    }

    private function cycle(): Operation
    {
        $crop = Crop::where('key', 'rice')->firstOrFail();
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id, 'operation_type' => Operation::CROP_CYCLE, 'code' => 'CC-'.Str::upper(Str::random(4)), 'title' => 'আমন ধান, গোপন নাম',
            'status' => 'active', 'starts_on' => $this->day(100), 'crop_id' => $crop->id, 'asset_id' => $this->plot->id,
        ])->save();

        return $cycle;
    }

    private function lot(?Operation $cycle = null, int $ago = 3, string $kg = '600', string $grade = 'a'): Lot
    {
        $harvest = HarvestService::create($this->business, [
            'operation_id' => ($cycle ?? $this->cycle())->id, 'line_role' => Harvest::MAIN, 'qty' => $kg, 'unit_id' => $this->kg(), 'store_id' => $this->store->id,
            'harvested_on' => $this->day($ago), 'attributes' => ['grade' => $grade, 'moisture_pct' => '14.5'],
        ], userId: $this->ownerId)->fresh();

        return Lot::withoutGlobalScope('business')->findOrFail($harvest->lot_id);
    }

    private function sprayed(Operation $cycle, int $ago, array $over = []): void
    {
        $row = new Activity(['operation_id' => $cycle->id, 'activity_type' => 'pesticide', 'done_on' => $this->day($ago), 'asset_id' => $this->plot->id] + $over);
        $row->forceFill(['business_id' => $this->business->id] + array_intersect_key($over, ['status' => 1]))->save();
    }

    /** The farm's page of the lot as a stranger reads it. */
    private function page(QrCode $code)
    {
        return $this->asStranger($code->url());
    }

    private function shows(QrCode $code, array $on): QrCode
    {
        return QrCodes::show($code, array_replace(array_map(fn () => false, QrFields::FIELDS[$code->kind]), array_fill_keys($on, true)));
    }

    // ------------------------------------------------------------ own crop

    public function test_a_harvest_lot_tells_area_and_day_and_never_the_plot_or_the_name(): void
    {
        $upazila = Upazila::query()->first();
        $union = $upazila === null ? null : Union::query()->where('upazila_id', $upazila->id)->first();
        $this->plot->forceFill(['upazila_id' => $upazila?->id, 'union_id' => $union?->id, 'address' => 'পুকুরের উত্তর পাড়'])->save();
        $lot = $this->lot();
        $code = $this->codeFor($this->business, $lot);
        $page = $this->page($code);

        $page->assertOk()->assertSee(Crop::where('key', 'rice')->value('name_bn'))->assertSee(Display::date(CarbonImmutable::parse($this->day(3))))
            ->assertSee('ক (ভালো)')->assertSee($upazila?->label() ?? 'সাভার')
            ->assertDontSee(self::FARM)->assertDontSee('নদীর ধার')->assertDontSee('পুকুরের উত্তর')->assertDontSee('গোপন')->assertDontSee('23.85')->assertDontSee('90.26')
            ->assertDontSee($lot->lot_no)->assertDontSee('৬০০')->assertDontSee(__('qr_codes.public.pesticide'));
    }

    public function test_the_farms_name_needs_its_own_agreement_and_goes_at_once(): void
    {
        $code = $this->shows($this->codeFor($this->business, $this->lot()), ['farm_name', 'harvest']);
        $this->page($code)->assertOk()->assertDontSee(self::FARM);

        $this->backAs($this->owner);
        $this->post(route('panel.qr_codes.consent'))->assertSessionHasErrors('agree');
        $this->post(route('panel.qr_codes.consent'), ['agree' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.qr_codes.consent'), ['agree' => '1']);
        $this->assertSame([$this->ownerId, null], [(string) QrConsent::query()->sole()->given_by, QrConsent::query()->sole()->withdrawn_at]);
        $this->page($code)->assertOk()->assertSee(self::FARM);
        // The agreement alone shows nothing: the switch of the page counts too.
        $this->page($this->shows($code, ['harvest']))->assertDontSee(self::FARM);

        $this->shows($code, ['farm_name']);
        $this->backAs($this->owner);
        $this->delete(route('panel.qr_codes.consent.withdraw'))->assertRedirect();
        $this->page($code)->assertOk()->assertDontSee(self::FARM);
        $this->assertNotNull(QrConsent::withoutGlobalScope('business')->sole()->withdrawn_at);
        $this->backAs($this->owner);
        $this->get(route('panel.qr_codes.usual'))->assertOk()->assertSee(__('qr_codes.consent.old', ['from' => Display::date(CarbonImmutable::parse($this->day())), 'to' => Display::date(CarbonImmutable::parse($this->day()))]));
    }

    public function test_the_pesticide_line_says_what_the_farm_wrote_and_promises_nothing(): void
    {
        $cycle = $this->cycle();
        $this->sprayed($cycle, 40);
        $this->sprayed($cycle, 15);
        $this->sprayed($cycle, 1); // after this harvest
        $this->sprayed($cycle, 5, ['status' => Activity::CANCELLED]);
        $this->sprayed($this->cycle(), 4); // another crop
        $code = $this->codeFor($this->business, $this->lot($cycle));
        $this->page($code)->assertDontSee(__('qr_codes.public.pesticide_note'));
        $this->page($this->shows($code, ['pesticide']))->assertOk()->assertSee(__('qr_codes.public.pesticide_days', ['days' => '১২']))->assertSee(__('qr_codes.public.pesticide_note'));
        $this->sprayed($cycle, 3);
        $this->page($code)->assertSee(__('qr_codes.public.pesticide_same_day'));

        // Nothing written: nothing said, also not "none was used".
        $clean = $this->shows($this->codeFor($this->business, $this->lot()), ['pesticide']);
        $this->page($clean)->assertOk()->assertDontSee(__('qr_codes.public.pesticide'))->assertDontSee(__('qr_codes.public.pesticide_note'));
        $this->backAs($this->owner);
        $this->get(route('panel.qr_codes.show', $clean))->assertOk()->assertSee(__('qr_codes.live.empty'));
    }

    public function test_a_split_lot_keeps_the_trail_and_its_own_grade(): void
    {
        $lot = $this->lot();
        $first = LotSplits::split($this->business, $lot, $this->store, '200', $this->kg(), 'c', userId: $this->ownerId)->toLot;
        $second = LotSplits::split($this->business, $first, $this->store, '50', $this->kg(), userId: $this->ownerId)->toLot;
        $from = LotTrail::back($second, QrFields::FIELDS['lot']);
        $this->assertSame([(string) $lot->id, 2, false, null, 'c'], [(string) $from->lot->id, $from->splits, $from->bought, $from->stopped, $from->grade]);
        $this->page($this->codeFor($this->business, $second))->assertOk()->assertSee('গ (কম)')->assertSee(__('qr_codes.public.split'))->assertSee(Display::date(CarbonImmutable::parse($this->day(3))));

        // Taken back: the part no longer exists.
        $third = LotSplits::split($this->business, $lot, $this->store, '10', $this->kg(), userId: $this->ownerId);
        $code = $this->codeFor($this->business, $third->toLot);
        LotSplits::reverse($third, 'ভুল করে ভাগ করা', userId: $this->ownerId);
        $this->page($code)->assertStatus(410);
    }

    public function test_a_checked_seller_and_its_shop_are_told_as_they_are(): void
    {
        $code = $this->codeFor($this->business, $this->business);
        $profile = Sellers::for($this->business);
        $yes = __('qr_codes.public.checked_yes', ['date' => Display::date($profile->approved_at->copy()->timezone('Asia/Dhaka'))]);
        $this->page($code)->assertOk()->assertSee($yes)->assertDontSee(__('qr_codes.public.shop'));
        $store = SellerStores::blank($this->business);
        $store->forceFill(['name' => 'সবুজ দোকান', 'slug' => 'sobuj-dokan', 'is_published' => true, 'published_at' => now()])->save();
        $this->page($code)->assertSee('সবুজ দোকান')->assertSee(route('shop.store', 'sobuj-dokan'));

        // Its verification ends: neither the check nor the shop is claimed any more.
        $profile->forceFill(['status' => 'suspended'])->save();
        $this->page($code)->assertOk()->assertDontSee($yes)->assertSee(__('qr_codes.public.checked_no'))->assertDontSee('সবুজ দোকান');
    }

    public function test_goods_that_were_not_harvested_here_say_so(): void
    {
        $this->item->forceFill(['track_lots' => true])->save();
        OpeningStock::create($this->business, [['item_id' => $this->item->id, 'store_id' => $this->store->id, 'qty' => '10', 'unit_id' => $this->kg(), 'rate' => '80']], $this->day(), userId: $this->ownerId);
        $lot = Lot::query()->where('item_id', $this->item->id)->sole();
        $this->page($this->codeFor($this->business, $lot))->assertOk()->assertSee('মসুর ডাল')->assertSee(__('qr_codes.public.stopped.outside'))->assertDontSee(__('qr_codes.public.harvest'));
    }

    // ------------------------------------------- bought on HisabDali

    /** The farm sells rice from its lots to another business online; the buyer's lot. */
    private function soldTo(Business $shop, User $buyer, Item $rice, int $kg): Lot
    {
        $listing = $this->riceListing ??= $this->makeListing($rice);
        $data = $this->data($kg, ['lines' => [$this->line($kg, $listing)]]);
        $data['buyer']['user_id'] = (string) $buyer->id;
        $part = SellerOrders::place($this->business, $data);
        BuyerEntries::want($part, (string) $shop->id, 'purchase', (string) $buyer->id);
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part->refresh(), $this->ownerId);
        SellerOrders::handOver($this->business, $part->refresh(), ['carrier_kind' => 'courier', 'carrier_name' => 'কামাল', 'carrier_mobile' => '+8801812345678', 'tracking_no' => null], $this->ownerId);
        $cash = (string) MoneyAccounts::query($this->business)->firstOrFail()->getKey();
        $part = SellerOrders::delivered($this->business, $part->refresh(), $cash, $this->ownerId);
        $entry = BuyerEntry::query()->where('seller_order_id', $part->id)->firstOrFail();
        $this->assertSame([BuyerEntry::WRITTEN, null], [$entry->state, $entry->error]);
        $this->assertSame(SellerOrder::DELIVERED, $part->state);

        return Lot::withoutGlobalScope('business')->where('business_id', $shop->id)->where('source_ref_id', $entry->voucher_id)->sole();
    }

    private ?OnlineListing $riceListing = null;

    /** @return array{0: User, 1: Business, 2: Item} a buyer whose shop keeps the same rice in lots */
    private function buyer(Item $rice): array
    {
        $buyer = User::factory()->create(['locale' => 'bn']);
        $shop = BusinessSetup::create($buyer, ['name' => 'করিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'ধামরাই']);
        $this->switchOn($shop);
        $mine = new Item;
        $mine->forceFill(['business_id' => $shop->id, 'item_type' => 'goods', 'name' => $rice->name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'),
            'base_unit_id' => $rice->base_unit_id, 'track_stock' => true, 'track_lots' => true, 'status' => Item::ACTIVE])->save();

        return [$buyer, $shop, $mine];
    }

    public function test_a_lot_bought_from_another_business_shows_only_what_that_business_agreed_to(): void
    {
        $farmLot = $this->lot();
        $rice = $farmLot->item;
        [$buyer, $shop] = $this->buyer($rice);
        QrConsents::give($this->business, $this->ownerId);
        $code = $this->codeFor($shop, $this->soldTo($shop, $buyer, $rice, 5));
        $all = array_keys(QrFields::FIELDS['lot']);
        $this->shows($code, $all);
        $harvested = Display::date(CarbonImmutable::parse($this->day(3)));

        // The farm made no code for its lot: it agreed to nothing.
        $this->page($code)->assertOk()->assertSee(__('qr_codes.public.bought'))->assertSee(__('qr_codes.public.stopped.not_agreed'))
            ->assertDontSee($harvested)->assertDontSee(self::FARM)->assertDontSee('সাভার')->assertDontSee('ক (ভালো)');

        // It shows the day and the area, not its name or the grade.
        $theirs = $this->shows($this->codeFor($this->business, $farmLot), ['harvest', 'area']);
        $this->page($code)->assertOk()->assertSee($harvested)->assertSee('সাভার')->assertDontSee(self::FARM)->assertDontSee('ক (ভালো)');
        $this->actingAs($buyer)->withSession([CurrentBusiness::SESSION_KEY => $shop->id]);
        $this->freshAccess();
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertSee(__('qr_codes.live.held'))->assertDontSee(self::FARM);

        // The name too, until the farm takes its agreement back.
        $this->shows($theirs, ['harvest', 'area', 'farm_name']);
        $this->page($code)->assertSee(self::FARM);
        // The buyer may still show less.
        $this->page($this->shows($code, ['harvest']))->assertSee($harvested)->assertDontSee(self::FARM)->assertDontSee('সাভার');
        $this->shows($code, $all);
        QrConsents::withdraw($this->business, $this->ownerId);
        $this->page($code)->assertSee($harvested)->assertDontSee(self::FARM);

        // Switched off, stopped by HisabDali, module off, closed: nothing more of the farm.
        QrCodes::off($theirs);
        $this->page($code)->assertOk()->assertDontSee($harvested)->assertSee(__('qr_codes.public.stopped.not_agreed'));
        QrCodes::on($theirs);
        $this->page($code)->assertSee($harvested);
        $this->business->forceFill(['status' => 'closed'])->save();
        $this->page($code)->assertOk()->assertDontSee($harvested);
    }

    public function test_goods_from_two_lots_are_called_mixed(): void
    {
        $one = $this->lot(null, 9, '10');
        $two = $this->lot(null, 3, '100');
        $this->assertSame((string) $one->item_id, (string) $two->item_id);
        [$buyer, $shop] = $this->buyer($one->item);
        foreach ([$one, $two] as $lot) {
            $this->codeFor($this->business, $lot);
        }
        $code = $this->codeFor($shop, $this->soldTo($shop, $buyer, $one->item, 15));
        $this->page($code)->assertOk()->assertSee(__('qr_codes.public.stopped.mixed'))->assertDontSee(__('qr_codes.public.harvest'));

        // The next sale is from one lot only.
        $code = $this->codeFor($shop, $this->soldTo($shop, $buyer, $one->item, 15));
        $this->page($code)->assertOk()->assertSee(Display::date(CarbonImmutable::parse($this->day(3))))->assertDontSee(__('qr_codes.public.stopped.mixed'));
    }

    // --------------------------------------------------------------- shop

    public function test_the_product_page_links_to_the_lot_only_while_its_code_is_on(): void
    {
        $lot = $this->lot();
        $listing = $this->makeListing($lot->item);
        $url = route('shop.show', $listing->slug);
        $this->asStranger($url)->assertOk()->assertDontSee(__('qr_codes.public.product_link'));
        $code = $this->codeFor($this->business, $lot);
        $this->asStranger($url)->assertOk()->assertSee(__('qr_codes.public.product_link'))->assertSee($code->url());
        QrCodes::off($code);
        $this->asStranger($url)->assertOk()->assertDontSee(__('qr_codes.public.product_link'));
        QrCodes::on($code);
        $this->switchOn($this->business, false);
        $this->asStranger($url)->assertOk()->assertDontSee(__('qr_codes.public.product_link'));
    }

    public function test_the_lot_page_has_the_card_and_the_pages_are_in_english_too(): void
    {
        $lot = $this->lot();
        $this->backAs($this->owner);
        $this->withSession(['locale' => 'en'])->get(route('panel.lots.show', $lot))->assertOk()->assertSee('Make QR code');
        $this->post(route('panel.qr_codes.store'), ['kind' => 'lot', 'subjects' => [$lot->id]])->assertRedirect();
        $code = QrCode::query()->sole();
        $this->shows($code, array_keys(QrFields::FIELDS['lot']));
        foreach ([route('panel.lots.show', $lot), route('panel.qr_codes.show', $code), $code->url(), route('panel.qr_codes.print', ['codes' => [$code->id]])] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/qr_codes\.[a-z_]+/', preg_replace('~(name|id|for|href|action|value)="[^"]*"~', '', $html), $url);
        }
        $this->get($code->url())->assertSee('Day of harvest')->assertSee('Savar');
    }
}
