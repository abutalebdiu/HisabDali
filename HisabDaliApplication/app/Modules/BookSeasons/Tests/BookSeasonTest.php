<?php

namespace App\Modules\BookSeasons\Tests;

use App\Models\BusinessModule;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Tests\BookSetup;
use App\Modules\BookSeasons\Models\BookSeason;
use App\Modules\BookSeasons\Support\SeasonFigures;
use App\Modules\BookSeasons\Support\SeasonPlan;
use App\Modules\BookSeasons\Support\SeasonSettings;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\SchoolOrders\Support\Schools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M66.04 The season of a book shop: days, plan, what to buy, how it goes, what is left. The clock stands at 28 December 2026. Added by hand (batch 40) in place of the generated CRUD tests. */
class BookSeasonTest extends TestCase
{
    use BookSetup;
    use RefreshDatabase;

    private function season(string $from = '2026-12-01', string $to = '2027-02-28', string $name = 'New year'): BookSeason
    {
        return SeasonPlan::save($this->business, null, ['name' => $name, 'starts_on' => $from, 'ends_on' => $to, 'note' => null], $this->by());
    }

    /** @return array<string, mixed> the row of one good in the plan */
    private function row(BookSeason $season, BookGood $good): array
    {
        return SeasonFigures::plan($this->business, $season, collect([BookGood::query()->with(['item.stockCost', 'item.baseUnit'])->findOrFail($good->id)]))->first();
    }

