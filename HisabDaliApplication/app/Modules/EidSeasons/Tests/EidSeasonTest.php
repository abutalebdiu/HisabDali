<?php

namespace App\Modules\EidSeasons\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Tests\ClothSetup;
use App\Modules\EidSeasons\Models\EidDiscount;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\EidSeasons\Support\SeasonDiscounts;
use App\Modules\EidSeasons\Support\SeasonException;
use App\Modules\EidSeasons\Support\SeasonNews;
use App\Modules\EidSeasons\Support\SeasonPrices;
use App\Modules\EidSeasons\Support\SeasonReport;
use App\Modules\EidSeasons\Support\Seasons;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M62.05 Seasons, their discounts, what the counter and the sale form do with them, the figures and the notice. It is 26 December 2026; the seasons are invented. Added by hand (batch 38). */
class EidSeasonTest extends TestCase
{
    use ClothSetup;
    use RefreshDatabase;

    private function by(): string
    {
        return (string) $this->user->id;
    }

    private function season(string $from = '2026-12-20', string $to = '2027-01-05', array $more = []): EidSeason
    {
        return Seasons::save($this->business, null, $more + ['name' => 'ঈদ '.$from, 'year_words' => null, 'starts_on' => $from, 'ends_on' => $to, 'target_paisa' => null, 'note' => null], $this->by());
    }

    private function percent(EidSeason $season, int $percent, array $more = []): EidDiscount
    {
        return SeasonDiscounts::add($this->business, $season, $more + ['scope' => 'shop', 'kind' => 'percent', 'percent_bp' => $percent * 100], $this->by());
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (SeasonException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }

    private function item(ClothGood $good, string $size = '40', string $colour = 'লাল'): Item
    {
        return $this->cell($good, $size, $colour)->item;
    }

    /** @param array<string, mixed> $more of the line @return array<string, mixed> */
    private function line(Item $item, string $qty, array $more = []): array
    {
        return $more + ['item_id' => (string) $item->id, 'qty' => $qty, 'unit_id' => (string) $item->base_unit_id, 'rate' => '950', 'stock_location_id' => (string) Stores::ensureDefault($this->business)->id];
    }

    private function cash(): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', '1010')->value('id');
    }

    /** As the common sale form saves it. @param list<array<string, mixed>> $items */
    private function sell(array $items, string $day = '2026-12-26', ?string $by = null, array $more = []): Voucher
    {
        $total = SaleBuilder::build($this->business, $input = $more + ['voucher_date' => $day, 'items' => $items, 'season_prices' => true, 'party_id' => (string) Str::uuid()])['totals']['total'];

        return SalesService::createSale($this->business, ['party_id' => null, 'payments' => [['account_id' => $this->cash(), 'amount' => Money::toTaka($total)]]] + $input, $by ?? $this->by())[0];
    }

    /** @return array<string, mixed>|null */
    private function mark(Voucher $sale, int $line = 0): ?array
    {
        return ((array) $sale->lines()->where('line_kind', 'item')->orderBy('line_no')->get()[$line]->meta)['eid_discount'] ?? null;
    }

    public function test_the_narrowest_rule_wins_and_only_in_its_days(): void
    {
        $red = $this->good();
        $other = $this->good([], [], 'থ্রি-পিস');
        $season = $this->season();
        $one = $this->item($red);
        $this->percent($season, 5);
        $category = $this->percent($season, 8, ['scope' => 'category', 'category_id' => (string) $one->category_id]);
        $this->percent($season, 10, ['scope' => 'good', 'cloth_good_id' => (string) $red->id]);
        $taka = SeasonDiscounts::add($this->business, $season, ['scope' => 'item', 'item_id' => (string) $one->id, 'kind' => 'taka', 'off_paisa' => 100_00, 'from_on' => '2026-12-26', 'to_on' => '2026-12-27'], $this->by());
        $ids = array_map(fn (Item $i) => (string) $i->id, [$one, $this->item($red, '42'), $this->item($other)]);
        $on = fn (string $day) => array_map(fn (string $id) => (SeasonPrices::on($this->business, $ids, $day)[$id] ?? null)?->howMuch(), $ids);

        $this->assertSame([$taka->howMuch(), '১০%', '৮%'], $on('2026-12-26'));
        $this->assertSame(['১০%', '১০%', '৮%'], $on('2026-12-28'));
        $this->assertSame([null, null, null], $on('2027-01-06'));
        // Stopped: still found for a bill of that day (a counter without internet), not for later, and not offered.
        SeasonDiscounts::stop($this->business, $category);
        $this->assertSame([$taka->howMuch(), '১০%', '৮%'], $on('2026-12-26'));
        $this->assertSame('৫%', $on('2026-12-28')[2]);
        $page = SeasonPrices::forPage($this->business);
        $this->assertCount(3, $page['rules']);
        $this->assertCount(3, $page['items'][$ids[0]]);
        $this->assertSame(1000000, $page['units'][$ids[0]][(string) $one->base_unit_id]);
    }

