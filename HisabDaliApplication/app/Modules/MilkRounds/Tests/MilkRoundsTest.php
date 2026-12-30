<?php

namespace App\Modules\MilkRounds\Tests;

use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\DairyMilk\Support\MilkSheet;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\KeptMilk;
use App\Modules\LivestockBooks\Support\Shares;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\MilkBills\Support\MilkBills;
use App\Modules\MilkRounds\Models\MilkDelivery;
use App\Modules\MilkRounds\Models\MilkRoundDay;
use App\Modules\MilkRounds\Support\Deliveries;
use App\Modules\MilkRounds\Support\RoundNews;
use App\Modules\MilkRounds\Support\RoundSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58.05 The milk given on a round: one press, putting right, two people at once, a price of the day, milk of a cow after a medicine. Added by hand (batch 36). */
class MilkRoundsTest extends TestCase
{
    use MilkSetup;
    use RefreshDatabase;

    /** @param array<string, string> $milk @param array<string, string> $was @param array<string, mixed> $more */
    private function sheet(array $milk, array $was = [], array $more = []): array
    {
        return $more + ['day' => '2026-12-22', 'time' => 'morning', 'milk' => $milk, 'was' => $was];
    }

    public function test_one_press_writes_everybody_and_a_field_puts_one_right(): void
    {
        $this->clean($this->get(route('panel.milk_rounds.index')))->assertSee(__('milk_rounds.none'));
        [$a, $b, $c] = [$this->customer('রফিক', 2), $this->customer('সালমা', 1.5, 1), $this->customer('মিষ্টি ঘর', null, 10)];
        $late = $this->customer('নতুন', 1, null, ['starts_on' => '2026-12-23']);
        $page = $this->clean($this->get(route('panel.milk_rounds.index', ['time' => 'morning'])))->assertSee('value="১.৫"', false)->assertSee(__('milk_rounds.rests', ['n' => '১']))->assertSee(__('milk_rounds.save'));
        $page->assertDontSee('milk['.$late->id.']', false);

        $this->post(route('panel.milk_rounds.save'), $this->sheet([$a->id => '২', $b->id => '1.5', $c->id => '0'], [$a->id => '', $b->id => '', $c->id => '']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([3, 3.5], [MilkDelivery::query()->count(), Deliveries::given($this->business, '2026-12-22', '2026-12-22')['2026-12-22']]);

        // Sent twice nothing is added; one field puts one right.
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$a->id => '2', $b->id => '1.5', $c->id => '0'], [$a->id => '', $b->id => '', $c->id => '']))->assertSessionHasNoErrors();
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$a->id => '3', $b->id => '1.5', $c->id => ''], [$a->id => '2', $b->id => '1.5', $c->id => '0']))->assertSessionHasNoErrors();
        $this->assertSame([3, 4.5], [MilkDelivery::query()->count(), Deliveries::given($this->business, '2026-12-01', '2026-12-31')['2026-12-22']]);
        $this->clean($this->get(route('panel.milk_rounds.index', ['time' => 'morning'])))->assertSee('value="৩"', false)->assertSee(__('milk_rounds.save_again'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'agri.livestock.milk.round.written']);
        // Who looks later sees what was put right (2 to 3 litres).
        $this->assertSame([[2, 3]], DB::table('audit_logs')->where('event', 'agri.livestock.milk.round.written')->pluck('meta')->map(fn ($m) => json_decode((string) $m, true)['changed'][$a->id] ?? null)->filter()->values()->all());

        $this->post(route('panel.milk_rounds.save'), ['day' => ['x'], 'time' => 'noon', 'milk' => 'z'])->assertSessionHasErrors(['day', 'time', 'milk']);
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$a->id => 'অনেক']))->assertSessionHasErrors('milk.'.$a->id);
        $this->assertSame('stranger', $this->milkRefusal(fn () => $this->give([$late->id => 1.0], '2026-12-22')));
        $this->assertSame('day_later', $this->milkRefusal(fn () => $this->give([$a->id => 1.0], '2026-12-23')));
        $this->assertSame('day_old', $this->milkRefusal(fn () => $this->give([$a->id => 1.0], '2026-09-01')));
    }

    public function test_two_people_at_once_and_milk_on_a_bill(): void
    {
        [$a, $b] = [$this->customer('রফিক'), $this->customer('সালমা')];
        $this->price(80);
        $this->give([$a->id => 2.0, $b->id => 2.0], '2026-12-22');
        // His page still shows 1 for the first one.
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$a->id => '5', $b->id => '3'], [$a->id => '1', $b->id => '2']))->assertSessionHasErrors('milk');
        // A page of before anything was written.
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$a->id => '5'], [$a->id => '']))->assertSessionHasErrors('milk');
        $this->assertSame([2.0, 2.0], MilkDelivery::query()->orderBy('created_at')->pluck('qty')->all());

        $bill = $this->bill($a);
        $this->assertSame('billed', $this->milkRefusal(fn () => $this->give([$a->id => 4.0], '2026-12-22')));
        $this->clean($this->get(route('panel.milk_rounds.index', ['time' => 'morning'])))->assertSee(__('milk_rounds.billed'))->assertDontSee('name="milk['.$a->id.']"', false);
        MilkBills::undo($bill, 'ভুল হয়েছিল', (string) $this->user->id);
        $this->assertSame(1, $this->give([$a->id => 4.0], '2026-12-22'));
    }

    public function test_a_price_for_this_milk_alone_only_from_who_sets_prices(): void
    {
        $c = $this->customer('সংগ্রহকারী', 20, null, ['kind' => 'collector']);
        $this->price(60);
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '20'], [$c->id => ''], ['price' => [$c->id => '৬২.৫০'], 'price_was' => [$c->id => ''], 'price_note' => [$c->id => 'ফ্যাট ৪.২'], 'price_note_was' => [$c->id => '']]))->assertSessionHasNoErrors();
        $row = MilkDelivery::query()->sole();
        $this->assertSame([6250, 'ফ্যাট ৪.২', ['litres' => 20.0, 'paisa' => 125000]], [$row->price_paisa, $row->price_note, MilkBills::open($this->business, '2026-12-22', '2026-12-22')]);
        $this->clean($this->get(route('panel.milk_rounds.index', ['time' => 'morning'])))->assertSee('ফ্যাট ৪.২');
        // A hidden field that no page wrote is refused, not a page that breaks (batch 36, review).
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '20'], [$c->id => '20'], ['price' => [$c->id => '62.5'], 'price_was' => [$c->id => '-5']]))->assertSessionHasErrors('price_was.'.$c->id);

        // A helper changes the litres; the price he cannot see stays, and one he sends is not read.
        $this->only(['agri.livestock.unit.view', 'agri.livestock.milk.deliver']);
        $html = $this->clean($this->get(route('panel.milk_rounds.index', ['time' => 'morning'])))->getContent();
        $this->assertStringNotContainsString('৳', $html);
        $this->assertStringNotContainsString('৬২.৫', $html);
        $this->assertStringNotContainsString('ফ্যাট', $html);
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '21'], [$c->id => '20'], ['price' => [$c->id => '1'], 'price_was' => [$c->id => '']]))->assertSessionHasNoErrors();
        $this->assertSame([21.0, 6250], [$row->refresh()->qty, $row->price_paisa]);
        $this->only(['agri.livestock.unit.view', 'agri.livestock.milk.view']);
        $this->get(route('panel.milk_rounds.index'))->assertForbidden();
        $this->post(route('panel.milk_rounds.save'), [])->assertForbidden();
    }

    public function test_the_milk_of_a_cow_after_a_medicine_is_kept_apart(): void
    {
        [$lali, $kali] = [$this->dairyCow('লালী'), $this->dairyCow('কালী')];
        $c = $this->customer('রফিক', 6);
        $this->price(80);
        $this->milk($lali, '2026-12-22', 'morning', 6);
        $this->milk($kali, '2026-12-22', 'morning', 4);
        $this->milk($kali, '2026-12-22', 'evening', 3);
        $this->record($kali, 'treatment', ['done_on' => '2026-12-21', 'name' => 'ওষুধ', 'wait' => ['milk' => 3]]);
        $sheet = RoundSheet::of($this->business, '2026-12-22', 'morning', true);
        $this->assertSame([10.0, 4.0, 6.0, [$kali->id]], [$sheet['milk'], $sheet['apart'], $sheet['to_give'], array_keys($sheet['waiting'])]);
        $this->clean($this->get(route('panel.milk_rounds.index', ['time' => 'morning'])))->assertSee(__('milk_rounds.wait.kept'))->assertSee('কালী');

        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '6'], [$c->id => '']))->assertSessionHasErrors('wait');
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '6'], [$c->id => ''], ['wait' => 'mixed']))->assertSessionHasErrors('wait_reason');
        $this->assertSame(0, MilkDelivery::query()->count());
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '6'], [$c->id => ''], ['wait' => 'kept']))->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-22' => 4.0], KeptMilk::litres($this->business, '2026-12-01', '2026-12-31'));

        // Not sold on the sheet of the day; only the milk of that time is out of the shares.
        $went = MilkFigures::went($this->business, '2026-12-22', '2026-12-22')['2026-12-22'];
        $this->assertSame([6.0, 4.0, 3.0], [$went['sold'], $went['kept'], MilkSheet::of($this->business, '2026-12-22', 'morning')['left']]);
        $this->clean($this->get(route('panel.dairy_milk.index')))->assertSee(__('dairy_milk.went.kept'));
        $this->clean($this->get(route('panel.dairy_milk.month')))->assertSee(__('dairy_milk.went.kept'));
        $this->assertSame([6000, 3000], array_column(Shares::of($this->business, 'milk', '2026-12-22', 9000), 'paisa'));

        // Her milking put right later counts right.
        $this->milk($kali, '2026-12-22', 'morning', 5);
        $this->assertSame(['2026-12-22' => 5.0], KeptMilk::litres($this->business, '2026-12-22', '2026-12-22'));

        // He says it was mixed after all: her milk takes part again, and the reason stands.
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '6'], [$c->id => '6'], ['wait' => 'mixed', 'wait_reason' => 'ডাক্তার বলেছেন অসুবিধা নেই']))->assertSessionHasNoErrors();
        $this->assertSame([[], 'mixed'], [KeptMilk::litres($this->business, '2026-12-22', '2026-12-22'), MilkRoundDay::query()->sole()->wait]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'agri.livestock.milk.round.waited']);
    }

    public function test_a_common_sale_of_all_milk_without_the_milk_that_was_kept_apart(): void
    {
        [$lali, $kali] = [$this->dairyCow('লালী'), $this->dairyCow('কালী')];
        $this->milk($lali, '2026-12-22', 'morning', 6);
        $this->milk($kali, '2026-12-22', 'morning', 4);
        $this->record($kali, 'treatment', ['done_on' => '2026-12-21', 'name' => 'ওষুধ', 'wait' => ['milk' => 3]]);
        $this->clean($this->get(route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => 'all-milk', 'what' => 'milk'])))->assertSee(__('livestock_books.fields.kept'));
        $this->clean($this->get(route('panel.livestock_books.trades.index')))->assertSee(route('panel.milk_bills.index'), false);
        $form = ['kind' => 'sale', 'of' => 'all-milk', 'what' => 'milk', 'done_on' => '2026-12-22', 'lines' => [['qty' => '6', 'amount' => '480']], 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->post(route('panel.livestock_books.trades.store'), $form + ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('wait_ok');
        $this->post(route('panel.livestock_books.trades.store'), $form + ['form_key' => (string) Str::uuid(), 'kept' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([48000, 0, 4.0], [$this->milkMoney($lali), $this->milkMoney($kali), MilkFigures::went($this->business, '2026-12-22', '2026-12-22')['2026-12-22']['kept']]);

        // One cow by herself keeps the old rule: her milk is what is sold.
        $this->assertSame('wait', $this->refusal(fn () => $this->trade('sale', $kali, ['qty' => '4', 'amount_paisa' => 100], ['what' => 'milk', 'done_on' => '2026-12-22', 'kept' => true])));
        Trades::undo(LivestockTrade::query()->sole(), 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([0, 0, 0], [$this->milkMoney($lali), DB::table('livestock_milk_kept')->count(), $this->balance('1010')]);
    }

    public function test_the_page_in_english_and_another_farm(): void
    {
        $c = $this->customer('Rafiq', 2, 1);
        $cow = $this->dairyCow('Lali');
        $this->milk($cow, '2026-12-22', 'morning', 1);
        $this->record($cow, 'treatment', ['done_on' => '2026-12-21', 'name' => 'Medicine', 'wait' => ['milk' => 3]]);
        $this->give([$c->id => 2.0], '2026-12-22', 'morning', ['answer' => 'kept']);
        $this->language('en');
        $this->english(route('panel.milk_rounds.index', ['time' => 'morning']));
        $this->get(route('panel.milk_rounds.index', ['time' => 'morning']))->assertSee(__('milk_rounds.over'));

        [, $other] = $this->owner('dairy');
        $this->livestockOn($other);
        $this->freshAccess();
        $this->get(route('panel.milk_rounds.index', ['time' => 'morning']))->assertOk()->assertDontSee('Rafiq');
        $this->post(route('panel.milk_rounds.save'), $this->sheet([$c->id => '9'], [$c->id => '2']))->assertSessionHasErrors('milk');
        $this->assertSame(2.0, (float) DB::table('milk_deliveries')->sole()->qty);
    }

    /** Batch 51: a round with customers that nobody wrote, once in the evening, off when the farm says so. */
    public function test_one_notice_of_a_round_that_is_not_written(): void
    {
        $told = fn () => \Illuminate\Support\Facades\DB::table('notifications')->where(['type' => 'dairy.round', 'channel' => 'in_app'])->orderBy('created_at')->pluck('body')->all();
        $rahim = $this->customer('রহিম', 2, 1);
        // Never wrote a round: nothing is asked of a farm that does not use it.
        $this->assertSame(0, RoundNews::run());
        $this->give([(string) $rahim->getKey() => 2], '2026-12-20');
        $this->give([(string) $rahim->getKey() => 1], '2026-12-21', 'evening');
        // Somebody who takes none in the evening, and a pause, leave no round open.
        $this->give([(string) $rahim->getKey() => 2], '2026-12-22');
        $this->assertSame([['day' => '2026-12-21', 'time' => 'morning'], ['day' => '2026-12-22', 'time' => 'evening']], RoundNews::missing($this->business));
        $this->assertSame([1, 0], [RoundNews::run(), RoundNews::run()]);
        $body = $told();
        $this->assertCount(1, $body);
        $this->assertStringContainsString('গতকাল সকাল, আজ বিকেল', $body[0]);
        $this->assertStringNotContainsString('রহিম', $body[0]);

        $this->travel(1)->days();
        \App\Modules\DairyCows\Support\DairySettings::save($this->business, ['round_notice' => 0]);
        $this->assertSame(0, RoundNews::run());
        \App\Modules\DairyCows\Support\DairySettings::save($this->business, ['round_notice' => 1]);
        $this->assertSame(1, RoundNews::run());
        // The page of the settings holds the switch.
        $this->get(route('panel.dairy_cows.settings'))->assertOk()->assertSee('name="round_notice"', false);
    }
}
