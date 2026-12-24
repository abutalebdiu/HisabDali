<?php

namespace App\Modules\MosquePay\Tests;

use App\Models\AuditLog;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.03 What a month comes to, what is owed and given, always as the ledger says. Added by hand (batch 30). */
class PayMoneyTest extends TestCase
{
    use PaySetup;
    use RefreshDatabase;

    public function test_a_month_is_written_once_and_paid_in_parts(): void
    {
        [$imam, $khadem] = [(string) $this->imam->getKey(), (string) $this->khadem->getKey()];
        $key = (string) Str::uuid();
        $done = $this->wrote('2026-11', [$this->imam, $this->khadem], [$imam => ['add' => 3000_00, 'add_words' => 'ঈদ বোনাস'], $khadem => ['less' => 500_00, 'less_words' => 'ছুটি']], ['key' => $key]);
        $this->assertSame([15000_00, 5500_00], [$done->firstWhere('staff_id', $imam)->total_paisa, $done->firstWhere('staff_id', $khadem)->total_paisa]);
        $this->assertSame([20500_00, -20500_00, -15000_00], [$this->books('5140'), $this->books('2020'), $this->books('2020', (string) $this->imam->party_id)]);
        $this->assertSame(20500_00, MosquePay::owed($this->mosque));
        // The same form again does nothing; another form is refused.
        $this->assertCount(2, $this->wrote('2026-11', [$this->imam, $this->khadem], [], ['key' => $key]));
        $this->refused('written', fn () => $this->wrote('2026-11', [$this->imam]));
        $this->assertSame(2, MosqueWage::query()->count());

        $form = (string) Str::uuid();
        $run = $this->gave([$imam => 10000, $khadem => 5500], ['key' => $form]);
        $this->assertTrue($run->is($this->gave([$imam => 10000], ['key' => $form])));
        $this->assertSame([5000_00, 34500_00], [MosquePay::owed($this->mosque), $this->books('1010')]);
        $this->refused('more_than_owed', fn () => $this->gave([$imam => 5001]));
        $this->refused('nobody_paid', fn () => $this->gave([$imam => 0]));
        // Two at once are all or nobody.
        $this->refused('more_than_owed', fn () => $this->gave([$imam => 5000, $khadem => 1]));
        $this->assertSame(5000_00, MosquePay::owed($this->mosque));

        // A month that was paid goes back only after its money.
        $wage = $done->firstWhere('staff_id', $khadem);
        $this->refused('mosque_paid_first', fn () => Wages::undo($wage, 'ভুল মাস লেখা হয়েছে', $this->mosqueUserId));
        $this->assertSame(2, Pays::undoAll($run, 'ভুল তারিখ লেখা হয়েছে', $this->mosqueUserId));
        $this->assertSame([20500_00, 50000_00], [MosquePay::owed($this->mosque), $this->books('1010')]);
        Wages::undo($wage, 'ভুল মাস লেখা হয়েছে', $this->mosqueUserId);
        $this->refused('undone', fn () => Wages::undo($wage, 'ভুল মাস লেখা হয়েছে', $this->mosqueUserId));
        $this->assertSame(6000_00, $this->wrote('2026-11', [$this->khadem])->first()->total_paisa);
        $this->assertSame(0, $this->books('1010') - 50000_00);
    }

    public function test_the_voucher_taken_back_from_its_own_page_frees_the_month(): void
    {
        $wage = $this->wrote('2026-11', [$this->imam])->first();
        Vouchers::reverse($wage->voucher, 'ভুল হয়েছে', $this->mosqueUserId);
        $this->assertFalse($wage->refresh()->stands());
        $this->assertSame([0, 0, 0], [MosquePay::owed($this->mosque), $this->books('5140'), $this->books('2020')]);
        $this->assertSame(12000_00, $this->wrote('2026-11', [$this->imam])->first()->total_paisa);
    }

