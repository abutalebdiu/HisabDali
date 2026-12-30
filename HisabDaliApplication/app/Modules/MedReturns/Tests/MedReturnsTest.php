<?php

namespace App\Modules\MedReturns\Tests;

use App\Models\Voucher;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\Items\Models\Item;
use App\Modules\MedReturns\Models\MedReturn;
use App\Modules\MedReturns\Models\MedReturnAnswer;
use App\Modules\MedReturns\Support\MedReturnException;
use App\Modules\MedReturns\Support\ReturnList;
use App\Modules\MedReturns\Support\Returns;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M83.04 Medicine given back to its company: out of the stock on 1195, and 0 there when all is answered, to the paisa. Added by hand (batch 46). */
class MedReturnsTest extends TestCase
{
    use PharmacySetup;
    use RefreshDatabase;

    private CompanyTerm $of;

    private Item $tab;

    private Voucher $bought;

    /** 70 tablets for ৳233.31, out of date since 10 December; 50 of a batch that ends in a month. */
    private function shop(): void
    {
        $this->of = $this->company();
        $this->tab = $this->medicine();
        $this->bought = $this->buy($this->party(), $this->tab, '2026-06-01', '7', '33.33', 'B1', '2026-12-10');
    }

    private function party(): string
    {
        return (string) $this->of->party_id;
    }

    /** @param array<string, mixed> $row @param array<string, mixed> $more */
    private function give(array $row = [], array $more = []): MedReturn
    {
        return Returns::give($this->business, $more + ['form_key' => (string) Str::uuid(), 'party_id' => $this->party(), 'given_on' => '2026-12-20', 'rows' => [$row + ['lot_id' => (string) $this->lot('B1')->id, 'store_id' => $this->store(), 'qty' => '13', 'unit_id' => $this->unit('piece'), 'why' => 'over']]], (string) $this->user->id);
    }

    /** @param array<string, mixed> $row @param array<string, mixed> $more */
    private function answer(MedReturn $paper, array $row, array $more = []): MedReturnAnswer
    {
        return Returns::answer($this->business, $paper, $more + ['form_key' => (string) Str::uuid(), 'answered_on' => '2026-12-22', 'rows' => [(string) $paper->lines()->first()->id => $row]], (string) $this->user->id);
    }

    private function balance(string $lot): int
    {
        return Num::parse((string) $this->lot($lot)->qty_balance, Num::QTY);
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (MedReturnException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('med_returns.', $e->userMessage());
        }
    }

