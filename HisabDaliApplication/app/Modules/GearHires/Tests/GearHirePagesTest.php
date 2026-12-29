<?php

namespace App\Modules\GearHires\Tests;

use App\Modules\EventGears\Support\Gears;
use App\Modules\EventGears\Support\GearUses;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Support\HireList;
use App\Modules\GearHires\Support\HireMoney;
use App\Modules\GearHires\Support\Hires;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M68.05 The pages: from the telephone to the settled deposit, in both languages; no mobile, and nothing a person may not do or see. Added by hand (batch 41). */
class GearHirePagesTest extends TestCase
{
    use HireSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGears();
    }

    /** Opens, no word of these pages is missing and no mobile is on it. */
    private function clean(TestResponse $page, bool $number = false): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(gear_hires|event_gears|event_bookings)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', (string) $page->getContent()), $m), $m[0] ?? '');
        $number || $page->assertDontSee('555111')->assertDontSee('৫৫৫১১১');

        return $page;
    }

    /** @param array<string, mixed> $more @return array<string, mixed> as the page sends it */
    private function sent(array $more = []): array
    {
        return $more + ['form_key' => $this->key(), 'party_id' => (string) $this->hasan->id, 'out_on' => '2026-12-29', 'back_on' => '2026-12-31', 'days' => '২', 'lines' => [(string) $this->chair->id => ['qty' => '২০০', 'rent_by' => 'day', 'rate' => ''], (string) $this->table->id => ['qty' => '', 'rent_by' => 'day'], (string) $this->pandal->id => ['qty' => '১', 'rent_by' => 'hire', 'rate' => '১১,০০০']],
            'carry_words' => 'ভ্যান', 'carry' => '৫০০', 'place' => 'স্কুল মাঠ', 'deposit_asked' => '৫০০০', 'discount_type' => 'amount', 'discount_value' => '৩০০'];
    }

    public function test_from_the_telephone_to_the_settled_deposit(): void
    {
        $this->clean($this->get(route('panel.gear_hires.create')))->assertSee('কত খালি দেখুন')->assertDontSee('name="form_key"', false);
        $this->clean($this->get(route('panel.gear_hires.create', ['out' => '2026-12-29', 'back' => '2026-12-28'])))->assertSee('আগে হতে পারে না');
        $this->clean($this->get(route('panel.gear_hires.create', ['out' => '2026-12-29', 'back' => '2026-12-31', 'party' => (string) $this->hasan->id])))->assertSee('খালি ৬০০')->assertSee('হাসান সাহেব');
        $this->clean($this->get(route('panel.gear_hires.create', ['out' => '2026-12-29', 'back' => '2026-12-31', 'q' => 'হাসান'])), true)->assertSee('হাসান সাহেব');

        $sent = $this->sent(['paid' => '১,০০০', 'deposit' => '৪০০০']);
        $this->post(route('panel.gear_hires.store'), $sent)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.gear_hires.store'), $sent)->assertRedirect();
        $hire = GearHire::query()->sole();
        // 2,800 + 11,000 + 500 - 300
        $this->assertSame([1400000, 2, 'স্কুল মাঠ'], [$hire->total_paisa, $hire->lines()->count(), $hire->place]);
        $money = HireMoney::figures($hire);
        $this->assertSame([100000, 400000], [$money['paid'], $money['deposit']]);
        $this->followingRedirects()->from(route('panel.gear_hires.create', ['out' => '2026-12-30', 'back' => '2026-12-31']))->post(route('panel.gear_hires.store'), $this->sent(['out_on' => '2026-12-30', 'lines' => [(string) $this->chair->id => ['qty' => '৪০১', 'rent_by' => 'day']]]))->assertSee('name="short_words"', false)->assertSee('৪০১');
        $this->from('/')->post(route('panel.gear_hires.store'), $this->sent(['place' => 'ফোন ০১৭১১-৫৫৫১১১']))->assertSessionHasErrors('place');

        $this->clean($this->get(route('panel.gear_hires.show', $hire)))->assertSee('স্কুল মাঠ')->assertSee('চাওয়া হয়েছে');
        $this->clean($this->get(route('panel.gear_hires.edit', $hire)))->assertSee('খালি ৬০০');
        $this->put(route('panel.gear_hires.update', $hire), array_diff_key($this->sent(['days' => '1', 'discount_value' => '']), ['form_key' => 1]))->assertSessionHasNoErrors()->assertRedirect(route('panel.gear_hires.show', $hire));
        // The price that was agreed for the pandal is typed again on the form; one day of chairs, no discount.
        $this->assertSame(140000 + 1100000 + 50000, $hire->fresh()->total_paisa);

        $this->clean($this->get(route('panel.gear_hires.give', $hire)))->assertSee('কথা ছিল ২০০ পিস');
        $chair = $this->lineOf($hire, $this->chair);
        $this->post(route('panel.gear_hires.give.save', $hire), ['form_key' => $this->key(), 'counts' => [$chair => '১৯০'], 'gone_on' => '2026-12-29'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.gear_hires.sheet', $hire)))->assertSee('১৯০ পিস')->assertSee('গ্রাহকের সই')->assertDontSee('বিক্রেতার সই');
        // The papers of a hire are asked by the id in their meta, over the vouchers of everybody: that has an index.
        $this->assertSame(2, DB::table('pg_indexes')->where('tablename', 'vouchers')->whereIn('indexname', ['vouchers_gear_hire', 'vouchers_event_booking'])->count());
        $this->clean($this->get(route('panel.gear_hires.edit', $hire)))->assertDontSee('name="out_on"', false);
        $this->put(route('panel.gear_hires.update', $hire), ['back_on' => '2026-12-31', 'days' => '২', 'note' => 'একদিন বাড়ল'])->assertSessionHasNoErrors();
        $this->assertSame([2, 'স্কুল মাঠ'], [$hire->fresh()->days, $hire->fresh()->place]);

        $this->clock('2027-01-02 10:00');
        $this->clean($this->get(route('panel.gear_hires.show', $hire)))->assertSee('২ দিন আগে চলে গেছে');
        $this->from(route('panel.gear_hires.show', $hire))->post(route('panel.gear_hires.came', $hire), ['form_key' => $this->key(), 'day' => '2027-01-02', 'came' => [$chair => ['whole' => '১৯১']]])->assertSessionHasErrors("counts.$chair.whole");
        $this->post(route('panel.gear_hires.came', $hire), ['form_key' => $this->key(), 'day' => '2027-01-02', 'came' => [$chair => ['whole' => '১৮৭', 'broken' => '২', 'missing' => '১']]])->assertSessionHasNoErrors();
        $this->get(route('panel.gear_hires.bill', $hire))->assertRedirect(route('panel.gear_hires.show', $hire));
        $this->post(route('panel.gear_hires.came', $hire), ['form_key' => $this->key(), 'rest' => '1'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.gear_hires.show', $hire)))->assertSee('ভেঙেছে ২');

        // Proposed: 3 × 450; nothing is billed before it is said.
        $this->clean($this->get(route('panel.gear_hires.bill', $hire)))->assertSee('value="১৩৫০"', false)->assertDontSee('name="seen"', false);
        $this->post(route('panel.gear_hires.charge', $hire), ['form_key' => $this->key(), 'late' => '২০০', 'damages' => [$chair => '১,০০০']])->assertSessionHasNoErrors();
        // 190 × 7 × 2 + 11,000 + 500 + 200 + 1,000 = 15,360
        $page = $this->clean($this->get(route('panel.gear_hires.bill', $hire)))->assertSee('১৫,৩৬০');
        preg_match('/name="seen" value="([^"]+)"/', (string) $page->getContent(), $m);
        $this->assertSame('1536000-100000-400000', $m[1]);
        $this->from('/')->post(route('panel.gear_hires.bill.save', $hire), ['form_key' => $this->key(), 'seen' => '1536000-100000-300000'])->assertSessionHasErrors('form');
        $this->post(route('panel.gear_hires.bill.save', $hire), ['form_key' => $this->key(), 'seen' => $m[1], 'paid' => '১২,৩৬০', 'billed_on' => '2027-01-02', 'account_id' => $this->cash])->assertSessionHasNoErrors()->assertRedirect(route('panel.gear_hires.show', $hire));
        $this->assertSame([GearHire::BACK, 0, 0], [$hire->fresh()->state, $this->owed(), $this->balance('2140')]);
        $this->clean($this->get(route('panel.gear_hires.show', $hire)))->assertSee('জামানতের হিসাব শেষ');
        $this->post(route('panel.gear_hires.unbill', $hire), ['form_key' => $this->key(), 'reason' => 'ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.gear_hires.not_came', $hire))->assertSessionHasNoErrors();
        $this->assertSame([GearHire::OUT, 597], [$hire->fresh()->state, Gears::have($this->chair)]);
        $this->assertBooks();
    }

    public function test_every_page_in_english_and_in_print(): void
    {
        $coming = $this->hire(['place' => 'School field', 'amount' => '500', 'deposit' => '700', 'deposit_asked_paisa' => 100000]);
        $out = $this->gone();
        Hires::comeBack($out, [$this->lineOf($out, $this->table) => ['whole' => 18, 'broken' => 1, 'missing' => 1]], false, '2026-12-29', 'rain', $this->key(), $this->by);
        $settled = $this->gone();
        Hires::comeBack($settled, [$this->lineOf($settled, $this->table) => ['whole' => 19, 'broken' => 1]], false, '2026-12-29', null, $this->key(), $this->by);
        Hires::comeBack($settled, [], true, '2026-12-29', null, $this->key(), $this->by);
        $done = $this->gone(['amount' => '3000', 'lines' => [(string) $this->pandal->id => ['qty' => 1, 'rent_by' => 'hire', 'rate_paisa' => 500000]]]);
        Hires::comeBack($done, [], true, '2026-12-28', null, $this->key(), $this->by);

        HireMoney::bill($done, $this->form(), $this->by);
        $off = $this->hire(['amount' => '400', 'deposit' => '300', 'lines' => [(string) $this->pandal->id => ['qty' => 1, 'rent_by' => 'hire']]]);
        HireMoney::callOff($off, $this->form(['reason' => 'rain', 'keep_paisa' => 10000]), $this->by);

        foreach (['bn', 'en'] as $locale) {
            $this->owner->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $this->clean($this->get(route('panel.gear_hires.create', ['out' => '2027-01-11', 'back' => '2027-01-12'])));

            foreach (HireList::TABS as $tab) {
                $this->clean($this->get(route('panel.gear_hires.index', ['tab' => $tab])));
            }

            $this->clean($this->get(route('panel.gear_hires.index', ['q' => '০১৭১১৫৫৫১১১'])), true)->assertSee('হাসান সাহেব');
            $this->clean($this->get(route('panel.gear_hires.party', (string) $this->hasan->id)));

            foreach ([$coming, $out, $settled, $done, $off] as $one) {
                $this->clean($this->get(route('panel.gear_hires.show', $one)));
                $this->clean($this->get(route('panel.gear_hires.sheet', $one)));
            }

            foreach (['edit', 'give', 'cancel'] as $name) {
                $this->clean($this->get(route('panel.gear_hires.'.$name, $coming)));
            }

            $this->clean($this->get(route('panel.gear_hires.edit', $out)));
            $this->clean($this->get(route('panel.gear_hires.bill', $settled)));
            $this->clean($this->get(route('panel.event_gears.index')));
            $this->clean($this->get(route('panel.event_gears.show', $this->table)));
            $this->clean($this->get(route('panel.event_gears.create')));

            foreach (['month', 'gear'] as $by) {
                $this->clean($this->get(route('panel.gear_hires.report', ['by' => $by, 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-03-01'])));
            }

            $booking = $this->booking(['event_on' => $locale === 'en' ? '2027-02-15' : '2027-02-16']);
            GearUses::plan($booking, [(string) $this->chair->id => ['qty' => 5]], false, null, $this->by);
            $this->clean($this->get(route('panel.event_bookings.show', $booking)))->assertSee($locale === 'en' ? 'Own things that go along' : 'নিজের কী কী জিনিস যাবে');
        }

        $this->get(route('panel.gear_hires.report', ['by' => 'gear', 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-03-01', 'export' => 'csv']))->assertOk();
        // The common pages of a paper on a deposit open too.
        foreach (DB::table('vouchers')->whereIn('voucher_type', ['gear_deposit', 'gear_deposit_back'])->pluck('id') as $id) {
            $this->get(route('panel.vouchers.show', $id))->assertOk();
        }
    }

    public function test_who_may_do_what_and_another_business(): void
    {
        $hire = $this->gone();
        Hires::comeBack($hire, [], true, '2026-12-28', null, $this->key(), $this->by);
        $show = route('panel.gear_hires.show', $hire);
        $this->only(['service.events.hire.view']);
        $this->clean($this->get($show))->assertDontSee(route('panel.gear_hires.bill', $hire))->assertDontSee(route('panel.gear_hires.pay', $hire));
        $this->get(route('panel.gear_hires.create'))->assertForbidden();
        $this->post(route('panel.gear_hires.store'), $this->sent())->assertForbidden();
        $this->post(route('panel.gear_hires.pay', $hire), ['form_key' => $this->key(), 'paid' => '10'])->assertForbidden();

        $this->only(['service.events.hire.view', 'service.events.hire.record']);
        $this->clean($this->get(route('panel.gear_hires.create', ['out' => '2026-12-29', 'back' => '2026-12-31'])))->assertDontSee('name="discount_value"', false);
        $this->get(route('panel.gear_hires.bill', $hire))->assertForbidden();
        $this->post(route('panel.gear_hires.bill.save', $hire), ['form_key' => $this->key()])->assertForbidden();
        $this->post(route('panel.gear_hires.unbill', $hire), ['form_key' => $this->key(), 'reason' => 'ভুল'])->assertForbidden();
        // Another price is refused, a discount he may not give is left out.
        $this->from('/')->post(route('panel.gear_hires.store'), $this->sent())->assertSessionHasErrors('lines.'.$this->pandal->id.'.rate');
        $this->post(route('panel.gear_hires.store'), $this->sent(['lines' => [(string) $this->chair->id => ['qty' => '10', 'rent_by' => 'day']]]))->assertSessionHasNoErrors();
        $new = GearHire::query()->where('state', GearHire::PROMISED)->sole();
        $this->assertSame([14000 + 50000, 0], [$new->total_paisa, $new->discount_paisa]);
        $this->post(route('panel.gear_hires.pay', $new), ['form_key' => $this->key(), 'paid' => '১০০'])->assertSessionHasNoErrors();
        $this->post(route('panel.gear_hires.cancel.save', $new), ['form_key' => $this->key(), 'reason' => 'লাগবে না'])->assertForbidden();
        $this->only(['service.events.booking.view']);
        $this->get(route('panel.gear_hires.index'))->assertForbidden();

        $this->freshAccess();
        $this->signInOwner('catering');
        DB::table('business_modules')->where('module', 'M68')->update(['enabled' => true]);
        $this->freshAccess();
        $this->get($show)->assertNotFound();
        $this->get(route('panel.gear_hires.party', (string) $this->hasan->id))->assertNotFound();
        $this->get(route('panel.event_gears.show', $this->chair))->assertNotFound();
        $this->post(route('panel.gear_hires.came', $hire), ['form_key' => $this->key(), 'rest' => '1'])->assertNotFound();
        $this->post(route('panel.event_gears.away', $this->chair))->assertNotFound();
    }

    /** A mobile stands with the customer only, not in the words of a step or of the log of things. */
    public function test_no_mobile_is_kept_in_words(): void
    {
        $hire = $this->gone();
        $said = __('event_bookings.errors.number_in_words');
        $this->post(route('panel.gear_hires.came', $hire), ['form_key' => $this->key(), 'rest' => '1', 'words' => 'ফোন ০১৭১১-৫৫৫৪৪৪'])->assertSessionHasErrors(['words' => $said]);
        $this->post(route('panel.gear_hires.cancel.save', $this->hire()), ['form_key' => $this->key(), 'reason' => '01711555444 বলেছেন'])->assertSessionHasErrors(['reason' => $said]);
        $this->post(route('panel.event_gears.count', $this->chair), ['form_key' => $this->key(), 'n' => '1', 'reason' => 'broken', 'day' => '2026-12-29', 'words' => '01711 555444'])->assertSessionHasErrors(['words' => $said]);
        $this->post(route('panel.event_gears.uses.plan', $this->booking()), ['gears' => [(string) $this->chair->id => ['qty' => '5', 'note' => '01711555444']]])->assertSessionHasErrors(['gears.'.$this->chair->id.'.note' => $said]);
        $this->assertSame([GearHire::OUT, 600], [$hire->fresh()->state, Gears::have($this->chair)]);
    }

    public function test_the_list_asks_as_often_for_many_as_for_few(): void
    {
        $count = function (string $tab): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.gear_hires.index', ['tab' => $tab]))->assertOk();

            return count(DB::getQueryLog());
        };
        $one = $this->gone(['amount' => '10', 'deposit' => '20', 'lines' => [(string) $this->chair->id => ['qty' => 5, 'rent_by' => 'day']]]);
        $count('out');
        $few = $count('out');

        foreach (range(1, 5) as $i) {
            $this->gone(['amount' => '10', 'deposit' => '20', 'lines' => [(string) $this->chair->id => ['qty' => 5, 'rent_by' => 'day']]]);
        }

        // One more is the menu's: it looks once whether there is a budget.
        $this->assertLessThanOrEqual($few + 1, $count('out'));
        $this->assertTrue($one->fresh()->state === GearHire::OUT);
    }
}