    public function test_part_of_a_month_goes_by_days(): void
    {
        $new = $this->somebody('মোঃ ইউসুফ', 'muazzin', 9000, ['from' => '2026-11-16', 'rate_from' => '2026-11-16']);
        $this->assertSame(['days' => 15, 'of' => 30, 'pay' => 4500_00], Wages::reckon($new->load('rates'), '2026-11'));
        $this->assertSame(['days' => 0, 'of' => 31, 'pay' => null], Wages::reckon($new, '2026-10'));
        Staff::leave($new, '2026-12-10');
        // 9000 × 10 ÷ 31 = 2903.23, to the nearest taka.
        $this->assertSame(2903_00, Wages::reckon($new->refresh()->load('rates'), '2026-12')['pay']);
        $this->assertCount(2, Wages::sheet($this->mosque, '2026-10'));

        // Other pay in the middle of a month: 10 days of 12000 and 20 of 15000.
        Staff::rate($this->imam, '2026-11-11', 15000_00, $this->mosqueUserId);
        $this->assertSame(14000_00, Wages::reckon($this->imam->load('rates'), '2026-11')['pay']);
        $this->assertSame(12000_00, Wages::reckon($this->imam, '2026-10')['pay']);
        $this->assertSame(15000_00, Wages::reckon($this->imam, '2026-12')['pay']);

        // The last day cannot go before a month that was written.
        $this->wrote('2026-11', [$this->khadem]);
        $this->refused('wage_after', fn () => Staff::leave($this->khadem, '2026-11-20'));
        Staff::leave($this->khadem, '2026-11-30');
        $this->refused('until_before', fn () => Staff::back($this->khadem, '2026-11-30'));
        Staff::back($this->khadem, '2026-12-17');
        $this->assertSame(['days' => 15, 'of' => 31, 'pay' => 2903_00], Wages::reckon($this->khadem->refresh()->load('rates'), '2026-12'));
        $this->assertSame(30, Wages::reckon($this->khadem, '2026-11')['days']);
    }

    public function test_what_a_month_refuses(): void
    {
        $imam = (string) $this->imam->getKey();
        $this->refused('month_ahead', fn () => $this->wrote('2027-01', [$this->imam], [], ['day' => '2026-12-23']));
        $this->refused('month_old', fn () => $this->wrote('2024-01', [$this->imam]));
        $this->refused('day_month', fn () => $this->wrote('2026-11', [$this->imam], [], ['day' => '2026-10-31']));
        $this->refused('nobody', fn () => $this->wrote('2026-11', []));
        $this->refused('changed', fn () => Wages::write($this->mosque, '2026-11', [$imam => ['seen' => 1]], ['day' => '2026-11-30', 'key' => (string) Str::uuid()], $this->mosqueUserId));
        $this->refused('words_missing', fn () => $this->wrote('2026-11', [$this->imam], [$imam => ['add' => 100]]));
        $this->refused('less_too_much', fn () => $this->wrote('2026-11', [$this->imam], [$imam => ['less' => 12000_00, 'less_words' => 'ছুটি']]));
        $none = $this->somebody('মোঃ কাউসার', 'other', 0, ['post_words' => 'মক্তবের হুজুর']);
        $this->refused('rate_missing', fn () => $this->wrote('2026-11', [$none]));
        $this->refused('post_words', fn () => $this->somebody('আরেকজন', 'other', 10));
        $this->refused('already_here', fn () => $this->somebody(' মাওলানা  আব্দুল হক', 'imam', 10));
        $this->assertSame(0, MosqueWage::query()->count());

        // Another mosque's people are nobody here.
        $other = $this->signInOwner('mosque')['business'];
        $this->refused('person', fn () => Pays::pay($other, [$imam => 100], ['account_id' => $this->cash, 'day' => '2026-12-22', 'key' => (string) Str::uuid()], $this->mosqueUserId));
        $this->refused('person', fn () => Wages::write($other, '2026-11', [$imam => ['seen' => 1]], ['day' => '2026-11-30', 'key' => (string) Str::uuid()], $this->mosqueUserId));
    }

