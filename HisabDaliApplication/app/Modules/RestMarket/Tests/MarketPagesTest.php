<?php

namespace App\Modules\RestMarket\Tests;

use App\Models\BusinessModule;
use App\Models\Role;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\RestMarket\Database\Seeders\RestMarketDemo;
use App\Modules\RestMarket\Models\RestBuyRow;
use App\Modules\RestMarket\Models\RestMarket;
use App\Modules\RestMarket\Support\MarketReport;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMarket\Support\Things;
use App\Modules\RestWaste\Models\RestWaste;
use App\Modules\RestWaste\Support\Waste;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.04 The pages of the market and of wasted food: Bangla digits, the list, the report, who sees what, another business, both languages, the demo. Added by hand (batch 46). */
class MarketPagesTest extends TestCase
{
    use MarketSetup;
    use PageWalk;
    use RefreshDatabase;

    private const PAGES = ['/panel/rest_market', '/panel/rest_market/create', '/panel/rest_market/list', '/panel/rest_market/report', '/panel/rest_waste', '/panel/rest_waste/create', '/panel/rest_waste/report'];

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-20', 'paid' => 'all', 'account_id' => $this->cash, 'goods' => [['name' => 'গরুর মাংস', 'qty' => '১২.৫', 'unit_id' => $this->unit('kg'), 'sum' => '৯,৩৭৫', 'new' => '1'], ['name' => 'এলাচ', 'qty' => '৫০০ গ্রাম', 'unit_id' => '', 'sum' => '1500.50', 'new' => '1'], ['name' => '', 'qty' => '', 'unit_id' => '', 'sum' => '']]];
    }

    public function test_the_market_through_the_form(): void
    {
        $this->post('/panel/rest_market', $this->form(['loose' => [['words' => 'কলাপাতা', 'sum' => '৮০']]]))->assertSessionHasNoErrors();
        $m = RestMarket::query()->sole();
        $this->assertSame([12500, 500, 9375_00 + 1500_50 + 80_00], [$this->held('গরুর মাংস'), $this->held('এলাচ'), $m->total()]);
        $this->get('/panel/rest_market/'.$m->id)->assertOk()->assertSee('কলাপাতা')->assertSee(Money::show($m->total()));
        $this->get('/panel/rest_market')->assertOk()->assertSee(Money::show($m->total()));
        // The common page of purchases opens too, though the module is off.
        $this->get('/panel/purchases/'.$m->purchase_id)->assertOk();

        // Refused: back to the form with what was typed.
        $from = fn () => $this->from('/panel/rest_market/create');
        $from()->post('/panel/rest_market', $this->form(['goods' => [['name' => 'গরুর মাংশ', 'qty' => '2', 'sum' => '1500']]]))->assertRedirect('/panel/rest_market/create')->assertSessionHasErrors('goods.0.name');
        $this->get('/panel/rest_market/create')->assertOk()->assertSee('গরুর মাংশ');
        $from()->post('/panel/rest_market', $this->form(['paid' => 'none']))->assertSessionHasErrors('who');
        $from()->post('/panel/rest_market', $this->form(['paid' => 'part', 'paid_now' => '']))->assertSessionHasErrors('paid_now');
        $from()->post('/panel/rest_market', $this->form(['day' => '2027-01-21']))->assertSessionHasErrors('day');
        $from()->post('/panel/rest_market', $this->form(['goods' => 'x', 'party_id' => ['y']]))->assertSessionHasErrors(['goods', 'party_id']);
        $this->get('/panel/rest_market/create')->assertOk();
        $this->assertSame(1, RestMarket::query()->count());

        // Owed: a new supplier, and the way to pay him.
        $this->post('/panel/rest_market', $this->form(['paid' => 'part', 'paid_now' => '৫,০০০', 'who' => 'মাংসের দোকান']))->assertSessionHasNoErrors();
        $owed = RestMarket::query()->whereKeyNot($m->id)->sole();
        $this->get('/panel/rest_market/'.$owed->id)->assertOk()->assertSee(route('panel.supplier_payments.create', ['party' => $owed->purchase->party_id]), false);
        $this->get(route('panel.supplier_payments.create', ['party' => $owed->purchase->party_id]))->assertOk();

        $this->post('/panel/rest_market/'.$m->id.'/undo', ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post('/panel/rest_market/'.$m->id.'/undo', ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertFalse($m->fresh()->stands());
        $this->get('/panel/rest_market/'.$m->id)->assertOk()->assertSee('ভুল লেখা হয়েছে');
        // No sum in our own line of the audit log.
        $said = DB::table('audit_logs')->where('event', 'service.restaurant.market.created')->pluck('summary')->implode(' ');
        $this->assertStringNotContainsString('৳', $said);
    }

    public function test_the_list_becomes_the_form_and_yesterday_gives_its_things(): void
    {
        $this->market([['Fish', '4', 1600_00], ['Rice', '50', 3500_00]], ['day' => '2027-01-19']);
        $this->item('Fish')->forceFill(['low_stock_qty' => 5])->save();
        $this->get('/panel/rest_market/list')->assertOk()->assertSee(__('rest_market.list.low'));
        $this->post('/panel/rest_market/list', ['low' => [(string) $this->item('Fish')->id, (string) $this->item('Rice')->id], 'new' => [['words' => 'Lemon', 'qty' => '২০ পিস'], ['words' => '', 'qty' => '']]])->assertSessionHasNoErrors();
        // Rice is not low, so it cannot be put on that way.
        $rows = RestBuyRow::query()->orderBy('sort')->get();
        $this->assertSame(['Fish', 'Lemon'], $rows->pluck('words')->all());
        $this->assertSame((string) $this->item('Fish')->id, $rows[0]->item_id);
        $this->get('/panel/rest_market/list')->assertOk()->assertDontSee(__('rest_market.list.low'))->assertSee("Fish\nLemon - ২০ পিস", false);

        $said = fn ($r, bool $got) => ['words' => $r->words, 'qty' => $r->qty] + ($got ? ['bought' => '1'] : []);
        $this->post('/panel/rest_market/list', ['list' => [(string) $rows[0]->id => $said($rows[0], false), (string) $rows[1]->id => $said($rows[1], true)]])->assertSessionHasNoErrors();
        $this->get('/panel/rest_market/create?from=list')->assertOk()->assertSee('value="Lemon"', false)->assertSee('name="buy[]" value="'.$rows[1]->id.'"', false)->assertDontSee('value="Fish" list', false);
        $this->post('/panel/rest_market', $this->form(['buy' => [(string) $rows[1]->id], 'goods' => [['name' => 'Lemon', 'qty' => '20', 'unit_id' => $this->unit('piece'), 'sum' => '100', 'new' => '1']]]))->assertSessionHasNoErrors();
        $this->assertSame(['Fish'], RestBuyRow::query()->pluck('words')->all());

        // The things of yesterday without their sums, how much it was only as a hint.
        $html = (string) $this->get('/panel/rest_market/create?from=last')->assertOk()->getContent();
        $this->assertStringContainsString('name="goods[0][name]" value="Fish"', $html);
        $this->assertStringContainsString('name="goods[1][name]" value="Rice"', $html);
        $this->assertMatchesRegularExpression('/name="goods\[1\]\[qty\]" value=""[^>]*placeholder="৫০"/', $html);
        $this->assertMatchesRegularExpression('/name="goods\[1\]\[sum\]" value=""/', $html);
        // Emptied, it leaves the list.
        $this->post('/panel/rest_market/list', ['list' => [(string) $rows[0]->id => ['words' => '', 'qty' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(0, RestBuyRow::query()->count());
    }

    public function test_the_report_says_what_got_dearer(): void
    {
        app()->setLocale('en');
        $this->market([['Beef', '10', 7000_00]], ['day' => '2027-01-08']);
        $this->market([['Beef', '10', 7200_00]], ['day' => '2027-01-12']); // the week from Saturday the 9th
        $this->market([['Beef', '5', 3750_00], ['Rice', '10', 700_00]], ['day' => '2027-01-20', 'loose' => [['words' => 'Leaves', 'paisa' => 50_00]]]);
        $gone = $this->market([['Beef', '1', 5000_00]]);
        Markets::undo($gone, 'Written wrongly', $this->by);

        $of = fn (string $by) => MarketReport::report($this->business, ReportPeriod::make('this_month'), $by);
        $day = $of('day');
        $this->assertSame([3, '৳18,650.00', '৳50.00', '৳18,700.00'], [count($day['rows']), $day['totals']['stock'], $day['totals']['loose'], $day['totals']['total']]);
        $thing = $of('thing')['rows'][0];
        $this->assertSame(['Beef', '3', '25 kg', '৳17,950.00', '৳718.00 / kg'], [$thing['name'], $thing['times'], $thing['qty'], $thing['total'], $thing['each']]);
        $price = $of('price');
        $beef = $price['rows'][0];
        $this->assertSame(['৳700.00', '৳720.00', '৳750.00', '+৳30.00'], [$beef['w2027-01-02'], $beef['w2027-01-09'], $beef['w2027-01-16'], $beef['change']]);
        $this->assertCount(1, $price['dearer']);
        $this->get('/panel/rest_market/report?by=price')->assertOk();

        foreach (['day', 'thing', 'price'] as $by) {
            foreach (['pdf', 'xlsx', 'csv'] as $format) {
                $this->get("/panel/rest_market/report?by=$by&export=$format")->assertOk();
            }
        }
        foreach (['day', 'thing', 'reason'] as $by) {
            $this->get("/panel/rest_waste/report?by=$by&export=xlsx")->assertOk();
        }
    }

    public function test_quantities_as_they_are_said(): void
    {
        $units = Things::units(collect());
        $read = fn (string $s) => ($r = Things::read($s, $units)) === null ? null : [$r[0], $units->firstWhere('id', $r[1])?->key];
        $this->assertSame([['12.5', null], ['500', 'gram'], ['30', 'piece'], ['2', 'kg'], ['1500', 'ml'], ['3', 'hali'], ['1.5', 'litre']], array_map($read, ['১২.৫', '৫০০ গ্রাম', '30 pcs', '২ কেজি', '1,500 ml', '৩ হালি', '1.5 L']));
        $this->assertSame([null, null, null, null, null], array_map($read, ['', '0', '-3', 'half kg', '5 baskets']));
    }

    public function test_wasted_food_through_the_form_and_who_sees_what_it_cost(): void
    {
        $this->market([['Beef', '10', 7000_00]]);
        $item = (string) $this->dish('Biryani', 300, null, ['Beef' => ['2', 'kg']])->sizes()->first()->item_id;
        $form = ['form_key' => (string) Str::uuid(), 'day' => '2027-01-20', 'reason' => 'left', 'reason_words' => '', 'dishes' => [['item_id' => $item, 'qty' => '৩'], ['item_id' => '', 'qty' => '']], 'goods' => [['item_id' => '', 'qty' => '', 'unit_id' => '']]];
        $this->post('/panel/rest_waste', $form)->assertRedirect('/panel/rest_waste')->assertSessionHasNoErrors();
        $this->get('/panel/rest_waste')->assertOk()->assertSee(Money::show(420_00));
        $from = fn () => $this->from('/panel/rest_waste/create');
        $from()->post('/panel/rest_waste', ['form_key' => (string) Str::uuid(), 'reason' => ''] + $form)->assertSessionHasErrors('reason');
        $from()->post('/panel/rest_waste', ['form_key' => (string) Str::uuid(), 'reason' => 'other'] + $form)->assertSessionHasErrors('reason_words');
        $from()->post('/panel/rest_waste', ['form_key' => (string) Str::uuid(), 'dishes' => []] + $form)->assertSessionHasErrors('form');
        $this->get('/panel/rest_waste/create')->assertOk();
        $row = RestWaste::query()->sole();

        // A helper who writes the market sees the plates, not what a plate costs, and no recipe.
        $this->only(['service.restaurant.market.view', 'service.restaurant.market.record']);
        $this->get('/panel/rest_waste')->assertOk()->assertSee('Biryani')->assertDontSee(Money::show(420_00))->assertDontSee(__('rest_waste.sums.waste'));
        $this->get('/panel/rest_waste/report?by=thing')->assertOk()->assertDontSee(Money::show(420_00))->assertDontSee(__('rest_waste.report.staff_cost'));
        $this->post('/panel/rest_waste/'.$row->id.'/undo', ['why' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertFalse($row->fresh()->stands());

        // Who only looks writes nothing; who has no key sees nothing.
        $this->only(['service.restaurant.market.view']);
        $this->get('/panel/rest_market')->assertOk()->assertDontSee(route('panel.rest_market.create'), false);
        foreach (['/panel/rest_market/create', '/panel/rest_waste/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/panel/rest_market', $this->form())->assertForbidden();
        $this->post('/panel/rest_waste', $form)->assertForbidden();
        $this->only(['service.restaurant.order.view']);
        foreach (self::PAGES as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_another_house_and_a_house_without_the_module(): void
    {
        $m = $this->market([['Fish', '4', 1600_00]]);
        $fish = (string) $this->item('Fish')->id;
        $row = Waste::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'reason' => 'spoilt', 'goods' => [['item_id' => $fish, 'qty' => '1']]], $this->by)->first();
        $list = tap((new RestBuyRow)->forceFill(['business_id' => $this->business->id, 'words' => 'Salt']))->save();

        [, $other] = $this->owner('restaurant');
        $this->restaurantOn($other);
        $this->get('/panel/rest_market/'.$m->id)->assertNotFound();
        $this->post('/panel/rest_market/'.$m->id.'/undo', ['reason' => 'Not mine at all'])->assertNotFound();
        $this->post('/panel/rest_waste/'.$row->id.'/undo', ['why' => 'Not mine at all'])->assertNotFound();
        $this->post('/panel/rest_market/list', ['list' => [(string) $list->id => ['words' => 'Changed']]]);
        $this->assertSame('Salt', $list->fresh()->words);
        $this->from('/panel/rest_waste/create')->post('/panel/rest_waste', ['form_key' => (string) Str::uuid(), 'day' => '2027-01-20', 'reason' => 'spoilt', 'goods' => [['item_id' => $fish, 'qty' => '1']]])->assertSessionHasErrors('goods.0.item_id');
        $this->get('/panel/rest_market')->assertOk()->assertDontSee('Fish');

        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $other->id)->where('module', 'M82')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get('/panel/rest_market')->status());
    }

    public function test_every_link_and_button_in_both_languages_and_the_demo(): void
    {
        // Without anything yet.
        foreach (self::PAGES as $url) {
            $this->get($url)->assertOk();
        }

        $this->market([['Beef', '100', 70000_00], ['Rice', '100', 7000_00]], ['day' => '2027-01-02', 'paid_paisa' => 0, 'who' => 'Shop']);
        $this->dish('Biryani', 300, 160, ['Beef' => ['2', 'kg'], 'Rice' => ['1', 'kg']]);
        $this->dish('Soup', 60);
        RestMarketDemo::fill($this->business, $this->by);
        $counts = fn () => [RestMarket::query()->count(), RestWaste::query()->count(), RestBuyRow::query()->count(), DB::table('vouchers')->count()];
        $before = $counts();
        $this->assertSame([4, 4, 3], array_slice($before, 0, 3));
        RestMarketDemo::fill($this->business, $this->by);
        $this->assertSame($before, $counts());
        $this->booksEven();
        // After a rollback the vouchers are there still, and nothing is bought twice.
        RestMarket::query()->delete();
        RestWaste::query()->delete();
        RestMarketDemo::fill($this->business, $this->by);
        $this->assertSame([0, 0, 3, $before[3]], $counts());
        $this->market([['Beef', '1', 700_00]], ['paid_paisa' => 0, 'who' => 'Shop', 'loose' => [['words' => 'Leaves', 'paisa' => 50_00]]]);
        RestBuyRow::query()->first()->forceFill(['bought_at' => now()])->save();
        Waste::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'reason' => 'staff', 'dishes' => [['item_id' => (string) DB::table('rest_dish_sizes')->value('item_id'), 'qty' => '1']]], $this->by);

        $names = ['Beef', 'Rice', 'Biryani', 'Soup', 'Shop', 'Leaves', $this->business->name, $this->user->name, 'শসা (নমুনা)', 'কাঁচামরিচ (নমুনা)', 'লেবু (নমুনা)', 'টিস্যু (নমুনা)', '১ কেজি', '২০ পিস', '৫ প্যাকেট', 'বাজারের দোকান (নমুনা)'];

        foreach (['bn', 'en'] as $locale) {
            $walk = $this->walkPages(self::PAGES, '#^/panel/(rest_market|rest_waste)#', $locale, $names);
            $this->assertSame([], $walk['faults'], $locale);
            $this->assertGreaterThan(12, $walk['pages']);
        }
    }

    /** @param list<string> $keys */
    private function only(array $keys): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->id)->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => $key]);
        }

        $this->freshAccess();
    }
}
