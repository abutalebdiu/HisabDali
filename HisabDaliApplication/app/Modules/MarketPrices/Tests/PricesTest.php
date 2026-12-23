<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceReporter;
use App\Modules\MarketPrices\Support\Markets;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use App\Modules\MarketPrices\Support\Sources\FakePrices;
use App\Modules\MarketPrices\Support\Sources\PriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M29.01 Writing prices: the office, people, checking, agreeing, correcting. */
class PricesTest extends TestCase
{
    use PriceTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seedPrices();
    }

    private function refusal(\Closure $do): string
    {
        try {
            $do();
        } catch (PriceException $e) {
            return $e->reason;
        }

        return 'none';
    }

    public function test_a_new_price_of_the_office_keeps_the_old_row(): void
    {
        $first = $this->price('savar', 1000);
        $this->assertTrue($this->price('savar', 1000)->is($first));
        $second = $this->price('savar', 1100);
        $first->refresh();
        $this->assertNotNull($first->replaced_at);
        $this->assertSame($second->id, $first->replaced_by_id);
        $this->assertSame(1, MarketPrice::query()->counting()->count());
        // A price for a kg is the same thing in another unit.
        $kg = Prices::put($this->markets['savar'], $this->potato, 'wholesale', $this->day(), 3000, null, 'kg');
        $this->assertSame(3000000, $kg->low_milli);
        $this->assertSame($kg->id, $second->refresh()->replaced_by_id);
    }

    public function test_what_the_office_cannot_write(): void
    {
        $put = fn (array $with = []) => fn () => Prices::put(...array_replace(['market' => $this->markets['savar'], 'subject' => $this->potato, 'kind' => 'wholesale', 'day' => $this->day(), 'low' => 100000], $with));
        $this->assertSame('unit', $this->refusal($put(['unit' => 'litre'])));
        $this->assertSame('future', $this->refusal($put(['day' => $this->day(-1)])));
        $this->assertSame('order', $this->refusal($put(['high' => 90000])));
        $this->assertSame('sum', $this->refusal($put(['low' => 0])));
        $this->assertSame('kind', $this->refusal($put(['kind' => 'x'])));
        $this->assertSame('grade', $this->refusal($put(['grade' => 'নেই'])));
        $this->markets['savar']->forceFill(['state' => PriceMarket::CLOSED])->save();
        $this->assertSame('market_closed', $this->refusal($put()));
        $this->potato->forceFill(['is_active' => false])->save();
        $this->assertSame('subject_off', $this->refusal($put(['market' => $this->markets['dhamrai']])));
        $this->assertSame(0, MarketPrice::query()->count());
    }

    public function test_the_first_of_its_kind_and_a_far_one_wait_and_others_count_at_once(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $first = $this->tell($a, 1000);
        $this->assertSame(['waiting', 'first'], [$first->state, $first->waits_for]);
        $this->assertNull(PriceBook::now($this->potato->id, null, null));
        // His own waiting one makes no "usual" for the next.
        $this->assertSame('first', $this->tell($a, 1000, 'dhamrai')->waits_for);

        $this->price('dhamrai', 1000, 5);
        $this->assertSame('new', $this->tell($b, 1200)->state);
        // Exactly half and double still count.
        $this->assertSame('new', $this->tell(User::factory()->create(), 500, 'dhamrai')->state);
        $far = $this->tell(User::factory()->create(), 499, 'dhamrai');
        $this->assertSame(['waiting', 'far'], [$far->state, $far->waits_for]);
        $wide = Prices::tell(User::factory()->create(), $this->markets['dhamrai'], $this->potato, 'wholesale', $this->day(), 1000, 200000);
        $this->assertSame('far', $wide->waits_for);
    }

    public function test_three_people_who_agree_make_it_checked_but_one_business_counts_once(): void
    {
        $this->price('savar', 1000, 5);
        ['user' => $owner, 'business' => $business] = $this->signInOwner('farm');
        $staff = $this->signInStaff($business, 'manager');
        $this->tell($owner, 1200);
        $this->tell($staff, 1210);
        $this->assertSame('new', $this->tell(User::factory()->create(), 1220)->state);
        // Too far from the others to agree.
        $this->assertSame('new', $this->tell(User::factory()->create(), 1500)->state);
        $last = $this->tell(User::factory()->create(), 1100, back: 1);
        $this->assertSame('checked', $last->state);
        $this->assertSame(4, MarketPrice::query()->where('source', 'person')->where('state', 'checked')->count());
        $this->assertSame(1, MarketPrice::query()->where('source', 'person')->where('state', 'new')->count());
    }

    public function test_waiting_ones_that_agree_are_checked_too(): void
    {
        foreach ([3000, 3100] as $taka) {
            $this->assertSame('waiting', $this->tell(User::factory()->create(), $taka)->state);
        }

        $this->assertSame('checked', $this->tell(User::factory()->create(), 3200)->state);
        $this->assertSame(3, PriceBook::now($this->potato->id, null, null)->reports);
    }

    public function test_told_again_the_newer_one_counts_and_a_form_sent_twice_is_one(): void
    {
        $this->price('savar', 1000, 5);
        $user = User::factory()->create();
        $key = '0197f3a0-0000-7000-8000-000000000001';
        $tell = fn () => Prices::tell($user, $this->markets['savar'], $this->potato, 'wholesale', $this->day(), 110000, formKey: $key);
        $this->assertTrue($tell()->is($tell()));
        $new = $this->tell($user, 1150);
        $this->assertSame(1, MarketPrice::query()->counting()->where('user_id', $user->id)->count());
        $this->assertSame($new->id, MarketPrice::query()->where('form_key', $key)->value('replaced_by_id'));
        $this->assertSame(2, Prices::toldToday($user));
    }

    public function test_limits_a_day_and_how_old(): void
    {
        PriceSettings::fake(['daily_max' => 2]);
        $user = User::factory()->create();
        $this->assertSame('too_old', $this->refusal(fn () => $this->tell($user, 1000, back: 4)));
        $this->tell($user, 1000);
        $this->tell($user, 1000, 'dhamrai');
        $this->assertSame('too_many', $this->refusal(fn () => $this->tell($user, 1000, 'kaliakair')));
        PriceSettings::fake(['reports_on' => 0]);
        $this->assertSame('reports_off', $this->refusal(fn () => $this->tell(User::factory()->create(), 1000)));
    }

    public function test_refused_often_waits_always_and_a_trusted_one_is_checked(): void
    {
        PriceSettings::fake(['refused_max' => 2]);
        $this->price('savar', 1000, 5);
        $admin = User::factory()->create();
        $user = User::factory()->create();

        foreach (['savar', 'dhamrai'] as $market) {
            Prices::refuse($this->tell($user, 1000, $market), $admin, 'মিলছে না');
        }

        $row = $this->tell($user, 1000);
        $this->assertSame(['waiting', 'person'], [$row->state, $row->waits_for]);
        // He does not help others to agree either.
        $this->tell(User::factory()->create(), 1000);
        $this->assertSame('new', $this->tell(User::factory()->create(), 1000)->state);

        $reporter = User::factory()->create();
        Prices::trust($reporter, true, $admin);
        Prices::trust($reporter, true, $admin);
        $this->assertSame(['checked', 'reporter'], [($r = $this->tell($reporter, 1050, 'dhamrai'))->state, $r->source]);
        $this->assertSame('waiting', $this->tell($reporter, 9000, 'kaliakair')->state);
        Prices::trust($reporter, false, $admin);
        $this->assertSame(0, PriceReporter::query()->count());
    }

    public function test_deciding_and_correcting(): void
    {
        $admin = User::factory()->create();
        $row = $this->tell(User::factory()->create(), 1000);
        $this->assertSame('checked', Prices::approve($row, $admin)->state);
        $new = Prices::correct($row, $admin, 110000, null, 'maund', 'এক শূন্য কম ছিল');
        $this->assertSame([$new->id, 'admin', 'checked'], [$row->refresh()->replaced_by_id, $new->source, $new->state]);
        $this->assertSame('gone', $this->refusal(fn () => Prices::approve($row, $admin)));
        $again = Prices::correct($new, $admin, 3000, 3100, 'kg', 'কেজির দাম');
        $this->assertSame(1, MarketPrice::query()->counting()->count());
        Prices::refuse($again, $admin, 'ভুল বাজার');
        $this->assertSame('gone', $this->refusal(fn () => Prices::refuse($again, $admin, 'আবার')));
        $this->assertNull(PriceBook::now($this->potato->id, null, null));
        $this->assertDatabaseHas('audit_logs', ['event' => 'platform.market_price.corrected']);
    }

    public function test_names_are_taken_off_after_some_months_and_with_the_account(): void
    {
        $this->price('savar', 1000, 1);
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $old = $this->tell($a, 1000);
        $new = $this->tell($b, 1010);
        MarketPrice::query()->whereKey($old->id)->toBase()->update(['created_at' => now()->subMonths(13)]);
        $this->assertSame(1, Prices::forgetOld());
        $this->assertNull($old->refresh()->user_id);
        $this->assertSame($b->id, $new->refresh()->user_id);
        Markets::propose($b, ['name_bn' => 'নতুন হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id]);
        Prices::forget($b->id);
        $this->assertNull($new->refresh()->user_id);
        $this->assertSame(0, PriceMarket::query()->whereNotNull('proposed_by')->count());
        $this->assertSame(2, MarketPrice::query()->counting()->where('source', 'person')->count());
    }

    public function test_a_person_gets_the_own_prices_and_no_others_in_the_export(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $this->price('savar', 1000, 1);
        $this->tell($a, 1100);
        $this->tell($b, 1200);
        Markets::propose($a, ['name_bn' => 'নতুন হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id]);
        $sets = collect(ExportSets::personal($a))->keyBy('key');
        $rows = $sets['market_prices']['query']->get();
        $this->assertSame([110000, 'আলু', 'নয়াহাট'], [(int) $rows->sole()->told_low_paisa, $rows->sole()->product, $rows->sole()->market]);
        $this->assertSame('নতুন হাট', $sets['price_markets']['query']->get()->sole()->name_bn);
    }

    public function test_a_price_service_is_off_until_there_is_one(): void
    {
        $this->price('savar', 1000, 3);
        $row = ['market_id' => $this->markets['savar']->id, 'product' => 'potato', 'kind' => 'wholesale', 'unit' => 'maund', 'low' => 100000, 'high' => 110000];
        FakePrices::$rows = [$row, ['product' => 'nothing'] + $row, ['kind' => 'retail', 'unit' => 'litre'] + $row, ['market_id' => $this->markets['dhamrai']->id, 'low' => 1000000, 'high' => 1000000] + $row];
        $this->assertNull(PriceService::fetch());
        PriceSettings::fake(['service_on' => 1]);
        $this->assertNull(PriceService::fetch());
        config(['hisabdali.market_prices.source' => FakePrices::class]);
        $this->assertSame(['saved' => 1, 'left' => 3], PriceService::fetch());
        $this->assertSame('service', MarketPrice::query()->where('day', $this->day())->value('source'));
        FakePrices::$rows = [];
    }

    public function test_one_name_in_an_upazila(): void
    {
        $this->assertSame('market_there', $this->refusal(fn () => Markets::save(new PriceMarket, ['name_bn' => 'নয়া হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id])));
        $this->assertSame('none', $this->refusal(fn () => Markets::save(new PriceMarket, ['name_bn' => 'নয়াহাট', 'type' => 'haat', 'upazila_id' => $this->upazilas['dhamrai']->id])));
        $user = User::factory()->create();

        foreach (['এক', 'দুই', 'তিন'] as $name) {
            Markets::propose($user, ['name_bn' => $name.' হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id]);
        }

        $this->assertSame('too_many_markets', $this->refusal(fn () => Markets::propose($user, ['name_bn' => 'চার হাট', 'type' => 'haat', 'upazila_id' => $this->upazila->id])));
    }
}