    public function test_given_goods_leave_the_stock_and_wait_and_every_answer_ends_at_nothing(): void
    {
        $this->shop();
        $this->assertSame([23331, 23331], [$this->stock(), $this->worth()]);
        $paper = $this->give();
        // 23331 × 13 ÷ 70 = 4332.9
        $this->assertSame([4333, 18998, 18998, 57000, 0], [$this->net('1195', $this->party()), $this->stock(), $this->worth(), $this->balance('B1'), $this->net('5230')]);
        $this->assertSame(1, $paper->number);
        $this->assertSame([[(string) $paper->id], []], [ReturnList::query($this->business, 'waiting')->pluck('id')->all(), ReturnList::query($this->business, 'done')->pluck('id')->all()]);

        // Four: money, partly off what is owed and partly in hand. 4333 × 4 ÷ 13 = 1333.2
        $this->answer($paper, ['how' => 'money', 'qty' => '4', 'unit_id' => $this->unit('piece')], ['less_paisa' => 800, 'cash_paisa' => 333, 'account_id' => $this->account('1010')]);
        $this->assertSame([3000, 200, 333, 23331 - 800], [$this->net('1195'), $this->net('5230'), $this->net('1010'), Suppliers::owed($this->business, $this->party())]);
        $this->assertSame(23331 - 800, PurchaseDues::openDue(collect([$this->bought->fresh()]))[(string) $this->bought->id]);

        // Five: the same medicine instead, a new batch, at what those five had cost. 3000 × 5 ÷ 9 = 1666.7
        $this->answer($paper, ['how' => 'goods', 'qty' => '5', 'unit_id' => $this->unit('piece'), 'came_lot' => 'NEW1', 'came_expires_on' => '2028-06-30']);
        $this->assertSame([1333, 200, 18998 + 1667, 18998 + 1667, 5000], [$this->net('1195'), $this->net('5230'), $this->stock(), $this->worth(), $this->balance('NEW1')]);
        $new = $this->lot('NEW1');
        $this->assertSame(['2028-06-30', 'return', $this->party()], [$new->expires_on->toDateString(), $new->source_type, (string) $new->party_id]);
        $this->assertSame('part', ReturnList::figures([$paper->fresh(['lines', 'voucher'])])[(string) $paper->id]['state']);

        // The last four: they do not take them.
        $last = $this->answer($paper, ['how' => 'lost']);
        $this->assertSame([0, 0, 1533], [$this->net('1195'), $this->net('1195', $this->party()), $this->net('5230')]);
        $this->assertSame([[], [(string) $paper->id]], [ReturnList::query($this->business, 'waiting')->pluck('id')->all(), ReturnList::query($this->business, 'done')->pluck('id')->all()]);
        $this->refused('answered', fn () => $this->answer($paper, ['how' => 'lost']));

        // Taken back: the answers first, then the paper; then nothing is left of it anywhere.
        $this->assertSame('answer_first', rescue(fn () => Returns::undo($paper, 'ভুল করে লেখা হয়েছে', (string) $this->user->id), fn ($e) => $e instanceof VoucherException ? $e->codeKey : $e, false));
        Returns::undoAnswer($paper, (string) $last->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([1333, 200], [$this->net('1195'), $this->net('5230')]);

        foreach (MedReturnAnswer::query()->get() as $row) {
            $row->stands() && Vouchers::reverse($row->voucher, 'সাধারণ পাতা থেকে বাতিল', (string) $this->user->id);
        }

        $this->assertSame([4333, 0, 0, 23331], [$this->net('1195'), $this->net('5230'), $this->net('1010'), Suppliers::owed($this->business, $this->party())]);
        Vouchers::reverse($paper->voucher, 'সাধারণ পাতা থেকে বাতিল', (string) $this->user->id);
        $this->assertSame([0, 23331, 23331, 70000, 0], [$this->net('1195'), $this->stock(), $this->worth(), $this->balance('B1'), $this->balance('NEW1')]);
        $this->refused('undone', fn () => $this->answer($paper, ['how' => 'lost']));
        $this->assertSame([(string) $paper->id], ReturnList::query($this->business, 'undone')->pluck('id')->all());
    }

    public function test_by_strip_with_a_better_price_and_goods_at_a_typed_price(): void
    {
        $this->shop();
        $paper = $this->give(['qty' => '3', 'unit_id' => $this->unit('strip')]);
        $this->assertSame([9999, 40000], [$this->net('1195'), $this->balance('B1')]);
        // More than they had cost: it comes off the losses.
        $this->answer($paper, ['how' => 'money', 'qty' => '1', 'unit_id' => $this->unit('strip')], ['cash_paisa' => 4000, 'account_id' => $this->account('1010')]);
        $this->assertSame([6666, -667], [$this->net('1195'), $this->net('5230')]);
        // Two strips for the other two, priced by the shop.
        $this->answer($paper, ['how' => 'goods', 'came_qty' => '2', 'came_unit_id' => $this->unit('strip'), 'came_lot' => 'N2', 'came_expires_on' => '2028-01-31', 'came_paisa' => 5001]);
        $this->assertSame([0, -667 + 1665, 20000], [$this->net('1195'), $this->net('5230'), $this->balance('N2')]);
        $this->assertSame($this->stock(), $this->worth());
    }

    public function test_fewer_pieces_are_worth_less_and_more_pieces_not_more(): void
    {
        $this->shop();
        $first = $this->give(['qty' => '10']);
        $this->answer($first, ['how' => 'goods', 'came_qty' => '8', 'came_lot' => 'LESS', 'came_expires_on' => '2028-01-31']);
        // 3333 for ten: eight are worth 2666, the rest is lost.
        $this->assertSame([0, 667], [$this->net('1195'), $this->net('5230')]);
        $second = $this->give(['qty' => '10']);
        $before = [$this->net('5230'), $this->net('1195')];
        $this->answer($second, ['how' => 'goods', 'came_qty' => '12', 'came_lot' => 'MORE', 'came_expires_on' => '2028-01-31']);
        $this->assertSame([$before[0], 0], [$this->net('5230'), $this->net('1195')]);
        $this->assertSame($this->stock(), $this->worth());
    }

    public function test_what_they_do_not_take_comes_back_only_when_it_cannot_be_sold_again(): void
    {
        $this->shop();
        $this->buy($this->party(), $this->tab, '2026-12-01', '5', '40', 'B2', '2027-01-20');
        $paper = $this->give();
        $this->answer($paper, [], ['all' => 'back']);
        $this->assertSame([0, 0, 70000], [$this->net('1195'), $this->net('5230'), $this->balance('B1')]);
        $this->assertSame($this->stock(), $this->worth());

        // Spoilt, but the day on the packet is still to come: back in the stock it would be sold.
        $spoilt = $this->give(['lot_id' => (string) $this->lot('B2')->id, 'why' => 'spoilt', 'qty' => '5']);
        $this->assertSame('spoilt', $spoilt->lines()->first()->why);
        $this->refused('back', fn () => $this->answer($spoilt, ['how' => 'back']));
        $this->answer($spoilt, [], ['all' => 'lost']);
        $this->assertSame(0, $this->net('1195'));
        // The day on the packet says what is out of date, not the person.
        $this->assertSame('soon', $this->give(['lot_id' => (string) $this->lot('B2')->id, 'why' => 'over', 'qty' => '5'])->lines()->first()->why);
        $this->assertSame('over', $this->give(['why' => 'soon', 'qty' => '1'])->lines()->first()->why);
    }

    public function test_a_whole_batch_that_comes_back_and_free_pieces_without_a_cost(): void
    {
        $this->shop();
        // All of the batch: it is empty, and opens again when the company brings it back.
        $paper = $this->give(['qty' => '7', 'unit_id' => $this->unit('strip')]);
        $this->assertSame([23331, 0, 0], [$this->net('1195'), $this->worth(), $this->balance('B1')]);
        $this->answer($paper, [], ['all' => 'back']);
        $this->assertSame([0, 23331, 70000, 'open'], [$this->net('1195'), $this->stock(), $this->balance('B1'), $this->lot('B1')->status]);

        // Free pieces cost nothing: the papers stand, no sum moves, and all of it can be taken back.
        $free = $this->medicine('নমুনা সিরাপ');
        $this->buy($this->party(), $free, '2026-06-01', '1', '0', 'FREE', '2026-12-10');
        $gift = $this->give(['lot_id' => (string) $this->lot('FREE')->id, 'qty' => '10']);
        $said = $this->answer($gift, ['how' => 'lost']);
        $this->assertSame([0, 0, 0], [$this->net('1195'), $this->net('5230'), $this->balance('FREE')]);
        Returns::undoAnswer($gift, (string) $said->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        // Money for what had cost nothing is a gain.
        $said = $this->answer($gift, ['how' => 'money'], ['cash_paisa' => 500, 'account_id' => $this->account('1010')]);
        $this->assertSame([0, -500, 500], [$this->net('1195'), $this->net('5230'), $this->net('1010')]);
        Returns::undoAnswer($gift, (string) $said->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        Returns::undo($gift, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([0, 0, 0, 10000], [$this->net('1195'), $this->net('5230'), $this->net('1010'), $this->balance('FREE')]);
    }

    public function test_goods_that_came_instead_and_are_sold_already(): void
    {
        $this->shop();
        $paper = $this->give(['qty' => '20']);
        // The company sends the same number of batch: it is a lot of its own, never the one that is out of date.
        $said = $this->answer($paper, ['how' => 'goods', 'came_lot' => 'B1', 'came_expires_on' => '2028-01-31']);
        $this->assertSame([50000, 20000], [$this->balance('B1'), $this->balance('B1-2')]);
        $sale = $this->sell('2026-12-22', [[$this->tab, 'strip', '1', '45']]);
        $this->assertSame([50000, 10000], [$this->balance('B1'), $this->balance('B1-2')]);
        $was = [$this->net('1195'), $this->net('5230'), $this->stock(), $this->worth()];
        $this->assertNotNull(rescue(fn () => Returns::undoAnswer($paper, (string) $said->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id), fn ($e) => Vouchers::message($e), false));
        $this->assertSame($was, [$this->net('1195'), $this->net('5230'), $this->stock(), $this->worth()]);
        Vouchers::reverse($sale, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        Returns::undoAnswer($paper, (string) $said->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([6666, 0, $this->worth()], [$this->net('1195'), $this->net('5230'), $this->stock()]);
    }

    /** Parts answered and taken back in any order: at every step 1195 holds the cost of what waits, and at the end nothing is left. */
    public function test_answers_in_any_order_to_the_paisa(): void
    {
        $this->shop();
        $start = [$this->net('1195'), $this->net('5230'), $this->net('1010'), $this->net('2010'), $this->stock()];

        foreach ([1, 2, 3] as $seed) {
            mt_srand($seed);
            $paper = $this->give(['qty' => '37']);
            $line = (string) $paper->lines()->first()->id;
            $stand = [];

            for ($i = 0; $i < 14; $i++) {
                $left = Returns::open($paper)[$line];

                if ($left['qty'] > 0 && (mt_rand(0, 2) > 0 || $stand === [])) {
                    $how = ['money', 'goods', 'lost', 'back'][mt_rand(0, 3)];
                    $stand[] = $this->answer($paper, ['how' => $how, 'qty' => (string) mt_rand(1, intdiv($left['qty'], 1000)), 'unit_id' => $this->unit('piece')] + ($how === 'goods' ? ['came_qty' => (string) mt_rand(1, 20), 'came_expires_on' => '2028-06-30', 'came_paisa' => mt_rand(0, 1) ? null : mt_rand(0, 9000)] : []),
                        $how === 'money' ? ['less_paisa' => mt_rand(1, 20000), 'cash_paisa' => mt_rand(0, 9000), 'account_id' => $this->account('1010')] : []);
                } else {
                    $at = array_rand($stand);
                    Returns::undoAnswer($paper, (string) $stand[$at]->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
                    unset($stand[$at]);
                }

                $left = Returns::open($paper)[$line];
                $this->assertSame([$this->net('1195'), $this->worth(), true], [$left['cost'], $this->stock(), $left['qty'] > 0 || $left['cost'] === 0], "seed {$seed}, step {$i}");
            }

            foreach ($stand as $answer) {
                Returns::undoAnswer($paper, (string) $answer->id, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
            }

            Returns::undo($paper, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
            $this->assertSame($start, [$this->net('1195'), $this->net('5230'), $this->net('1010'), $this->net('2010'), $this->stock()]);
        }
    }

    public function test_what_is_refused_and_a_form_sent_twice(): void
    {
        $this->shop();
        $key = (string) Str::uuid();
        $paper = $this->give([], ['form_key' => $key]);
        $this->assertSame((string) $paper->id, (string) $this->give([], ['form_key' => $key])->id);
        $this->assertSame(1, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'med_return')->count());

        $this->refused('nothing', fn () => $this->give([], ['rows' => []]));
        $this->refused('party', fn () => $this->give([], ['party_id' => null]));
        $this->refused('lot', fn () => $this->give(['lot_id' => (string) Str::uuid()]));
        $this->refused('unit', fn () => $this->give(['unit_id' => $this->unit('kg')]));
        // More than lies in the batch.
        $this->assertNotNull(rescue(fn () => $this->give(['qty' => '58']) && null, fn ($e) => Vouchers::message($e), false));
        $this->assertSame(1, MedReturn::query()->withoutGlobalScope('business')->count());

        $this->refused('no_answer', fn () => $this->answer($paper, []));
        $this->refused('sum', fn () => $this->answer($paper, ['how' => 'money']));
        $this->refused('for_what', fn () => $this->answer($paper, ['how' => 'lost'], ['less_paisa' => 100]));
        $this->refused('account', fn () => $this->answer($paper, ['how' => 'money'], ['cash_paisa' => 100]));
        $this->refused('more_than_waits', fn () => $this->answer($paper, ['how' => 'lost', 'qty' => '14', 'unit_id' => $this->unit('piece')]));
        $this->refused('came_expiry', fn () => $this->answer($paper, ['how' => 'goods']));
        $this->refused('came_over', fn () => $this->answer($paper, ['how' => 'goods', 'came_expires_on' => '2026-12-01']));
        $this->refused('before', fn () => $this->answer($paper, ['how' => 'lost'], ['answered_on' => '2026-12-19']));
        $same = (string) Str::uuid();
        $this->answer($paper, ['how' => 'lost'], ['form_key' => $same]);
        $this->answer($paper, ['how' => 'lost'], ['form_key' => $same]);
        $this->assertSame([1, 0], [MedReturnAnswer::query()->withoutGlobalScope('business')->count(), $this->net('1195')]);

        // More off than is owed: the company owes the shop, and the next purchase takes it.
        $next = $this->give(['qty' => '1']);
        $this->answer($next, ['how' => 'money'], ['less_paisa' => 30000]);
        $this->assertSame([-6669, 0], [Suppliers::owed($this->business, $this->party()), $this->net('1195')]);
    }

    public function test_the_pages_from_the_expiry_list_to_the_paper(): void
    {
        $this->shop();
        $this->asMember($this->user, $this->business);
        $lot = $this->lot('B1');
        $this->clean($this->get(route('panel.med_returns.index')))->assertSee(__('med_returns.none.waiting'));
        $this->clean($this->get(route('panel.expiry_watch.index', ['tab' => 'over'])))->assertSee(route('panel.med_returns.create', ['lot' => $lot->id]), false);
        $page = $this->clean($this->get(route('panel.med_returns.create', ['lot' => $lot->id])))->assertSee('নমুনা ট্যাব ৫০০')->assertSee('B1');
        preg_match('/name="rows\[([0-9a-f]{32})\]\[lot_id\]"/', (string) $page->getContent(), $m);
        $row = ['lot_id' => $lot->id, 'store_id' => $this->store(), 'qty' => '১৩', 'unit_id' => $this->unit('piece'), 'why' => 'over'];
        $send = ['form_key' => (string) Str::uuid(), 'party_id' => $this->party(), 'given_on' => '২০২৬-১২-২০', 'given_to' => 'নমুনা প্রতিনিধি'];
        // Only the name of who took it, as the page says.
        $this->post(route('panel.med_returns.store'), ['given_to' => 'রহিম ০১৭১২-৩৪৫৬৭৮'] + $send + ['rows' => [$m[1] => $row + ['on' => '1']]])->assertSessionHasErrors('given_to');
        // Nothing ticked.
        $this->from(route('panel.med_returns.create'))->post(route('panel.med_returns.store'), $send + ['rows' => [$m[1] => $row]])->assertSessionHasErrors('rows');
        $this->clean($this->get(route('panel.med_returns.create')));
        $this->post(route('panel.med_returns.store'), $send + ['rows' => [$m[1] => $row + ['on' => '1']]])->assertSessionHasNoErrors()->assertRedirect();
        $paper = MedReturn::query()->firstOrFail();
        $show = route('panel.med_returns.show', $paper);
        $this->clean($this->get($show))->assertSee('৪৩.৩৩');
        $this->clean($this->get(route('panel.med_returns.index')))->assertSee('নমুনা ফার্মা')->assertSee('৪৩.৩৩');
        // The paper for the company never says what the goods had cost.
        $this->clean($this->get(route('panel.med_returns.paper', $paper)))->assertSee('B1')->assertSee('১৩')->assertDontSee('৪৩.৩৩')->assertDontSee('৩.৩৩');
        $this->clean($this->get(route('panel.med_returns.answer', $paper)));
        $id = (string) $paper->lines()->first()->id;
        $answer = fn (array $data): TestResponse => $this->from(route('panel.med_returns.answer', $paper))->post(route('panel.med_returns.answer.store', $paper), $data + ['form_key' => (string) Str::uuid(), 'answered_on' => '২০২৬-১২-২২', 'account_id' => $this->account('1010')]);
        $answer(['rows' => [$id => ['how' => 'money', 'qty' => '৩', 'unit_id' => $this->unit('piece')]]])->assertSessionHasErrors('less');
        $this->clean($this->get(route('panel.med_returns.answer', $paper)));
        $answer(['less' => '১০.৫০', 'rows' => [$id => ['how' => 'money', 'qty' => '৩', 'unit_id' => $this->unit('piece')]]])->assertSessionHasNoErrors()->assertRedirect($show);
        $answer(['rows' => [$id => ['how' => 'goods', 'qty' => '১', 'unit_id' => $this->unit('strip'), 'came_qty' => '১', 'came_unit_id' => $this->unit('strip'), 'came_lot' => 'n9', 'came_expires_on' => '২০২৮-০৬-৩০', 'came_sum' => '৩৫']]])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame([0, 4333 - 1050 - 3500], [$this->net('1195'), $this->net('5230')]);
        $this->clean($this->get($show))->assertSee('১০.৫০');
        $this->get(route('panel.med_returns.answer', $paper))->assertRedirect($show);

        $first = MedReturnAnswer::query()->orderBy('created_at')->firstOrFail();
        $this->from($show)->post(route('panel.med_returns.undo', $paper), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasErrors('reason');
        $this->from($show)->post(route('panel.med_returns.answer.undo', [$paper, $first]), ['reason' => 'কম'])->assertSessionHasErrors('reason');
        $this->from($show)->post(route('panel.med_returns.answer.undo', [$paper, $first]), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(1000, Num::parse((string) (Returns::open($paper)[$id]['qty'] / 1000), Num::QTY) / 3);
    }

    public function test_every_page_in_english_and_who_may_see_and_write(): void
    {
        $this->of = $this->company('Sample Pharma');
        $this->tab = $this->medicine('Sample Tab 500');
        $this->bought = $this->buy($this->party(), $this->tab, '2026-06-01', '7', '33.33', 'B1', '2026-12-10');
        $paper = $this->give();
        $this->answer($paper, ['how' => 'goods', 'qty' => '3', 'came_lot' => 'E1', 'came_expires_on' => '2028-06-30']);
        $this->asMember($this->user, $this->business);

        foreach ([route('panel.med_returns.index'), route('panel.med_returns.create'), route('panel.med_returns.show', $paper), route('panel.med_returns.answer', $paper), route('panel.med_returns.paper', $paper), route('panel.expiry_watch.index'), route('panel.expiry_watch.days'), route('panel.company_dues.index'), route('panel.licences.index')] as $url) {
            $this->english($url);
        }

        // Who only looks sees no cost and cannot write.
        $this->only(['commerce.pharmacy.return.view']);
        $this->clean($this->withSession(['locale' => 'bn'])->get(route('panel.med_returns.show', $paper)))->assertDontSee('৪৩.৩৩')->assertDontSee(route('panel.med_returns.answer', $paper), false);
        $this->clean($this->get(route('panel.med_returns.index')))->assertDontSee('৩৩.৩৩');
        $this->get(route('panel.med_returns.create'))->assertForbidden();
        $this->post(route('panel.med_returns.answer.store', $paper), [])->assertForbidden();
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.med_returns.index'))->assertForbidden();

        // Somebody else's paper is not there.
        [$other, $theirs] = $this->owner('pharmacy');
        $this->pharmacyOn($theirs);
        $this->asMember($other, $theirs);
        $this->get(route('panel.med_returns.show', $paper))->assertNotFound();
        $this->post(route('panel.med_returns.undo', $paper), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertNotFound();
        $this->assertSame([], ReturnList::query($theirs, 'waiting')->pluck('id')->all());
    }
}
