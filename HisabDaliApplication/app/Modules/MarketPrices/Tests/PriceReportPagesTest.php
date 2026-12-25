<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M29.01 The pages on which a farmer tells a price or names a market. */
class PriceReportPagesTest extends TestCase
{
    use PriceTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedPrices();
    }

    /** @return array{user: User, business: Business} an owner of a farm in Savar with M29 on */
    private function farm(): array
    {
        $in = $this->signInOwner('farm');
        BusinessModule::query()->updateOrCreate(['business_id' => $in['business']->id, 'module' => 'M29'], ['enabled' => true]);
        $this->openBusinessAs($in['user'], $in['business']);

        return $in;
    }

    private function form(array $with = []): array
    {
        return $with + ['subject' => $this->potato->id, 'market' => $this->markets['savar']->id, 'kind' => 'wholesale', 'unit' => 'maund', 'day' => $this->today, 'low' => '১,২০০', 'high' => '১২৫৫.৫০', 'form_key' => (string) Str::uuid()];
    }

    public function test_a_farmer_tells_a_price_in_bangla_digits(): void
    {
        $user = $this->farm()['user'];
        $this->price('savar', 1100, 3);
        $this->get(route('panel.price_reports.create'))->assertOk()->assertSee('আলু')->assertSee(route('panel.price_reports.create', ['subject' => $this->potato->id]), false);
        $this->get(route('panel.price_reports.create', ['subject' => $this->potato->id, 'market' => $this->markets['dhamrai']->id]))->assertOk()
            ->assertSeeInOrder(['নিজের উপজেলা', 'নয়াহাট', 'নিজের জেলা', 'ঘাট বাজার', 'নিজের বিভাগ', 'বড় আড়ত', 'অন্য এলাকা', 'দূরের হাট'])->assertSee('value="'.$this->markets['dhamrai']->id.'" selected', false)->assertSee('মাঝারি')->assertDontSee('লিটার');

        $form = $this->form();
        $this->post(route('panel.price_reports.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.price_reports.index'));
        $this->post(route('panel.price_reports.store'), $form)->assertRedirect(route('panel.price_reports.index'));
        $row = MarketPrice::query()->where('source', 'person')->sole();
        $this->assertSame([120000, 125550, 'new', $user->id, ''], [$row->told_low_paisa, $row->told_high_paisa, $row->state, $row->user_id, $row->grade]);
        $this->get(route('panel.price_reports.index'))->assertOk()->assertSee('প্রতি মণ ৳১,২০০ থেকে ৳১,২৫৫.৫০')->assertSee('প্রতি কেজি ৳৩০ থেকে ৳৩১.৩৯')->assertSee('মানুষের জানানো');
    }

    public function test_wrong_forms_come_back_with_the_product_picked(): void
    {
        $this->farm();
        $back = route('panel.price_reports.create', ['subject' => $this->potato->id]);

        foreach ([['low' => ''], ['low' => 'abc'], ['low' => '0'], ['high' => '100'], ['unit' => 'x'], ['day' => $this->day(-1)], ['market' => (string) Str::uuid()], ['kind' => '']] as $wrong) {
            $this->post(route('panel.price_reports.store'), $this->form($wrong))->assertRedirect($back)->assertSessionHasErrors(array_key_first($wrong));
        }

        $this->post(route('panel.price_reports.store'), $this->form(['unit' => 'litre']))->assertRedirect($back)->assertSessionHasErrors('unit');
        $this->post(route('panel.price_reports.store'), $this->form(['day' => $this->day(5)]))->assertRedirect($back)->assertSessionHasErrors('day');
        $this->assertSame(0, MarketPrice::query()->count());
    }

    public function test_a_refused_price_shows_its_reason_to_its_teller_only(): void
    {
        $user = $this->farm()['user'];
        $other = $this->tell(User::factory()->create(['name' => 'অন্য একজন']), 777);
        Prices::refuse($this->tell($user, 1000), User::factory()->create(), 'একক মিলছে না');
        $this->get(route('panel.price_reports.index'))->assertOk()->assertSee('একক মিলছে না')->assertDontSee('৳৭৭৭')->assertDontSee('অন্য একজন');
        $this->assertSame('waiting', $other->state);
    }

    public function test_limits_and_the_switch_are_said_plainly(): void
    {
        $user = $this->farm()['user'];
        PriceSettings::fake(['daily_max' => 1]);
        $this->tell($user, 1000);
        $this->get(route('panel.price_reports.create'))->assertOk()->assertSee(__('market_prices.tell.none_left'));
        $this->post(route('panel.price_reports.store'), $this->form(['market' => $this->markets['dhamrai']->id]))->assertSessionHasErrors('low');
        PriceSettings::fake(['reports_on' => 0]);

        foreach (['index', 'create', 'market'] as $page) {
            $this->get(route('panel.price_reports.'.$page))->assertOk()->assertSee(__('market_prices.errors.reports_off'));
        }
    }

    public function test_a_market_is_proposed(): void
    {
        $user = $this->farm()['user'];
        $this->get(route('panel.price_reports.market'))->assertOk()->assertSee('value="'.$this->upazila->id.'" selected', false);
        $this->post(route('panel.price_reports.market.store'), ['name_bn' => 'নয়াহাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id])->assertSessionHasErrors('name_bn');
        $this->post(route('panel.price_reports.market.store'), ['name_bn' => 'শনির হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id, 'days' => ['6'], 'state' => 'active'])->assertSessionHasNoErrors()->assertRedirect(route('panel.price_reports.index'));
        $market = PriceMarket::query()->where('name_bn', 'শনির হাট')->sole();
        $this->assertSame(['proposed', $user->id, ['6'], $this->upazila->district_id], [$market->state, $market->proposed_by, $market->days, $market->district_id]);
        $this->get(route('panel.price_reports.index'))->assertSee('শনির হাট');
        // Prices of it wait until it is in the list.
        $this->post(route('panel.price_reports.store'), $this->form(['market' => $market->id]))->assertSessionHasErrors('market');
    }

    public function test_only_with_the_right_and_the_module(): void
    {
        $business = $this->farm()['business'];
        $this->signInStaff($business, 'viewer');
        $this->get(route('panel.price_reports.create'))->assertForbidden();
        $this->post(route('panel.price_reports.store'), $this->form())->assertForbidden();
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.price_reports.index'))->status());
    }

    public function test_pages_in_english_have_all_words(): void
    {
        $user = $this->farm()['user'];
        $this->tell($user, 1000);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.price_reports.index'), route('panel.price_reports.create'), route('panel.price_reports.create', ['subject' => $this->potato->id]), route('panel.price_reports.market')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(market_prices|price_markets|price_subjects)\.[a-z_]+/', preg_replace('/(href|action|src|id|name|for)="[^"]*"/', '', strip_tags($html, '<a>')), $url);
        }

        $keys = fn (string $lang, string $file) => array_keys(Arr::dot(require base_path("app/Modules/MarketPrices/lang/{$lang}/{$file}.php")));

        foreach (['market_prices', 'price_markets', 'price_subjects'] as $file) {
            $this->assertSame([], array_merge(array_diff($keys('bn', $file), $keys('en', $file)), array_diff($keys('en', $file), $keys('bn', $file))));
        }
    }
}