    public function test_a_season_is_written_and_two_never_share_days(): void
    {
        $this->words($this->get(route('panel.book_seasons.index')))->assertSee(__('book_seasons.none'));
        $this->words($this->get(route('panel.book_seasons.create')))->assertSee('2026-12-01')->assertSee('2027-02-28');
        $this->post(route('panel.book_seasons.store'), ['name' => 'নতুন বছর', 'starts_on' => '২০২৬-১২-০১', 'ends_on' => '২০২৭-০২-২৮'])->assertSessionHasNoErrors();
        $season = BookSeason::query()->sole();
        $this->assertSame([['2026-12-01', '2027-02-28'], ['2025-12-01', '2026-02-28'], 'now'], [$season->span(), $season->yearBefore(), $season->stage()]);

        $this->post(route('panel.book_seasons.store'), ['name' => 'নতুন বছর', 'starts_on' => '2028-01-01', 'ends_on' => '2028-02-01'])->assertSessionHasErrors('name');
        $this->post(route('panel.book_seasons.store'), ['name' => 'আরেকটা', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-01'])->assertSessionHasErrors('starts_on');
        $this->post(route('panel.book_seasons.store'), ['name' => 'উল্টো', 'starts_on' => '2028-02-01', 'ends_on' => '2028-01-01'])->assertSessionHasErrors('ends_on');
        $this->post(route('panel.book_seasons.store'), ['name' => 'লম্বা', 'starts_on' => '2028-01-01', 'ends_on' => '2029-06-01'])->assertSessionHasErrors('ends_on');

        // The end of a February stays the end of a February.
        $this->assertSame(['2026-12-01', '2027-02-28'], $this->season('2027-12-01', '2028-02-29', 'Leap')->yearBefore());

        $this->put(route('panel.book_seasons.update', $season), ['name' => 'নতুন ক্লাস', 'starts_on' => '2026-12-05', 'ends_on' => '2027-02-28'])->assertSessionHasNoErrors();
        $this->post(route('panel.book_seasons.state', $season), ['open' => 0])->assertRedirect();
        $this->put(route('panel.book_seasons.update', $season), ['name' => 'আবার', 'starts_on' => '2026-12-05', 'ends_on' => '2027-02-28'])->assertSessionHas('error');
        $this->get(route('panel.book_seasons.edit', $season))->assertRedirect(route('panel.book_seasons.show', $season));
        $this->assertSame('নতুন ক্লাস', $season->fresh()->name);
    }

    public function test_the_form_starts_around_the_coming_turn_of_the_year(): void
    {
        $this->assertSame(['2026-12-01', '2027-02-28'], SeasonSettings::usual());
        $this->clockAt('2027-01-20 12:00');
        $this->assertSame(['2026-12-01', '2027-02-28'], SeasonSettings::usual());
        $this->clockAt('2027-06-01 12:00');
        $this->assertSame(['2027-12-01', '2028-02-29'], SeasonSettings::usual());
    }

    public function test_the_plan_beside_last_year_stock_and_schools(): void
    {
        [$math, $story] = [$this->book('Maths', ['publisher' => 'Blue House', 'class_key' => 'c6']), $this->book('Story', ['kind' => 'story'])];
        $this->buy($math, '40', '100', '2025-12-01');
        $sale = $this->sell($math, '20', '150', '2025-12-20');
        $this->sell($math, '5', '150', '2026-06-01'); // not in those days
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2025-12-25', 'return_reason' => 'Changed', 'lines' => [(string) $sale->lines()->where('line_kind', 'item')->value('id') => ['qty' => '2']], 'refunds' => [['account_id' => (string) Suppliers::accountId($this->business, '1010'), 'amount' => '300']]], $this->by());
        $season = $this->season();

        $row = $this->row($season, $math);
        $this->assertSame([18000, 17000, 0, null, 0], [$row['last'], $row['have'], $row['asked'], $row['planned'], $row['buy']]);
        $this->assertNull($this->row($season, $story)['last']);
        $this->words($this->get(route('panel.book_seasons.show', [$season, 'tab' => 'plan'])))->assertSee(__('book_seasons.plan.no_last'))->assertSee('১৮');

        // Bangla digits; the school asks for ten more.
        $this->post(route('panel.book_seasons.plan', $season), ['plan' => [$math->item_id => ['qty' => '৩০', 'note' => 'দ্বিতীয় দফায়'], $story->item_id => ['qty' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([30000, 13000, 'দ্বিতীয় দফায়'], [($r = $this->row($season, $math))['planned'], $r['buy'], $r['note']]);
        $school = Schools::add($this->business, ['party_name' => 'Green School', 'kind' => 'school', 'credit_days' => 10], $this->by());
        $order = SchoolOrders::make($this->business, $school, ['form_key' => (string) Str::uuid(), 'needed_by' => '2026-12-30', 'year' => 2027, 'lines' => [['item_id' => (string) $math->item_id, 'qty' => '10', 'rate' => '150']]], $this->by());
        $this->assertSame([(string) $math->item_id => 10000], OrderBook::asked($this->business));
        $this->assertSame([10000, 23000], [($r = $this->row($season, $math))['asked'], $r['buy']]);

        // Six sold in the season: the plan shrinks, and so does the stock; what schools are billed is no part of the plan.
        $this->sell($math, '6', '150', '2026-12-22');
        $this->assertSame([6000, 11000, 23000], [($r = $this->row($season, $math))['sold'], $r['have'], $r['buy']]);
        $line = (string) DB::table('quotation_lines')->where('quotation_id', $order->quotation_id)->value('id');
        SchoolOrders::deliver($this->business, $order, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-28', 'to_name' => 'Head teacher', 'lines' => [$line => '10']], true, true, $this->by());
        $this->assertSame([0, 6000, 1000, 23000], [($r = $this->row($season, $math))['asked'], $r['sold'], $r['have'], $r['buy']]);

        // The list to order, and the purchase form filled in with it.
        $this->get(route('panel.book_seasons.orders'))->assertRedirect(route('panel.book_seasons.to_buy', $season));
        $this->words($this->get(route('panel.book_seasons.to_buy', $season)))->assertSee('Blue House')->assertSee('২৩');
        $this->get(route('panel.book_seasons.to_buy', [$season, 'export' => 'xlsx']))->assertOk();
        $this->post(route('panel.book_seasons.buy', $season), ['publisher' => 'Blue House'])->assertRedirect(route('panel.purchases.create'));
        $this->assertSame('23', session('_old_input.lines.0.qty'));
        $this->post(route('panel.book_seasons.buy', $season), ['publisher' => 'Nobody'])->assertSessionHas('error');
    }

    public function test_filling_in_like_last_year_or_so_much_more(): void
    {
        [$a, $b, $c] = [$this->book('One', ['publisher' => 'Blue']), $this->book('Two', ['publisher' => 'Red']), $this->book('Three')];
        foreach ([$a, $b] as $good) {
            $this->buy($good, '20', '100', '2025-12-01');
            $this->sell($good, '10', '150', '2025-12-10');
        }
        $season = $this->season();
        $planned = fn () => $season->lines()->pluck('planned_qty', 'item_id')->map(fn ($q) => (int) $q)->all();

        $this->post(route('panel.book_seasons.fill', $season), ['percent' => '', 'publisher' => 'Blue'])->assertSessionHas('success');
        $this->assertSame([(string) $a->item_id => 10], $planned());
        // 10 and 15 percent: 11.5 is twelve pieces. What is there stays.
        $this->post(route('panel.book_seasons.fill', $season), ['percent' => '১৫'])->assertSessionHas('success');
        $this->assertEquals([(string) $a->item_id => 10, (string) $b->item_id => 12], $planned());
        $this->post(route('panel.book_seasons.fill', $season), ['percent' => '10', 'over' => '1'])->assertSessionHas('success');
        $this->assertEquals([(string) $a->item_id => 11, (string) $b->item_id => 11], $planned());
        $this->post(route('panel.book_seasons.fill', $season), ['percent' => '10'])->assertSessionHas('error');
        $this->post(route('panel.book_seasons.fill', $season), ['percent' => '900'])->assertSessionHasErrors('percent');
        $this->assertArrayNotHasKey((string) $c->item_id, $planned());

        $this->post(route('panel.book_seasons.plan', $season), ['plan' => [(string) $a->item_id => ['qty' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([(string) $b->item_id => 11], $planned());
        SeasonPlan::setState($this->business, $season, false);
        $this->post(route('panel.book_seasons.plan', $season), ['plan' => [(string) $a->item_id => ['qty' => '5']]])->assertSessionHas('error');
        $this->assertSame([(string) $b->item_id => 11], $planned());
    }

    public function test_how_it_goes_and_what_is_left_by_publisher(): void
    {
        $book = $this->book('Maths', ['publisher' => 'Blue House'], ['low_stock_qty' => '5']);
        $this->buy($book, '4', '100', '2026-11-01');
        $this->buy($book, '20', '100', '2026-12-05');
        $this->sell($book, '15', '150', '2026-12-20');
        $season = $this->season();
        SeasonPlan::write($this->business, $season, [(string) $book->item_id => ['qty' => '30']]);

        $row = SeasonFigures::season($this->business, $season)->sole();
        $this->assertSame([30000, 20000, 15000, 9000, 9000, false], [$row['planned'], $row['bought'], $row['sold'], $row['left'], $row['kept'], $row['short']]);
        $this->words($this->get(route('panel.book_seasons.show', $season)))->assertSee(__('book_seasons.now.share', ['pct' => '৫০']));
        $this->sell($book, '6', '150', '2026-12-27');
        $this->assertTrue(SeasonFigures::season($this->business, $season)->sole()['short']);
        $this->words($this->get(route('panel.book_seasons.show', [$season, 'tab' => 'now'])))->assertSee(__('book_seasons.now.low'));

        $this->clockAt('2027-03-05 12:00');
        $this->words($this->get(route('panel.book_seasons.show', $season)))->assertSee('Blue House')->assertSee(__('book_seasons.left.help'));
        foreach (['now', 'left'] as $tab) {
            $this->get(route('panel.book_seasons.show', [$season, 'tab' => $tab, 'export' => 'csv']))->assertOk();
        }
    }

    public function test_the_plan_does_not_ask_the_database_for_every_good(): void
    {
        $season = $this->season();
        $count = function () use ($season) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(route('panel.book_seasons.show', [$season, 'tab' => 'plan']))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->book('First');
        $count();
        $one = $count();

        foreach (range(1, 8) as $i) {
            $this->book('Book '.$i);
        }

        $this->assertLessThanOrEqual($one + 2, $count());
    }

    public function test_keys_another_shop_and_english_pages(): void
    {
        $book = $this->book('Maths', ['publisher' => 'Blue House']);
        $this->buy($book, '10', '100', '2026-12-05');
        $this->sell($book, '2', '150', '2026-12-20');
        $season = $this->season();
        SeasonPlan::write($this->business, $season, [(string) $book->item_id => ['qty' => '30']]);

        foreach (['plan', 'now', 'left'] as $tab) {
            $this->english(route('panel.book_seasons.show', [$season, 'tab' => $tab]));
        }

        foreach ([route('panel.book_seasons.index'), route('panel.book_seasons.create'), route('panel.book_seasons.edit', $season), route('panel.book_seasons.to_buy', $season)] as $url) {
            $this->english($url);
        }

        // A good that is none, sent by hand, is passed over.
        $this->post(route('panel.book_seasons.plan', $season), ['plan' => ['none' => ['qty' => '5'], (string) Str::uuid() => ['qty' => '5']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $season->lines()->whereNotIn('item_id', BookGood::query()->pluck('item_id'))->count());

        $this->only(['commerce.book_shop.season.view']);
        $this->get(route('panel.book_seasons.show', [$season, 'tab' => 'plan']))->assertOk()->assertDontSee('name="plan[', false);
        $this->post(route('panel.book_seasons.plan', $season), ['plan' => []])->assertForbidden();
        $this->post(route('panel.book_seasons.state', $season))->assertForbidden();
        $this->post(route('panel.book_seasons.buy', $season))->assertForbidden();
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.book_seasons.index'))->assertForbidden();

        [$other, $shop] = $this->owner('books');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $shop->id, 'module' => 'M66'], ['enabled' => true]);
        $this->asMember($other, $shop);
        $this->get(route('panel.book_seasons.show', $season))->assertNotFound();
        $this->get(route('panel.book_seasons.index'))->assertOk()->assertDontSee('New year');
    }

    /** Opens, and no word of these pages is missing. */
    private function words(TestResponse $page): TestResponse
    {
        $this->assertSame(0, preg_match('/(?<![\w.\/])(book_seasons|publisher_returns)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $this->clean($page);
    }
}
