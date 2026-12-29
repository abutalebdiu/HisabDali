<?php

namespace App\Modules\BookSeasons\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Tests\BookSetup;
use App\Modules\BookSeasons\Database\Seeders\BookSeasonDemo;
use App\Modules\BookSeasons\Models\BookReturn;
use App\Modules\BookSeasons\Models\BookSeason;
use App\Modules\BookSeasons\Models\PublisherTerm;
use App\Modules\BookSeasons\Support\PublisherReturns;
use App\Modules\BookSeasons\Support\ReturnNews;
use App\Modules\BookSeasons\Support\ReturnOffer;
use App\Modules\BookSeasons\Support\SeasonReport;
use App\Modules\BookSeasons\Support\Terms;
use App\Modules\Home\Tests\Ids;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M66.04 Books back to a publisher: what can go, by which purchase, terms, money, taking it back, the packing list, the report and the notice. The clock stands at 28 December 2026. Added by hand (batch 40). */
class PublisherReturnTest extends TestCase
{
    use BookSetup;
    use RefreshDatabase;

    private Party $blue;

    private function blue(): Party
    {
        return $this->blue ??= Suppliers::quickAdd($this->business, 'Blue House', '01711000055');
    }

    /** On credit from Blue House. */
    private function came(BookGood $good, string $qty, string $day, string $rate = '100', string $unit = 'piece'): Voucher
    {
        return PurchaseBook::purchase($this->business, ['voucher_date' => $day, 'pay_mode' => 'due', 'party_id' => (string) $this->blue()->id, 'payments' => [], 'lines' => [['item_id' => (string) $good->item_id, 'unit_id' => $this->unit($unit), 'qty' => $qty, 'rate' => $rate]]], $this->by());
    }

    private function here(BookGood $good): int
    {
        return (int) DB::table('stock_balances')->where('item_id', $good->item_id)->sum('qty_base');
    }