    public function test_a_line_keeps_what_is_the_seasons_and_the_seller_may_take_it_off(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '20');
        $this->percent($season = $this->season(), 20, ['scope' => 'good', 'cloth_good_id' => (string) $good->id]);
        $item = $this->item($good);

        $sale = $this->sell([$this->line($item, '2', ['discount_type' => 'percent', 'discount_value' => '20'])]);
        $this->assertSame([1520_00, 380_00], [(int) $sale->total_paisa, (int) $sale->discount_paisa]);
        $this->assertSame([(string) $season->id, 380_00], [$this->mark($sale)['season_id'], $this->mark($sale)['paisa']]);
        // More by hand on top of it, less than it, and none.
        $this->assertSame(190_00, $this->mark($this->sell([$this->line($item, '1', ['discount_type' => 'amount', 'discount_value' => '250'])]))['paisa']);
        $this->assertSame(50_00, $this->mark($this->sell([$this->line($item, '1', ['discount_type' => 'amount', 'discount_value' => '50'])]))['paisa']);
        $this->assertNull($this->mark($this->sell([$this->line($item, '1')])));
        // A day outside of the season, and a bill of a service: none of it is the season's.
        $this->assertNull($this->mark($this->sell([$this->line($item, '1', ['discount_type' => 'percent', 'discount_value' => '20'])], '2026-12-19')));
        $this->assertNull($this->mark($this->sell([$this->line($item, '1', ['discount_type' => 'percent', 'discount_value' => '20'])], more: ['season_prices' => false])));
        // It lowers the income of the sale and nothing else.
        $sums = SeasonReport::sums($this->business, $season, '2026-12-20', '2026-12-26');
        $this->assertSame([380_00 + 190_00 + 50_00, 60_00 + 190_00], [$sums['season'], $sums['hand']]);
    }

    public function test_it_does_not_count_against_the_sellers_own_limit(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '20');
        $item = $this->item($good);
        $seller = (string) $this->signInStaff($this->business, 'data_entry')->id;
        $limit = (int) DiscountLimits::limitFor($this->business, $seller);
        $this->assertLessThan(20, $limit);
        $line = fn (string $type, string $value) => [$this->line($item, '1', ['discount_type' => $type, 'discount_value' => $value])];
        $over = function (Closure $do) {
            try {
                $do();
                $this->fail('Over the limit');
            } catch (SalesException|VoucherException $e) {
                $this->assertStringContainsString('discount_over_limit', $e instanceof SalesException ? $e->reason : $e->codeKey);
            }
        };

        $over(fn () => $this->sell($line('percent', '20'), by: $seller));
        $this->percent($this->season(), 20);
        $this->assertSame(760_00, (int) $this->sell($line('percent', '20'), by: $seller)->total_paisa);
        // ৳190 is the season's; on the ৳760 that are left he may give so many percent himself.
        $own = 760 * $limit / 100;
        $this->assertSame((int) round((760 - $own) * 100), (int) $this->sell($line('amount', (string) (190 + $own)), by: $seller)->total_paisa);
        $over(fn () => $this->sell($line('amount', (string) (190 + $own + 1)), by: $seller));
        $over(fn () => $this->sell($line('percent', '20'), '2026-12-19', $seller));
        // Only the counter and the sale form ask for it.
        $over(fn () => $this->sell($line('percent', '20'), by: $seller, more: ['season_prices' => false]));
    }

    public function test_a_narrow_discount_that_was_stopped_today_does_not_stand_in_the_way_of_the_one_that_runs(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '20');
        $item = $this->item($good);
        $season = $this->season();
        $small = $this->percent($season, 2, ['scope' => 'item', 'item_id' => (string) $item->id]);
        $this->percent($season, 20);
        SeasonDiscounts::stop($this->business, $small);
        $seller = (string) $this->signInStaff($this->business, 'data_entry')->id;
        $sale = $this->sell([$this->line($item, '1', ['discount_type' => 'percent', 'discount_value' => '20'])], by: $seller);
        $this->assertSame([760_00, 190_00], [(int) $sale->total_paisa, $this->mark($sale)['paisa']]);
    }

    public function test_rules_that_are_refused(): void
    {
        $good = $this->good();
        $season = $this->season();
        $this->refused('too_much', fn () => $this->percent($season, 71));
        $this->refused('nothing_left', fn () => SeasonDiscounts::add($this->business, $season, ['scope' => 'shop', 'kind' => 'taka', 'off_paisa' => 950_00], $this->by()));
        $this->refused('too_much_item', fn () => SeasonDiscounts::add($this->business, $season, ['scope' => 'shop', 'kind' => 'taka', 'off_paisa' => 900_00], $this->by()));
        $this->refused('days_in', fn () => $this->percent($season, 10, ['from_on' => '2026-12-19', 'to_on' => '2026-12-22']));
        $this->refused('target', fn () => $this->percent($season, 10, ['scope' => 'item', 'item_id' => (string) Str::uuid()]));
        $this->percent($season, 10);
        $this->refused('there', fn () => $this->percent($season, 12, ['from_on' => '2027-01-02']));
        // Another season on the same day may be there, but gives nothing off.
        $new = $this->season('2027-01-05', '2027-01-20');
        $this->refused('overlap', fn () => $this->percent($new, 5));
        $this->percent($new, 5, ['from_on' => '2027-01-06', 'scope' => 'good', 'cloth_good_id' => (string) $good->id]);
        $this->refused('overlap', fn () => Seasons::save($this->business, $season, ['name' => $season->name, 'year_words' => null, 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-07', 'target_paisa' => null, 'note' => null], $this->by()));
        // Eid moved by a day: that is fine.
        Seasons::save($this->business, $new, ['name' => $new->name, 'year_words' => null, 'starts_on' => '2027-01-05', 'ends_on' => '2027-01-21', 'target_paisa' => null, 'note' => null], $this->by());
        Seasons::setOff($this->business, $season, true);
        $this->assertSame(0, $season->discounts()->whereNull('stopped_at')->count());
        $this->refused('off', fn () => $this->percent($season, 5));
        $this->refused('over', fn () => $this->percent($this->season('2026-11-01', '2026-11-10'), 5));
        // Who sets it keeps to his own limit.
        $manager = (string) $this->signInStaff($this->business, 'manager')->id;
        $limit = DiscountLimits::limitFor($this->business, $manager);
        $limit === null || $limit >= 70 || $this->refused('over_role', fn () => SeasonDiscounts::add($this->business, $new, ['scope' => 'shop', 'kind' => 'percent', 'percent_bp' => (int) ($limit * 100) + 100, 'from_on' => '2027-01-10'], $manager));
    }

    public function test_the_figures_agree_with_the_books(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '20', '2026-10-01');
        $item = $this->item($good);
        $last = $this->season('2026-11-01', '2026-11-20');
        $season = $this->season(more: ['target_paisa' => 10000_00]);
        $this->percent($season, 10);
        $this->sell([$this->line($item, '1')], '2026-11-01');
        $this->sell([$this->line($item, '2')], '2026-11-08');
        $this->sell([$this->line($item, '2', ['discount_type' => 'percent', 'discount_value' => '10'])], '2026-12-20');
        $sale = $this->sell([$this->line($item, '1', ['discount_type' => 'amount', 'discount_value' => '100'])], '2026-12-26');
        $line = $sale->lines()->where('line_kind', 'item')->firstOrFail();
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-26', 'return_reason' => 'সাইজ মেলেনি', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => [['account_id' => $this->cash(), 'amount' => '850']]], $this->by());

        [$from, $to] = SeasonReport::span($season);
        $sums = SeasonReport::sums($this->business, $season, $from, $to);
        $this->assertSame([1710_00 + 850_00, 850_00, 1710_00, 2], [$sums['sold'], $sums['back'], $sums['net'], $sums['memos']]);
        $this->assertSame([190_00 + 95_00, 5_00], [$sums['season'], $sums['hand']]);
        $days = SeasonReport::days($this->business, $from, $to);
        $this->assertSame([7, 1710_00], [count($days), array_sum($days)]);
        $this->assertSame(1710_00, array_sum(array_column(SeasonReport::categories($this->business, $from, $to), 'paisa')));
        $this->assertSame(1710_00, array_sum(array_column(SeasonReport::clothes($this->business, $from, $to)['good'], 'paisa')));
        $this->assertSame(['cost' => 1200_00, 'earned' => 510_00], SeasonReport::earned($this->business, $from, $to));
        // Day 1 beside day 1, only as many days as there were.
        $beside = SeasonReport::beside($this->business, $season, $days, $last);
        $this->assertSame([1710_00, 950_00], [$beside['now'], $beside['then']]);
        $this->assertSame([1710_00, 950_00], [$beside['rows'][0]['now'], $beside['rows'][0]['then']]);
        // Only some days: from the 7th on, beside the 7th and after of the other one.
        $some = SeasonReport::beside($this->business, $season, SeasonReport::days($this->business, ...SeasonReport::span($season, '2026-12-26')), $last);
        $this->assertSame([[7, 0, 0]], array_map(fn (array $r) => [$r['n'], $r['now'], $r['then']], $some['rows']));
        $this->assertNull(SeasonReport::span($season, '2027-01-01'));
    }

    public function test_goods_that_go_below_cost_are_told_to_who_may_see_costs(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '5');
        $season = $this->season();
        $rule = ['scope' => 'shop', 'kind' => 'percent', 'percent_bp' => 5000];
        $this->assertSame([['name' => (string) $this->item($good)->name, 'price' => 475_00, 'cost' => 600_00]], SeasonDiscounts::belowCost($this->business, $season, $rule));
        $form = ['scope' => 'shop', 'kind' => 'percent', 'percent' => '৫০'];
        $this->post(route('panel.eid_seasons.discounts.store', $season), $form)->assertRedirect()->assertSessionHas('eid_below_count', 1);
        $this->assertSame(0, $season->discounts()->count());
        $this->post(route('panel.eid_seasons.discounts.store', $season), $form + ['confirm_below' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.eid_seasons.show', $season));
        $this->assertSame(5000, $season->discounts()->sole()->percent_bp);
    }

    public function test_the_counter_with_and_without_internet(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '20');
        $this->percent($season = $this->season('2026-12-20', '2026-12-26'), 20);
        $outlet = PosOutlets::ensureDefault($this->business, $this->by()) ?? Outlet::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $item = $this->item($good);
        $row = ['item_id' => (string) $item->id, 'qty' => '১', 'unit_id' => (string) $item->base_unit_id, 'rate' => '৯৫০', 'discount_type' => 'percent', 'discount_value' => '২০'];
        $this->get(route('panel.pos.screen', $outlet))->assertOk()->assertSee('HisabSeason', false);
        $this->get(route('panel.sales.create'))->assertOk()->assertSee('HisabSeason = ', false);
        $this->post(route('panel.pos.store', $outlet), ['client_uuid' => (string) Str::uuid(), 'items' => [$row], 'auto_pay' => '1', 'payments' => [['account_id' => $this->cash(), 'amount' => '1']], 'kind' => 'retail'])->assertSessionHasNoErrors();
        $sale = Voucher::query()->where('voucher_type', 'sale')->sole();
        $this->assertSame([760_00, 190_00], [(int) $sale->total_paisa, $this->mark($sale)['paisa']]);

        // Sold without internet on the last day, sent the day after: the day of the bill counts.
        $this->clockAt('2026-12-27 10:00');
        $send = fn (string $at) => $this->postJson(route('panel.api_sync_push'), ['changes' => [['entity' => 'pos_bill', 'op' => 'create', 'client_uuid' => (string) Str::uuid7(), 'client_time' => now()->toIso8601String(), 'data' => ['outlet_id' => (string) $outlet->id, 'device_time' => $at, 'device_total' => '760', 'slip_no' => 'OFF-1', 'kind' => 'retail', 'items' => [$row], 'auto_pay' => true, 'payments' => [['account_id' => $this->cash(), 'amount' => '760']]]]]]);
        $this->pushed($send('2026-12-26T15:00:00Z'));
        $this->assertSame(190_00, $this->mark(Voucher::query()->where('voucher_type', 'sale')->whereKeyNot($sale->id)->sole())['paisa']);
        $this->pushed($send('2026-12-27T03:30:00Z'));
        $this->assertSame(380_00, SeasonReport::sums($this->business, $season, '2026-12-20', '2026-12-31')['season']);
    }

    /** Switched off, nobody can stop a discount any more: none is offered and none is left out of the seller's own limit. */
    public function test_a_shop_that_switched_the_module_off_has_no_season_prices(): void
    {
        $item = $this->item($good = $this->good());
        $this->here($this->cell($good, '40', 'লাল'), '20');
        $this->percent($this->season(), 20);
        $this->assertNotNull(SeasonPrices::forPage($this->business));
        DB::table('business_modules')->where('business_id', $this->business->id)->where('module', 'M62')->update(['enabled' => false]);
        ModuleSwitch::flush();
        $this->assertNull(SeasonPrices::forPage($this->business));
        $this->assertNull($this->mark($this->sell([$this->line($item, '1', ['discount_type' => 'percent', 'discount_value' => '20'])])));
    }

    private function pushed(TestResponse $answer): void
    {
        $answer->assertOk();
        $this->assertStringNotContainsString('rejected', (string) $answer->getContent());
    }

    public function test_a_notice_the_day_before_and_the_day_after(): void
    {
        $season = $this->season('2026-12-27', '2026-12-28');
        $this->percent($season, 10);
        $all = fn () => Notification::query()->where('type', 'tailor.season')->where('channel', Notification::IN_APP)->pluck('title')->all();
        $this->clockAt('2026-12-26 08:30');
        SeasonNews::run();
        $this->assertSame([], $all());
        $this->clockAt('2026-12-26 09:12');
        SeasonNews::run();
        SeasonNews::run();
        $this->assertCount(1, $all());
        $this->clockAt('2026-12-28 09:12');
        SeasonNews::run();
        $this->assertCount(1, $all());
        $this->clockAt('2026-12-29 09:12');
        SeasonNews::run();
        $this->assertCount(2, $all());
    }

    public function test_the_pages_the_keys_and_another_shop(): void
    {
        $good = $this->good();
        $this->here($this->cell($good, '40', 'লাল'), '20', '2026-10-01');
        $last = $this->season('2026-11-01', '2026-11-20');
        $this->post(route('panel.eid_seasons.store'), ['name' => 'ঈদুল ফিতর', 'year_words' => '২০২৭', 'starts_on' => '২০২৬-১২-২০', 'ends_on' => '২০২৭-০১-০৫', 'target' => '৫০,০০০', 'note' => ''])->assertSessionHasNoErrors();
        $season = EidSeason::query()->where('name', 'ঈদুল ফিতর')->sole();
        $this->assertSame([50000_00, '2027-01-05'], [$season->target_paisa, $season->ends_on->toDateString()]);
        $rule = $this->percent($season, 10);
        $this->sell([$this->line($this->item($good), '1', ['discount_type' => 'percent', 'discount_value' => '10'])]);
        $this->withSession(['locale' => 'en']);
        $this->user->forceFill(['locale' => 'en'])->save();

        foreach ([route('panel.eid_seasons.index'), route('panel.eid_seasons.create'), route('panel.eid_seasons.show', $season), route('panel.eid_seasons.show', ['eidSeason' => $season, 'with' => $last->id]), route('panel.eid_seasons.show', ['eidSeason' => $season, 'with' => $last->id, 'from' => '2026-12-22', 'to' => '2026-12-25']), route('panel.eid_seasons.edit', $season), route('panel.eid_seasons.discounts.create', $season), route('panel.sales.create')] as $url) {
            $html = (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $this->get($url)->assertOk()->getContent());
            $this->assertSame(0, preg_match('/(?<![\w.\/])(eid_seasons|cloth_goods)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', $html, $m), $url.': '.($m[0] ?? ''));
        }

        foreach (['day' => 'csv', 'category' => 'xlsx', 'good' => 'pdf'] as $by => $format) {
            $this->get(route('panel.eid_seasons.show', ['eidSeason' => $season, 'by' => $by, 'export' => $format]))->assertOk();
        }

        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.eid_seasons.show', $season), false);
        $this->post(route('panel.eid_seasons.discounts.stop', [$season, $rule]))->assertSessionHasNoErrors();
        $this->assertNotNull($rule->refresh()->stopped_at);
        $this->post(route('panel.eid_seasons.off', $season), ['off' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('off', $season->refresh()->state());

        // A seller sees the season, not the cost, and sets nothing.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.eid_seasons.show', $season))->assertOk()->assertDontSee(__('eid_seasons.figures.earned'));
        $this->get(route('panel.eid_seasons.create'))->assertForbidden();
        $this->post(route('panel.eid_seasons.discounts.store', $season), [])->assertForbidden();
        ['business' => $other] = $this->signInOwner('clothing');
        $this->clothOn($other);
        $this->freshAccess();
        $this->get(route('panel.eid_seasons.show', $season))->assertNotFound();
        $this->post(route('panel.eid_seasons.off', $season), ['off' => '1'])->assertNotFound();
    }
}
