<?php

namespace App\Modules\HomeMoney\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\Places;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M52.05 Cash, banks and wallets of a home. Begun from the test of "php
 * artisan hisab:crud home_accounts" (required fields, a locked kind, add and
 * change), then written anew by hand (batch 32), because the rows are
 * accounts of the ledger.
 */
class HomeAccountTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
    }

    private function account(string $code): Account
    {
        return Account::query()->findOrFail($this->homeAccount($code));
    }

    private function moving(array $more = []): array
    {
        return $more + ['from' => $this->homeAccount('1020'), 'to' => $this->homeAccount('1010'), 'amount' => '5000', 'day' => '2026-12-24', 'form_key' => (string) Str::uuid()];
    }

    public function test_the_list_adds_up_and_a_new_wallet_comes_with_what_is_in_it(): void
    {
        $this->get(route('panel.home_accounts.index'))->assertOk()->assertSee('৳৬০,০০০.০০')->assertSee('বিকাশ');
        foreach (['kind', 'name'] as $field) {
            $this->post(route('panel.home_accounts.store'), array_diff_key(['kind' => 'bank', 'name' => 'x y'], [$field => 1]))->assertSessionHasErrors($field);
        }
        $this->post(route('panel.home_accounts.store'), ['kind' => 'mobile_wallet', 'name' => 'বিকাশ'])->assertSessionHasErrors('name');
        $this->post(route('panel.home_accounts.store'), ['kind' => 'mobile_wallet', 'name' => 'Rocket', 'number' => '১২'])->assertSessionHasErrors('number');
        $this->post(route('panel.home_accounts.store'), ['kind' => 'mobile_wallet', 'name' => 'Rocket', 'number' => '০১৭১১০০০৯০১৫', 'amount' => '১,২৫০', 'day' => '2026-12-24'])->assertSessionHasNoErrors()->assertRedirect(route('panel.home_accounts.index'));

        $rocket = Account::query()->where('name_bn', 'Rocket')->sole();
        $this->assertSame(['mobile_wallet', '9015', 1250_00], [$rocket->subtype, $rocket->account_ref_last4, $rocket->balance()]);
        $this->assertStringNotContainsString('9015', (string) $rocket->account_ref_enc);
        $this->assertSame(61250_00, array_sum(array_column(HomeBook::accounts($this->home), 'balance')));
        // What was there already is no income.
        $this->assertSame(['in' => 0, 'out' => 0], HomeBook::month($this->home, '2026-12'));
        $html = $this->get(route('panel.home_accounts.show', $rocket))->assertOk()->assertSee('••••৯০১৫')->getContent();
        $this->assertStringNotContainsString('01711000901', $html);

        $this->put(route('panel.home_accounts.update', $rocket), ['kind' => 'bank', 'name' => 'রকেট', 'number' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['রকেট', 'mobile_wallet', '9015'], [$rocket->refresh()->name_bn, $rocket->subtype, $rocket->account_ref_last4]);
        $this->put(route('panel.home_accounts.update', $rocket), ['name' => 'রকেট', 'number' => '', 'change_number' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($rocket->refresh()->account_ref_last4);
    }

    public function test_a_form_pressed_twice_makes_one_place_with_its_sum_once(): void
    {
        // Both presses passed the check of the form before the first was written.
        $add = fn () => \App\Modules\HomeMoney\Support\Places::add($this->home, 'mobile_wallet', 'Rocket', null, 1250_00, '2026-12-24', $this->homeUserId);
        $add();

        try {
            $add();
            $this->fail('Made twice.');
        } catch (\App\Modules\HomeMoney\Support\HomeMoneyException $e) {
            $this->assertSame('name', $e->field);
        }

        $this->assertSame(61250_00, array_sum(array_column(HomeBook::accounts($this->home), 'balance')));
    }

    public function test_the_start_is_written_once_for_each_place_even_with_entries_before_it(): void
    {
        $this->homeEntry('expense', '5130', 300_00, '2026-12-24', '1030');
        $bkash = $this->homeAccount('1030');
        $url = route('panel.home_accounts.start.save');
        $this->post($url, ['day' => '2026-12-24', 'sums' => [$bkash => '']])->assertSessionHasErrors('sums');
        $this->post($url, ['day' => '2026-12-25', 'sums' => [$bkash => '5']])->assertSessionHasErrors('day');
        $this->post($url, ['day' => '2026-12-24', 'sums' => [$bkash => '২,০০০', $this->homeAccount('1031') => '']])->assertSessionHasNoErrors();
        $this->assertSame(2000_00, $this->account('1030')->balance());
        $this->post($url, ['day' => '2026-12-24', 'sums' => [$bkash => '900']])->assertSessionHasErrors('sums');
        $this->assertSame(2000_00, $this->account('1030')->balance());
        $this->post($url, ['day' => '2026-12-24', 'sums' => [$this->homeAccount('5130') => '900']])->assertSessionHasErrors('sums');
        $this->get(route('panel.home_accounts.start'))->assertOk()->assertDontSee('sums['.$bkash.']', false);
    }

    public function test_money_is_moved_with_the_charge_that_was_typed_and_only_once(): void
    {
        $this->homeEntry('income', '4040', 3000_00, '2026-12-20', '1030');
        $this->get(route('panel.home_accounts.move', ['way' => 'cash_out']))->assertOk()->assertSee('মেসেজে বা কাগজে যা দেখেছেন')
            ->assertSee('<option value="'.$this->homeAccount('1030').'" selected', false)->assertSee('<option value="'.$this->homeAccount('1010').'" selected', false);
        $form = $this->moving(['from' => $this->homeAccount('1030'), 'amount' => '১,০০০', 'charge' => '১৮.৫০']);
        $to = $this->post(route('panel.home_accounts.move.save'), $form)->assertSessionHasNoErrors()->headers->get('Location');
        $this->post(route('panel.home_accounts.move.save'), $form)->assertRedirect($to);
        $this->assertSame([11000_00, 1981_50, 18_50], [$this->homeBooks('1010'), $this->homeBooks('1030'), $this->homeBooks('5220')]);
        // Moving is neither income nor cost; the charge is a cost.
        $this->assertSame(['in' => 3000_00, 'out' => 18_50], HomeBook::month($this->home, '2026-12'));
        $this->get($to)->assertOk()->assertSee('টাকা সরানো')->assertSee('বিকাশ থেকে নগদ টাকা')->assertSee('৳১৮.৫০');
        $this->get(route('panel.home_money.expenses'))->assertOk()->assertSee('এ ছাড়া অন্য পাতা থেকে লেখা ৳১৮.৫০');

        $this->post(route('panel.home_accounts.move.save'), $this->moving(['to' => $this->homeAccount('1020')]))->assertSessionHasErrors('to');
        $this->post(route('panel.home_accounts.move.save'), $this->moving(['to' => $this->homeAccount('5130')]))->assertSessionHasErrors('to');
        $this->post(route('panel.home_accounts.move.save'), $this->moving(['amount' => '']))->assertSessionHasErrors('amount');

        $this->post(route('panel.home_money.undo', Voucher::query()->ofType('account_transfer')->sole()), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertSame([10000_00, 3000_00, 0], [$this->homeBooks('1010'), $this->homeBooks('1030'), $this->homeBooks('5220')]);
    }

    public function test_checking_shows_the_difference_first_and_writes_it_only_on_wish(): void
    {
        $bank = $this->account('1020');
        $url = route('panel.home_accounts.check.save', $bank);
        $this->followingRedirects()->post($url, ['actual' => '৪৯,৬৫৫'])->assertOk()->assertSee('৳৩৪৫.০০ কম আছে')->assertSee('এভাবেই মিলিয়ে দিন');
        $this->assertSame(0, Voucher::query()->count());
        $this->followingRedirects()->post($url, ['actual' => '50000'])->assertSee('হিসাব মিলে গেছে');

        // Something was written in between: nothing is settled on an old sum.
        $this->homeEntry('expense', '5130', 45_00, '2026-12-24', '1020');
        $this->followingRedirects()->post($url, ['actual' => '49655', 'write' => '1', 'seen' => '5000000', 'heading' => $this->homeAccount('5220')])->assertSee('নতুন কিছু লেখা হয়েছে')->assertSee('৳৩০০.০০ কম আছে');
        $this->post($url, ['actual' => '49655', 'write' => '1', 'seen' => '4995500', 'heading' => $this->homeAccount('4030')])->assertSessionHasErrors('heading');
        $this->post($url, ['actual' => '49655', 'write' => '1', 'seen' => '4995500', 'heading' => $this->homeAccount('5220')])->assertSessionHasNoErrors();
        $this->assertSame([49655_00, 300_00], [$bank->refresh()->balance(), $this->homeBooks('5220')]);

        // More than written: an income under the usual heading.
        $this->post($url, ['actual' => '49700', 'write' => '1', 'seen' => '4965500'])->assertSessionHasNoErrors();
        $this->assertSame([49700_00, -45_00], [$bank->refresh()->balance(), $this->homeBooks('4090')]);
    }

    public function test_cash_is_settled_as_a_count_of_cash(): void
    {
        $this->post(route('panel.home_accounts.check.save', $this->account('1010')), ['actual' => '৯,৯৮০', 'write' => '1', 'seen' => '1000000'])->assertSessionHasNoErrors();
        $this->assertSame([9980_00, 20_00, 1], [$this->homeBooks('1010'), $this->homeBooks('5920'), DB::table('cash_counts')->where('status', 'posted')->count()]);
        $this->get(route('panel.home_money.index'))->assertOk()->assertSee('৳২০.০০');
    }

    public function test_an_empty_place_is_put_away_and_comes_back(): void
    {
        $this->post(route('panel.home_accounts.put_away', $this->homeAccount('1020')))->assertSessionHas('error');
        $this->post(route('panel.home_accounts.put_away', $this->homeAccount('1010')))->assertSessionHas('error');
        $nagad = $this->account('1031');
        $this->post(route('panel.home_accounts.put_away', $nagad))->assertSessionHasNoErrors()->assertRedirect(route('panel.home_accounts.index'));
        $this->assertFalse($nagad->refresh()->isActive());
        $this->get(route('panel.home_accounts.index'))->assertSee('সরিয়ে রাখা জায়গা');
        $this->get(route('panel.home_accounts.show', $nagad))->assertOk()->assertSee('আবার চালু করুন');
        $this->assertStringNotContainsString((string) $nagad->id, (string) $this->get(route('panel.home_money.create'))->getContent());

        Places::add($this->home, 'mobile_wallet', (string) $nagad->name_bn, null, null, null, $this->homeUserId);
        $this->post(route('panel.home_accounts.bring_back', $nagad))->assertSessionHasErrors('name');
        $this->put(route('panel.home_accounts.update', Account::query()->where('name_bn', $nagad->name_bn)->where('status', 'active')->sole()), ['name' => 'আরেকটা'])->assertSessionHasNoErrors();
        $this->post(route('panel.home_accounts.bring_back', $nagad))->assertSessionHasNoErrors();
        $this->assertTrue($nagad->refresh()->isActive());
    }

    public function test_an_account_by_month_runs_on_and_goes_on_paper(): void
    {
        $this->homeEntry('expense', '5130', 400_00, '2026-11-10');
        $this->homeEntry('expense', '5130', 500_00, '2026-12-05', '1010', 'মাছ');
        $this->homeEntry('income', '4040', 700_00, '2026-12-06');
        $gone = $this->homeEntry('expense', '5170', 50_00, '2026-12-07');
        $this->post(route('panel.home_money.undo', $gone), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $cash = $this->account('1010');
        $this->get(route('panel.home_accounts.show', $cash))->assertOk()->assertSee('৳৯,৬০০.০০')->assertSee('৳৯,১০০.০০')->assertSee('৳৯,৮০০.০০')->assertSee('মাছ')->assertDontSee('৳৫০.০০');
        $this->get(route('panel.home_accounts.show', [$cash, 'month' => '2026-11']))->assertOk()->assertSee('শুরুতে যা ছিল')->assertSee('৳৯,৬০০.০০');
        $this->get(route('panel.home_accounts.show', [$cash, 'export' => 'pdf']))->assertOk()->assertSee('মাছ')->assertSee('৳৯,৮০০.০০');
        $this->get(route('panel.home_accounts.show', [$cash, 'export' => 'xlsx']))->assertOk();
    }

    public function test_the_places_of_others_and_other_accounts_are_not_found(): void
    {
        $this->get(route('panel.home_accounts.show', $this->homeAccount('5130')))->assertNotFound();
        $mine = $this->account('1020');
        $this->signInOwner('personal');
        foreach (['show', 'edit', 'check'] as $page) {
            $this->get(route('panel.home_accounts.'.$page, $mine))->assertNotFound();
        }
        $this->post(route('panel.home_accounts.put_away', $mine))->assertNotFound();
        $this->post(route('panel.home_accounts.move.save'), $this->moving())->assertSessionHasErrors(['from', 'to']);
        $this->assertSame(5000000, $this->homeBooks('1020'));
    }

    public function test_a_shop_does_not_have_these_pages(): void
    {
        $this->signInOwner('retail');
        foreach (['panel.home_money.index', 'panel.home_accounts.index'] as $name) {
            $this->assertNotSame(200, $this->get(route($name))->getStatusCode());
        }
    }
}
