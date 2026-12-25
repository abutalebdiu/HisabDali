<?php

namespace App\Modules\MessMoney\Tests;

use App\Models\Voucher;
use App\Modules\MessMoney\Models\MessCost;
use App\Modules\MessMoney\Support\MessBooks;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\Months;
use App\Modules\MessMoney\Support\Ways;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M54.03 to M54.06 The pages of the money of a mess. Added by hand (batch 33). */
class MoneyPagesTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    private function id(string $who): string
    {
        return (string) $this->mate[$who]->getKey();
    }

    public function test_bazar_from_the_money_of_the_mess_and_from_the_own_pocket_with_bangla_digits(): void
    {
        $this->get(route('panel.mess_costs.create'))->assertOk()->assertSee('বাজার লিখুন');
        $form = ['sum' => '১,২৩৪.৫০', 'head' => $this->messAccount('5130'), 'day' => '2026-12-24', 'from' => $this->messAccount('1010'), 'who' => $this->id('karim'), 'words' => 'চাল ৫ কেজি, মাছ', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.mess_costs.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_costs.index', ['month' => '2026-12']));
        // The same form again counts once.
        $this->post(route('panel.mess_costs.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([1234_50, 0], [$this->messBooks('5130'), MessBooks::balance($this->mess, $this->mate['karim'])]);
        $this->assertSame(1, MessCost::query()->count());
        $this->assertStringStartsWith('hw1:', (string) DB::table('vouchers')->where('voucher_type', 'expense')->value('notes'));

        $own = ['sum' => '500', 'from' => 'pocket', 'form_key' => (string) Str::uuid()] + $form;
        $this->post(route('panel.mess_costs.store'), ['who' => ''] + $own)->assertSessionHasErrors('who');
        $this->post(route('panel.mess_costs.store'), $own)->assertSessionHasNoErrors();
        $this->assertSame([1734_50, 500_00], [$this->messBooks('5130'), MessBooks::balance($this->mess, $this->mate['karim'])]);
        $this->get(route('panel.mess_costs.index'))->assertOk()->assertSee('করিম নিজের পকেট থেকে দিয়েছেন')->assertSee('চাল ৫ কেজি, মাছ')->assertSee('৳১,৭৩৪.৫০');
        // No sum, name or word in the change log.
        $log = DB::table('audit_logs')->where('business_id', $this->mess->getKey())->get()->toJson(JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('করিম', $log);
        $this->assertStringNotContainsString('মাছ', $log);
        $this->assertStringNotContainsString('123450', $log);

        // Put right: it was the money of the mess after all, and another sum.
        $voucher = Voucher::query()->where('voucher_type', 'mess_own_cost')->sole();
        $this->get(route('panel.mess_costs.edit', $voucher))->assertOk()->assertSee('৫০০');
        $this->put(route('panel.mess_costs.update', $voucher), ['sum' => '600', 'from' => $this->messAccount('1030'), 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasNoErrors();
        $this->assertSame([1834_50, 0], [$this->messBooks('5130'), MessBooks::balance($this->mess, $this->mate['karim'])]);
        $new = Voucher::query()->where('ref_voucher_id', $voucher->getKey())->sole();
        $this->assertSame($this->id('karim'), MessCost::query()->find($new->getKey())->member_id);
        $this->post(route('panel.mess_costs.undo', $new), ['why' => 'twice'])->assertSessionHasNoErrors();
        $this->assertSame(1234_50, $this->messBooks('5130'));
    }

    public function test_other_costs_refusals_and_a_receipt_only_for_this_mess(): void
    {
        Storage::fake(config('filesystems.default'));
        $form = ['sum' => '8000', 'head' => $this->messAccount('5100'), 'day' => '2026-12-05', 'from' => $this->messAccount('1010'), 'form_key' => (string) Str::uuid(), 'kind' => 'other'];
        $this->get(route('panel.mess_costs.create', ['kind' => 'other']))->assertOk()->assertSee('বুয়া ও পরিষ্কারের বেতন');
        $this->post(route('panel.mess_costs.store'), ['day' => '2026-12-25'] + $form)->assertSessionHasErrors('day');
        $this->post(route('panel.mess_costs.store'), ['head' => $this->messAccount('1010')] + $form)->assertSessionHasErrors('head');
        $this->post(route('panel.mess_costs.store'), ['from' => $this->messAccount('5130')] + $form)->assertSessionHasErrors('from');
        $this->post(route('panel.mess_costs.store'), ['sum' => '0'] + $form)->assertSessionHasErrors('sum');
        $late = $this->messMember('হাসান', '2026-12-20');
        $this->post(route('panel.mess_costs.store'), ['who' => (string) $late->getKey()] + $form)->assertSessionHasErrors('who');
        $this->post(route('panel.mess_costs.store'), ['photo' => UploadedFile::fake()->image('memo.jpg', 600, 800)] + $form)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->get(route('panel.mess_costs.photo', $voucher))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->asRafiq();
        $this->get(route('panel.mess_costs.photo', $voucher))->assertForbidden();
    }

    public function test_a_regular_bill_shows_until_it_is_paid(): void
    {
        $bill = \App\Modules\RecurringBills\Support\Bills::save($this->mess, null, ['name' => 'ওয়াইফাই বিল', 'bill_kind' => 'internet', 'expense_account_id' => $this->messAccount('5150'), 'frequency' => 'monthly', 'day_of_month' => 10, 'starts_on' => '2026-12-01',
            'amount_kind' => 'fixed', 'amount_paisa' => 1000_00, 'due_after_days' => 5, 'remind_before_days' => 2, 'auto_create' => 'draft', 'payment_account_id' => $this->messAccount('1010')], $this->messUserId);
        \App\Modules\RecurringBills\Support\BillScheduler::makeRuns($bill);
        $this->get(route('panel.mess_costs.index'))->assertOk()->assertSee('ওয়াইফাই বিল')->assertSee('এই মাসের যে বিল এখনো দেওয়া হয়নি');
        $run = \App\Modules\RecurringBills\Models\RecurringBillRun::query()->where('recurring_bill_id', $bill->getKey())->firstOrFail();
        \App\Modules\RecurringBills\Support\Bills::pay($run, ['paid_on' => '2026-12-11', 'amount_paisa' => 1000_00, 'payment_account_id' => $this->messAccount('1010')], $this->messUserId);
        $this->get(route('panel.mess_costs.index'))->assertOk()->assertDontSee('এই মাসের যে বিল এখনো দেওয়া হয়নি')->assertSee('ইন্টারনেট');
        $this->assertSame(1000_00, MonthBook::of($this->mess, '2026-12')['total']);
    }

    public function test_money_of_several_members_once_and_paying_back(): void
    {
        $this->get(route('panel.mess_money.give'))->assertOk()->assertSee('সোহেল');
        $form = ['sums' => [$this->id('rafiq') => '২০০০', $this->id('karim') => '1500.75', $this->id('sohel') => ''], 'account' => $this->messAccount('1030'), 'day' => '2026-12-03', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.mess_money.give.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.mess_money.index', ['month' => '2026-12']));
        $this->post(route('panel.mess_money.give.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([2000_00, 1500_75, 0], array_map(fn ($k) => MessBooks::balance($this->mess, $this->mate[$k]), ['rafiq', 'karim', 'sohel']));
        $this->assertSame(5000_00 + 3500_75, $this->messBooks('1030'));
        $this->post(route('panel.mess_money.give.store'), ['sums' => [$this->id('rafiq') => ''], 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('sums');
        $this->get(route('panel.mess_money.index'))->assertOk()->assertSee('৳২,০০০.০০')->assertSee('৳১,৫০০.৭৫');
        $given = Voucher::query()->where('voucher_type', 'mess_give')->where('party_id', $this->mate['karim']->party_id)->sole();
        $this->get(route('panel.mess_money.receipt', $given))->assertOk()->assertSee('টাকা পাওয়ার রসিদ')->assertSee('করিম')->assertDontSee('রফিক');

        $back = ['member' => $this->id('rafiq'), 'sum' => '2500', 'account' => $this->messAccount('1010'), 'day' => '2026-12-24', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.mess_money.back', ['member' => $this->id('rafiq')]))->assertOk()->assertSee('এখন পর্যন্ত পাবেন ৳২,০০০.০০');
        $this->post(route('panel.mess_money.back.store'), $back)->assertSessionHasErrors('over');
        $this->post(route('panel.mess_money.back.store'), ['over' => '1'] + $back)->assertSessionHasNoErrors();
        $this->assertSame(-500_00, MessBooks::balance($this->mess, $this->mate['rafiq']));
        $paid = Voucher::query()->where('voucher_type', 'mess_back')->sole();
        $this->get(route('panel.mess_money.edit', $paid))->assertOk();
        $this->put(route('panel.mess_money.update', $paid), ['sum' => '1000', 'form_key' => (string) Str::uuid()] + $back)->assertSessionHasNoErrors();
        $this->assertSame(1000_00, MessBooks::balance($this->mess, $this->mate['rafiq']));
        $this->post(route('panel.mess_money.undo', Voucher::query()->where('voucher_type', 'mess_back')->where('status', 'posted')->sole()), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertSame(2000_00, MessBooks::balance($this->mess, $this->mate['rafiq']));
    }

    public function test_the_rate_page_and_closing_and_opening_by_the_pages(): void
    {
        $this->eaten('2026-11-01', '2026-11-30', ['rafiq' => 100, 'karim' => 200]);
        $this->spend('5130', 4500_00, '2026-11-05');
        $this->give(['rafiq' => 2000_00], '2026-11-02');
        $this->get(route('panel.mess_rate.index', ['month' => '2026-11']))->assertOk()->assertSee('৳৫০.০০')->assertSee('এখন পর্যন্ত মিল রেট')->assertSee('৳৫০০.০০ পাবেন')->assertSee('৳৩,০০০.০০ দিতে হবে');
        $this->get(route('panel.mess_months.index'))->assertOk()->assertSee('নভেম্বর ২০২৬');
        $page = $this->get(route('panel.mess_months.show', '2026-11'))->assertOk()->assertSee('হ্যাঁ, মাস শেষ করুন');
        preg_match('/name="seen" value="([0-9a-f]{64})"/', $page->getContent(), $m);
        $this->post(route('panel.mess_months.close', '2026-11'), ['seen' => str_repeat('0', 64)])->assertSessionHasErrors('form');
        $this->post(route('panel.mess_months.close', '2026-11'), ['seen' => $m[1]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get(route('panel.mess_months.show', '2026-11'))->assertOk()->assertSee('ফেরত দিন')->assertSee('জমা নিন')->assertSee('মাসটি আবার খুলুন');
        $this->get(route('panel.mess_months.print', '2026-11'))->assertOk()->assertSee('নভেম্বর ২০২৬ মাসের হিসাব')->assertSee('৯০ মিল');
        $this->get(route('panel.mess_months.export', '2026-11'))->assertOk();
        $this->get(route('panel.mess_costs.print', ['month' => '2026-11']))->assertOk();
        $this->get(route('panel.mess_costs.export', ['month' => '2026-11']))->assertOk();
        $this->get(route('panel.mess_months.member', ['2026-11', $this->id('rafiq')]))->assertOk()->assertSee('মিল ৩০, রেট ৳৫০.০০')->assertDontSee('করিম');
        $this->get(route('panel.mess_months.member', ['2026-11', $this->id('rafiq'), 'print' => 1]))->assertOk()->assertDontSee('করিম');
        $this->post(route('panel.mess_costs.store'), ['sum' => '5', 'head' => $this->messAccount('5130'), 'day' => '2026-11-10', 'from' => $this->messAccount('1010'), 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('day');
        $this->post(route('panel.mess_months.open', '2026-11'), [])->assertSessionHasErrors('why');
        $this->post(route('panel.mess_months.open', '2026-11'), ['why' => 'cost'])->assertSessionHasNoErrors();
        $this->assertFalse(Months::isClosed($this->mess, '2026-11'));
        $this->get(route('panel.mess_months.show', '2027-01'))->assertNotFound();
    }

    public function test_ways_are_kept_and_untouched_ones_stay_usual(): void
    {
        $this->get(route('panel.mess_ways.edit'))->assertOk()->assertSee('বাজার')->assertSee('মিল হিসেবে');
        [$net, $bazar] = [$this->messAccount('5150'), $this->messAccount('5130')];
        $this->put(route('panel.mess_ways.update'), ['ways' => [$bazar => ['way' => 'meal'], $net => ['way' => 'equal', 'by_days' => '1', 'out' => [$this->id('tuhin'), (string) Str::uuid()]]], 'sms_close' => '1'])->assertSessionHasNoErrors();
        $this->mess->refresh();
        $this->assertSame(['way' => 'equal', 'by_days' => true, 'out' => [$this->id('tuhin')], 'said' => true], Ways::of($this->mess, $net, '5150'));
        $this->assertFalse(Ways::of($this->mess, $bazar, '5130')['said']);
        $this->put(route('panel.mess_ways.update'), ['ways' => [$this->messAccount('1010') => ['way' => 'meal']]])->assertSessionHasErrors('form');
        $this->put(route('panel.mess_ways.update'), ['ways' => [$net => ['way' => 'luck']]])->assertSessionHasErrors('ways.'.$net.'.way');
    }

    public function test_a_day_that_is_none_does_not_break_the_form(): void
    {
        foreach (['2026-02-31', '2026-13-01', ['x']] as $day) {
            $this->from('/panel/mess_costs/create')->post('/panel/mess_costs', ['day' => $day, 'sum' => '5'])->assertRedirect('/panel/mess_costs/create')->assertSessionHasErrors('day');
            $this->get('/panel/mess_costs/create')->assertOk();
        }
    }

    public function test_a_member_sees_the_own_account_alone(): void
    {
        $this->eaten('2026-12-01', '2026-12-10', ['rafiq' => 100, 'karim' => 100]);
        $this->spend('5130', 777_00, '2026-12-05', 'karim', true, 'ইলিশ মাছ');
        $this->give(['rafiq' => 1111_00, 'karim' => 2222_00], '2026-12-02');
        $given = Voucher::query()->where('voucher_type', 'mess_give')->first();
        $this->asRafiq();
        $this->get(route('panel.mess_money.mine'))->assertOk()->assertSee('৳১,১১১.০০')->assertSee('৳৩৮৮.৫০')->assertSee('৳৭৭৭.০০')->assertDontSee('করিম')->assertDontSee('২,২২২')->assertDontSee('ইলিশ');
        $this->get(route('panel.mess_money.mine', ['member' => $this->id('karim'), 'month' => '2026-12']))->assertOk()->assertDontSee('২,২২২');

        foreach (['panel.mess_costs.index', 'panel.mess_money.index', 'panel.mess_rate.index', 'panel.mess_months.index', 'panel.mess_ways.edit', 'panel.mess_costs.export', 'panel.mess_money.give', 'panel.mess_money.back', 'panel.mess_costs.create'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        $this->get(route('panel.mess_months.member', ['2026-12', $this->id('rafiq')]))->assertForbidden();
        $this->get(route('panel.mess_money.receipt', $given))->assertForbidden();
        $this->post(route('panel.mess_months.close', '2026-12'), ['seen' => str_repeat('0', 64)])->assertForbidden();
        $html = view('mess_money::partials.my_account', ['member' => $this->mate['rafiq']])->render();
        $this->assertStringContainsString('৳৩৮৮.৫০', $html);
        $this->assertStringNotContainsString('করিম', $html);
        $this->assertStringContainsString(route('panel.mess_money.mine', ['month' => '2026-12']), $html);
        // On the page of the manager the links lead to the account of that member, not to the manager's own.
        $this->messAs($this->messOwner);
        $html = view('mess_money::partials.my_account', ['member' => $this->mate['rafiq']])->render();
        $this->assertStringContainsString(route('panel.mess_months.member', ['2026-12', $this->mate['rafiq']]), $html);
        $this->assertStringNotContainsString('mess_money/mine', $html);
    }

    public function test_the_manager_runs_it_and_another_mess_is_not_reached(): void
    {
        $manager = \App\Models\Membership::query()->where('user_id', $this->rafiqUser->getKey())->sole();
        $manager->forceFill(['role_id' => \App\Modules\Mess\Support\MessRoles::role($this->mess, \App\Modules\Mess\Support\MessRoles::MANAGER)->getKey()])->save();
        $this->asRafiq();

        foreach (['panel.mess_costs.index', 'panel.mess_money.index', 'panel.mess_rate.index', 'panel.mess_months.index', 'panel.mess_ways.edit', 'panel.mess_money.give', 'panel.mess_money.back', 'panel.mess_costs.create', 'panel.mess_money.mine'] as $name) {
            $this->get(route($name))->assertOk();
        }

        $voucher = $this->spend('5130', 100_00, '2026-12-05');
        ['user' => $other] = $this->signInOwner('mess');
        $this->get(route('panel.mess_costs.edit', $voucher))->assertNotFound();
        $this->post(route('panel.mess_costs.undo', $voucher), ['why' => 'wrong'])->assertNotFound();
        $this->get(route('panel.mess_months.member', ['2026-12', $this->id('karim')]))->assertNotFound();
        $this->post(route('panel.mess_money.give.store'), ['sums' => [$this->id('karim') => '5'], 'account' => $this->messAccount('1010'), 'day' => '2026-12-03', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('member');
    }

    public function test_every_page_in_english_without_missing_words(): void
    {
        $this->eaten('2026-11-01', '2026-11-02', ['rafiq' => 100, 'karim' => 100]);
        $this->spend('5130', 100_00, '2026-11-05', 'karim', true);
        $this->spend('5100', 100_00, '2026-11-05');
        $given = $this->give(['rafiq' => 50_00], '2026-12-02')[0];
        $cost = $this->spend('5130', 100_00, '2026-12-05', 'karim');
        $this->withSession(['locale' => 'en']);
        $pages = fn () => [route('panel.mess_costs.index'), route('panel.mess_costs.create'), route('panel.mess_costs.create', ['kind' => 'other']), route('panel.mess_costs.edit', $cost), route('panel.mess_money.index'), route('panel.mess_money.give'), route('panel.mess_money.back', ['member' => $this->id('rafiq')]), route('panel.mess_money.edit', $given),
            route('panel.mess_money.receipt', $given), route('panel.mess_money.mine'), route('panel.mess_rate.index'), route('panel.mess_rate.index', ['month' => '2026-11']), route('panel.mess_months.index'), route('panel.mess_months.show', '2026-11'), route('panel.mess_months.show', '2026-12'), route('panel.mess_months.print', '2026-11'),
            route('panel.mess_months.member', ['2026-11', $this->id('rafiq')]), route('panel.mess_months.member', ['2026-11', $this->id('rafiq'), 'print' => 1]), route('panel.mess_ways.edit')];

        foreach ([false, true] as $closed) {
            $closed && $this->close('2026-11');

            foreach ([...$pages(), ...($closed ? [route('panel.mess_months.sms', '2026-11')] : [])] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(mess_money|mess|ui)\.[a-z_]+(\.[a-z_]+)*\b(?!\/)/', strip_tags($html), $url);
                $this->assertStringNotContainsString('01711000', $html, $url);
                $this->assertDoesNotMatchRegularExpression('/@(if|end|else|foreach|include|allowed|php)/', $html, $url);
            }
        }
    }
}