    public function test_somebody_new_has_no_role_and_a_known_mobile_asks(): void
    {
        $this->assertSame([], $this->imam->party->roleKeys());
        $known = $this->person('নুরুল হক', '+8801711000777');
        $this->refused('mobile_taken', fn () => $this->somebody('মোঃ নুরুল', 'muazzin', 8000, ['mobile' => '+8801711000777']));
        $staff = Staff::add($this->mosque, ['name' => 'মোঃ নুরুল', 'mobile' => '+8801711000777', 'post' => 'muazzin', 'from' => '2026-12-01'], $this->mosqueUserId, true);
        $this->assertSame((string) $known->getKey(), (string) $staff->party_id);
        $this->assertSame(['customer'], $known->refresh()->roleKeys());
        // The page of M10 changes somebody without a role and leaves it so.
        $party = $this->imam->party;
        $this->get(route('panel.parties.show', $party))->assertOk()->assertSee('মাওলানা আব্দুল হক');
        $this->put(route('panel.parties.update', $party), ['name' => 'মাওলানা মোঃ আব্দুল হক'])->assertSessionHasNoErrors();
        $this->assertSame(['মাওলানা মোঃ আব্দুল হক', []], [$party->refresh()->name, $party->roleKeys()]);
        $this->put(route('panel.parties.update', $known), ['name' => 'নুরুল হক'])->assertSessionHasErrors('roles');
    }

    public function test_money_out_of_a_fund_and_zakat_only_with_a_yes(): void
    {
        $fund = fn (string $name, string $kind) => tap(new Fund, fn (Fund $f) => $f->forceFill(['business_id' => $this->mosque->getKey(), 'name' => $name, 'kind' => $kind])->save());
        [$zakat, $build] = [$fund('যাকাত', Fund::ZAKAT), $fund('নির্মাণ', Fund::BUILDING)];
        \App\Modules\Ledger\Support\Posting::post($this->mosque, '2026-12-01', [['account' => '1010', 'debit' => 4000_00], ['account' => '3010', 'credit' => 4000_00]], ['type' => 'test', 'id' => (string) Str::uuid()], dimensions: ['fund_id' => (string) $zakat->getKey()], memo: 'zakat');
        $imam = (string) $this->imam->getKey();
        $this->wrote('2026-11', [$this->imam]);
        $this->refused('zakat_yes', fn () => $this->gave([$imam => 1000], ['fund_id' => (string) $zakat->getKey()]));
        $this->refused('fund_short', fn () => $this->gave([$imam => 1000], ['fund_id' => (string) $build->getKey()]));
        $this->refused('fund_short', fn () => $this->gave([$imam => 4001], ['fund_id' => (string) $zakat->getKey(), 'zakat_yes' => true]));
        $this->refused('fund', fn () => $this->gave([$imam => 1], ['fund_id' => (string) Str::uuid()]));
        $this->gave([$imam => 1000], ['fund_id' => (string) $zakat->getKey(), 'zakat_yes' => true]);
        $this->gave([$imam => 500]);
        $id = (string) $this->mosque->getKey();
        $this->assertSame([3000_00, 49500_00], [Funds::money($id, (string) $zakat->getKey()), Funds::money($id, null)]);
    }

    public function test_while_hr_is_on_only_what_is_owed_is_given(): void
    {
        $this->wrote('2026-11', [$this->imam]);
        $this->assertTrue(MosquePay::own($this->mosque));
        $this->hr(true);
        $this->assertFalse(MosquePay::own($this->mosque));
        $this->refused('hr_on', fn () => $this->wrote('2026-12', [$this->imam]));
        $this->refused('hr_on', fn () => $this->somebody('মোঃ নতুন', 'muazzin', 100));
        $this->refused('hr_on', fn () => Staff::rate($this->imam, '2026-12-01', 100, $this->mosqueUserId));
        $this->refused('hr_on', fn () => Staff::leave($this->imam, '2026-12-01'));
        $this->gave([(string) $this->imam->getKey() => 12000]);
        $this->assertSame(0, MosquePay::owed($this->mosque));
    }

    public function test_no_sum_in_the_change_log(): void
    {
        $this->wrote('2026-11', [$this->imam], [(string) $this->imam->getKey() => ['add' => 777_00, 'add_words' => 'বাড়তি']]);
        $this->gave([(string) $this->imam->getKey() => 12777]);
        $all = DB::table((new AuditLog)->getTable())->get()->map(fn ($r) => json_encode($r, JSON_UNESCAPED_UNICODE))->implode("\n");
        $this->assertStringContainsString('community.mosque.pay.paid', $all);

        foreach (['1277700', '12777', '12,777', '১২,৭৭৭', '77700', '1200000', '12,000', '১২,০০০'] as $sum) {
            $this->assertStringNotContainsString($sum, $all);
        }
    }
}