    /** @param array<string, string> $qty @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $qty, array $more = []): array
    {
        return $more + ['supplier' => (string) $this->blue()->id, 'form_key' => (string) Str::uuid(), 'returned_on' => '2026-12-28', 'qty' => $qty];
    }

    private function words(TestResponse $page): TestResponse
    {
        $this->assertSame(0, preg_match('/(?<![\w.\/])(book_seasons|publisher_returns)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $this->clean($page);
    }

    public function test_a_return_is_shared_over_purchases_the_newest_first_and_comes_off_what_is_owed(): void
    {
        [$maths, $story] = [$this->book('Maths', ['publisher' => 'Blue House']), $this->book('Story', ['kind' => 'story', 'publisher' => 'Blue House'])];
        [$old, $new] = [$this->came($maths, '10', '2026-11-01', '90'), $this->came($maths, '5', '2026-12-10', '100')];
        $this->came($story, '4', '2026-12-10', '80');
        $this->sell($maths, '2');
        $this->assertSame(90000 + 50000 + 32000, Suppliers::owed($this->business, (string) $this->blue()->id));

        $this->words($this->get(route('panel.publisher_returns.create')))->assertSee('Blue House')->assertDontSee('01711000055');
        $page = $this->words($this->get(route('panel.publisher_returns.create', ['supplier' => $this->blue()->id])))->assertSee('Maths')->assertDontSee('01711000055');
        $page->assertSee(__('publisher_returns.not_here'));

        // A look writes nothing and says which purchase it comes from.
        $form = $this->form([(string) $maths->item_id => '৭', (string) $story->item_id => '১']);
        $this->words($this->post(route('panel.publisher_returns.check'), $form))->assertSeeInOrder([$new->number, $old->number])->assertSee(__('publisher_returns.off'));
        $this->assertSame(0, BookReturn::query()->count());

        $this->post(route('panel.publisher_returns.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.publisher_returns.store'), $form)->assertRedirect();
        $return = BookReturn::query()->sole();
        $by = $return->vouchers->mapWithKeys(fn (Voucher $v) => [$v->ref->number => $v->total_paisa]);
        // Five of the new ones at 100, two old ones at 90, one story at 80 (a purchase of its own).
        $this->assertSame([50000, 18000, 3], [$by[$new->number], $by[$old->number], $by->count()]);
        $this->assertSame([13 - 7, 3], [$this->here($maths), $this->here($story)]);
        $this->assertSame(172000 - 76000, Suppliers::owed($this->business, (string) $this->blue()->id));
        $this->assertSame(['stands', 76000], [$return->state(), $return->value()]);

        $this->words($this->get(route('panel.publisher_returns.show', $return)))->assertSee('৭৬০');
        $this->words($this->get(route('panel.publisher_returns.slip', $return)))->assertSee('Maths')->assertDontSee('৭৬০')->assertDontSee('01711000055');
        $this->words($this->get(route('panel.publisher_returns.index')))->assertSee('Blue House');

        // Taken back as a whole: stock and debt as before; not twice.
        $this->post(route('panel.publisher_returns.undo', $return), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.publisher_returns.undo', $return), ['reason' => 'Wrong books'])->assertSessionHasNoErrors();
        $this->assertSame([13, 4, 172000, 'undone'], [$this->here($maths), $this->here($story), Suppliers::owed($this->business, (string) $this->blue()->id), $return->fresh()->state()]);
        $this->post(route('panel.publisher_returns.undo', $return), ['reason' => 'Again'])->assertSessionHas('error');
        $this->assertStringNotContainsString('760', Ids::without(DB::table('audit_logs')->where('event', 'like', 'commerce.book_shop.return%')->pluck('meta')->implode(' ')));
    }

    public function test_never_more_than_is_there_and_nothing_that_was_not_bought_from_him(): void
    {
        [$maths, $first] = [$this->book('Maths'), $this->book('First stock', [], ['opening_qty' => '10', 'opening_rate' => '50'])];
        $this->came($maths, '10', '2026-12-01');
        $this->sell($maths, '7');
        $offer = ReturnOffer::of($this->business, $this->blue());
        $this->assertSame([(string) $maths->item_id], array_keys($offer->goods));
        $this->assertSame(3000, $offer->goods[(string) $maths->item_id]['in_time']);

        $to = route('panel.publisher_returns.create', ['supplier' => $this->blue()->id]);
        foreach (['check', 'store'] as $step) {
            $this->post(route('panel.publisher_returns.'.$step), $this->form([(string) $maths->item_id => '4']))->assertRedirect($to)->assertSessionHasErrors('qty.'.$maths->item_id);
            $this->post(route('panel.publisher_returns.'.$step), $this->form([(string) $first->item_id => '1']))->assertRedirect($to)->assertSessionHasErrors('qty.'.$first->item_id);
            $this->post(route('panel.publisher_returns.'.$step), $this->form([(string) $maths->item_id => '']))->assertRedirect($to)->assertSessionHasErrors('qty');
        }

        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '1'], ['returned_on' => '2026-12-31']))->assertRedirect($to)->assertSessionHasErrors('returned_on');
        // A day before it was bought: nothing to return then.
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '1'], ['returned_on' => '2026-11-20']))->assertSessionHasErrors('qty.'.$maths->item_id);
        $this->assertSame([0, 0], [BookReturn::query()->count(), Voucher::query()->where('voucher_type', 'purchase_return')->count()]);
    }

    public function test_a_few_at_a_time_never_come_to_more_than_was_paid(): void
    {
        $maths = $this->book('Maths', ['publisher' => 'Blue House']);
        $paper = PurchaseBook::purchase($this->business, ['voucher_date' => '2026-12-10', 'pay_mode' => 'due', 'party_id' => (string) $this->blue()->id, 'payments' => [], 'lines' => [['item_id' => (string) $maths->item_id, 'unit_id' => $this->unit('piece'), 'qty' => '7', 'rate' => '14.2857']]], $this->by());
        $paid = (int) $paper->total_paisa;
        $this->assertNotSame(0, $paid % 7);

        foreach (['3', '3', '1'] as $n) {
            $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => $n]))->assertSessionHasNoErrors();
        }

        $this->assertSame([0, 0], [$this->here($maths), Suppliers::owed($this->business, (string) $this->blue()->id)]);
        $this->assertSame($paid, (int) Voucher::query()->where('voucher_type', 'purchase_return')->where('status', Voucher::POSTED)->sum('total_paisa'));
    }

    public function test_a_few_pieces_out_of_a_dozen(): void
    {
        $copy = $this->book('Copy', ['kind' => 'exercise_book'], ['pack_unit_id' => $this->unit('dozen'), 'pack_factor' => '12']);
        $this->came($copy, '2', '2026-12-10', '600', 'dozen');
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $copy->item_id => '5']))->assertSessionHasNoErrors();
        $line = BookReturn::query()->sole()->vouchers->sole()->lines()->where('line_kind', 'item')->sole();
        $this->assertSame(['5.000', '5.000', 25000, 5000, $this->unit('piece')], [$line->qty, $line->qty_base, $line->amount_paisa, $line->rate_paisa, (string) $line->unit_id]);
        $this->assertSame(19, $this->here($copy));
        // The rest goes back too, to the last paisa.
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $copy->item_id => '19']))->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->here($copy), Suppliers::owed($this->business, (string) $this->blue()->id)]);
    }

    public function test_terms_late_ones_and_the_percent_ask_for_a_yes(): void
    {
        $maths = $this->book('Maths');
        $this->came($maths, '10', '2026-10-01', '100');
        $this->came($maths, '10', '2026-12-10', '100');
        $this->words($this->get(route('panel.publisher_returns.terms')))->assertSee(__('publisher_returns.terms.none'));
        $this->words($this->get(route('panel.publisher_returns.terms.edit', $this->blue()->id)));
        $this->put(route('panel.publisher_returns.terms.save', $this->blue()->id), ['return_days' => '৩০', 'most_percent' => '৫০', 'words' => 'ভালো বই'])->assertSessionHasNoErrors();
        $this->put(route('panel.publisher_returns.terms.save', $this->blue()->id), ['return_days' => '30', 'most_percent' => '101'])->assertSessionHasErrors('most_percent');
        $this->assertSame([30, 5000], [($t = PublisherTerm::query()->sole())->return_days, $t->most_percent_bp]);

        $offer = ReturnOffer::of($this->business, $this->blue());
        $g = $offer->goods[(string) $maths->item_id];
        // 10 December and 30 days: 9 January, twelve days from the 28th.
        $this->assertSame([10000, 10000, 12], [$g['in_time'], $g['late'], $g['soonest']]);
        $this->assertSame(['bought' => 100000, 'returned' => 0, 'most' => 50000], $offer->limit);
        $this->words($this->get(route('panel.publisher_returns.create', ['supplier' => $this->blue()->id])));

        $twelve = $this->form([(string) $maths->item_id => '12']);
        $this->words($this->post(route('panel.publisher_returns.check'), $twelve))->assertSee(__('publisher_returns.late_ok'))->assertSee('name="over_ok"', false);
        $this->post(route('panel.publisher_returns.store'), $twelve)->assertSessionHasErrors('late_ok');
        $this->post(route('panel.publisher_returns.store'), $twelve + ['late_ok' => '1'])->assertSessionHasErrors('over_ok');
        $this->assertSame(0, BookReturn::query()->count());
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '5']))->assertSessionHasNoErrors();
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '1']))->assertSessionHasErrors('over_ok');
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '7'], ['late_ok' => '1', 'over_ok' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(8, $this->here($maths));

        // Nothing typed: no terms any more, and nothing is late.
        $this->put(route('panel.publisher_returns.terms.save', $this->blue()->id), ['return_days' => '', 'most_percent' => '', 'words' => ''])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [PublisherTerm::query()->count(), ReturnOffer::of($this->business, $this->blue())->goods[(string) $maths->item_id]['late']]);
    }

    public function test_more_than_he_is_owed_stays_with_him_or_comes_as_money(): void
    {
        $maths = $this->book('Maths');
        PurchaseBook::purchase($this->business, ['voucher_date' => '2026-12-10', 'pay_mode' => 'full', 'party_id' => (string) $this->blue()->id, 'payments' => [['account_id' => $cash = (string) Suppliers::accountId($this->business, '1010')]], 'lines' => [['item_id' => (string) $maths->item_id, 'unit_id' => $this->unit('piece'), 'qty' => '10', 'rate' => '100']]], $this->by());
        $held = fn () => (int) DB::table('ledger_lines')->where('account_id', $cash)->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
        $before = $held();

        $this->words($this->post(route('panel.publisher_returns.check'), $this->form([(string) $maths->item_id => '2'])))->assertSee(__('publisher_returns.rest_keep'));
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '2'], ['rest' => 'keep']))->assertSessionHasNoErrors();
        $this->assertSame([-20000, $before], [Suppliers::owed($this->business, (string) $this->blue()->id), $held()]);
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '3'], ['rest' => 'money']))->assertSessionHasErrors('account_id');
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '3'], ['rest' => 'money', 'account_id' => $cash]))->assertSessionHasNoErrors();
        $this->assertSame([-20000, $before + 30000], [Suppliers::owed($this->business, (string) $this->blue()->id), $held()]);
    }

    public function test_one_paper_taken_back_on_the_common_page(): void
    {
        $maths = $this->book('Maths');
        $this->came($maths, '2', '2026-11-01');
        $this->came($maths, '2', '2026-12-10');
        $return = PublisherReturns::write($this->business, $this->blue(), ['returned_on' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'note' => null, 'qty' => [(string) $maths->item_id => 4000], 'late_ok' => false, 'over_ok' => false, 'rest' => 'keep', 'account_id' => null], $this->by());
        $this->post(route('panel.purchases.return_reverse', $return->vouchers->first()), ['reason' => 'Not these books after all'])->assertSessionHasNoErrors();
        $this->assertSame(['part', 20000, 2], [$return->fresh()->state(), $return->fresh()->value(), $this->here($maths)]);
        $this->words($this->get(route('panel.publisher_returns.show', $return)))->assertSee(__('publisher_returns.state_words.part'));
        PublisherReturns::undo($this->business, $return, 'The rest too', $this->by());
        $this->assertSame(['undone', 4], [$return->fresh()->state(), $this->here($maths)]);
    }

    public function test_the_report_by_publisher(): void
    {
        [$maths, $other] = [$this->book('Maths', ['publisher' => 'Blue House']), $this->book('Loose')];
        $this->came($maths, '10', '2026-12-10');
        $this->sell($maths, '3');
        $this->buy($other, '5');
        PublisherReturns::write($this->business, $this->blue(), ['returned_on' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'note' => null, 'qty' => [(string) $maths->item_id => 2000], 'late_ok' => false, 'over_ok' => false, 'rest' => 'keep', 'account_id' => null], $this->by());
        $rows = SeasonReport::byPublisher($this->business, ReportPeriod::make('custom', '2026-12-01', '2026-12-31'));
        $this->assertSame(['publisher' => 'Blue House', 'titles' => 1, 'bought' => 10000, 'sold' => 3000, 'returned' => 2000, 'left' => 5000, 'worth' => 50000], $rows[0]);
        $this->assertSame(['', 5000], [$rows[1]['publisher'], $rows[1]['left']]);
        $this->words($this->get(route('panel.publisher_returns.report')))->assertSee('Blue House')->assertSee('৫০০');
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.publisher_returns.report', ['export' => $format]))->assertOk();
        }
        $this->only(['commerce.book_shop.season.view']);
        $this->get(route('panel.publisher_returns.report'))->assertOk()->assertDontSee('৳৫০০');
    }

    public function test_one_notice_seven_days_before_the_last_day_without_names(): void
    {
        $maths = $this->book('Maths');
        $this->came($maths, '10', '2026-12-05');
        Terms::save($this->business, $this->blue(), ['return_days' => 30, 'most_percent_bp' => null, 'words' => null], $this->by());
        // 5 December and 30 days: 4 January; seven days before it is the 28th.
        $this->clockAt('2026-12-27 08:00');
        $this->assertSame(0, ReturnNews::run());
        $this->clockAt('2026-12-28 13:00');
        $this->assertSame(0, ReturnNews::run());
        $this->clockAt('2026-12-28 08:00');
        $this->assertSame(1, ReturnNews::run());
        $this->assertSame(0, ReturnNews::run());
        $text = json_encode(Notification::query()->where('type', 'publisher_return.soon')->get()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Blue House', $text);
        $this->assertStringContainsString('১ জন', $text);

        // Sold out: nothing to tell.
        $this->came($maths, '1', '2026-12-06');
        $this->sell($maths, '11', '150', '2026-12-28');
        $this->clockAt('2026-12-29 08:00');
        $this->assertSame(0, ReturnNews::run());
    }

    public function test_keys_another_shop_and_english_pages(): void
    {
        $maths = $this->book('Maths', ['publisher' => 'Blue House']);
        $this->came($maths, '10', '2026-12-10');
        $return = PublisherReturns::write($this->business, $this->blue(), ['returned_on' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'note' => 'Good books', 'qty' => [(string) $maths->item_id => 2000], 'late_ok' => false, 'over_ok' => false, 'rest' => 'keep', 'account_id' => null], $this->by());

        foreach (['index', 'create', 'terms', 'report'] as $page) {
            $this->english(route('panel.publisher_returns.'.$page));
        }

        foreach ([route('panel.publisher_returns.create', ['supplier' => $this->blue()->id]), route('panel.publisher_returns.terms.edit', $this->blue()->id), route('panel.publisher_returns.show', $return), route('panel.publisher_returns.slip', $return)] as $url) {
            $this->english($url);
        }

        $this->only(['commerce.book_shop.season.view']);
        $this->words($this->get(route('panel.publisher_returns.show', $return)))->assertDontSee('২০০')->assertDontSee(__('publisher_returns.undo_help'));
        $this->get(route('panel.publisher_returns.create'))->assertForbidden();
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '1']))->assertForbidden();
        $this->post(route('panel.publisher_returns.undo', $return), ['reason' => 'Mine'])->assertForbidden();
        $this->get(route('panel.publisher_returns.terms.edit', $this->blue()->id))->assertForbidden();
        $this->only(['core.purchase.return.create']);
        $this->get(route('panel.publisher_returns.create'))->assertForbidden();

        [$other, $shop] = $this->owner('books');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $shop->id, 'module' => 'M66'], ['enabled' => true]);
        $this->asMember($other, $shop);
        $this->get(route('panel.publisher_returns.show', $return))->assertNotFound();
        $this->get(route('panel.publisher_returns.create', ['supplier' => $this->blue()->id]))->assertNotFound();
        $this->post(route('panel.publisher_returns.store'), $this->form([(string) $maths->item_id => '1']))->assertNotFound();
    }

    public function test_the_demo_runs_twice(): void
    {
        [$maths] = [$this->book('Maths'), $this->came($this->book('Story'), '10', '2026-12-10')];
        BookSeasonDemo::fill($this->business, $this->by());
        BookSeasonDemo::fill($this->business, $this->by());
        $this->assertSame([1, 1, 1, 2], [BookSeason::query()->count(), PublisherTerm::query()->count(), BookReturn::query()->count(), BookSeason::query()->sole()->lines()->count()]);
        $this->assertModelExists($maths);

        // The tables were rolled back and made again; the papers stayed.
        DB::table('book_returns')->delete();
        DB::table('book_seasons')->delete();
        BookSeasonDemo::fill($this->business, $this->by());
        $this->assertSame([1, 0, 1], [BookSeason::query()->count(), BookReturn::query()->count(), Voucher::query()->where('voucher_type', 'purchase_return')->count()]);
    }
}
