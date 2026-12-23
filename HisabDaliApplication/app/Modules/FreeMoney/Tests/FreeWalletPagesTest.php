<?php

namespace App\Modules\FreeMoney\Tests;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\FreeMoney\Models\FreeRate;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWalletMove;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.03 The pages of wallets, withdrawals, fees and rates. Added by hand (batch 29). */
class FreeWalletPagesTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    public function test_a_wallet_is_written_down_in_bangla_digits(): void
    {
        $this->post('/panel/free_wallets', ['form_key' => (string) Str::uuid(), 'name' => 'Upwork', 'kind' => 'marketplace', 'currency' => 'USD', 'usual_fee' => '১০', 'opening' => '১,০০০.৫০', 'opening_rate' => '১২১.৫', 'opening_day' => '2026-12-01'])->assertSessionHasNoErrors()->assertRedirect();
        $wallet = FreeWallet::query()->firstOrFail();
        $this->assertSame([1000, '10'], [$wallet->usual_fee_bp, $wallet->usualFee()]);
        $this->assertStands([100050, 12156075], $wallet);
        $this->post('/panel/free_wallets', ['form_key' => (string) Str::uuid(), 'name' => 'Fiverr', 'kind' => 'marketplace', 'currency' => 'USD', 'opening' => '5'])->assertSessionHasErrors('opening_rate');
        $this->post('/panel/free_wallets', ['form_key' => (string) Str::uuid(), 'name' => 'Fiverr', 'kind' => 'marketplace', 'currency' => 'USD', 'opening' => '999999999999', 'opening_rate' => '121.5'])->assertSessionHasErrors('opening');
        $this->assertSame(1, FreeWallet::query()->count());
        $this->put('/panel/free_wallets/'.$wallet->getKey(), ['name' => 'Upwork', 'kind' => 'marketplace', 'usual_fee' => ''])->assertSessionHasNoErrors();
        $this->assertNull($wallet->refresh()->usualFee());
    }

    public function test_money_is_taken_out_in_one_form_and_taken_back(): void
    {
        $wallet = $this->wallet('Upwork', 100000);
        $url = '/panel/free_wallets/'.$wallet->getKey().'/withdraw';
        $this->get($url)->assertOk()->assertSee('নমুনা ব্যাংক');
        $form = ['form_key' => (string) Str::uuid(), 'amount' => '৫০০', 'fee' => '২', 'to' => 'account:'.$this->freeBank, 'left_on' => '2026-12-20', 'arrived' => '1', 'came_on' => '2026-12-22', 'got' => '৬,০০০', 'tax' => '', 'certificate_no' => 'EC-55', 'paper' => '1'];
        // A slip of the pen is asked about, and the page offers a yes.
        $this->from($url)->post($url, $form)->assertRedirect($url)->assertSessionHasErrors('sure');
        $this->followingRedirects()->from($url)->post($url, $form)->assertSee('name="sure"', false);
        $this->assertSame(0, FreeWithdrawal::query()->count());
        $this->post($url, ['got' => '৬০,০০০'] + $form)->assertSessionHasNoErrors();
        $row = FreeWithdrawal::query()->firstOrFail();
        $this->assertSame(['arrived', 200, 6000000, 'EC-55', '2026-12-23'], [$row->state, $row->fee_minor, $row->got_paisa, $row->certificate_no, $row->paper_on->toDateString()]);
        $this->get('/panel/free_wallets/withdrawals/'.$row->getKey())->assertOk()->assertSee('EC-55');
        $this->get('/panel/vouchers/'.$row->voucher_id)->assertOk()->assertSee('/panel/free_wallets/withdrawals/'.$row->getKey());

        $this->post('/panel/free_wallets/withdrawals/'.$row->getKey().'/cancel', ['why' => 'x'])->assertSessionHasErrors('why');
        $this->post('/panel/free_wallets/withdrawals/'.$row->getKey().'/cancel', ['why' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertStands([100000, 12000000], $wallet);
        $this->assertSame('cancelled', $row->refresh()->state);
    }

    public function test_on_the_way_then_arrived_and_the_paper_later(): void
    {
        $wallet = $this->wallet('Upwork', 100000);
        $this->post('/panel/free_wallets/'.$wallet->getKey().'/withdraw', ['form_key' => (string) Str::uuid(), 'amount' => '100', 'to' => 'account:'.$this->freeBank, 'left_on' => '2026-12-20', 'came_on' => '', 'got' => ''])->assertSessionHasNoErrors();
        $row = FreeWithdrawal::query()->firstOrFail();
        $this->assertSame('way', $row->state);
        $this->get('/panel/free_wallets')->assertOk()->assertSee('/panel/free_wallets/withdrawals/'.$row->getKey());
        $this->post('/panel/free_wallets/withdrawals/'.$row->getKey().'/arrive', ['came_on' => '2026-12-22', 'got' => ''])->assertSessionHasErrors('got');
        $this->post('/panel/free_wallets/withdrawals/'.$row->getKey().'/arrive', ['came_on' => '2026-12-22', 'got' => '১২,২০০', 'fee' => ''])->assertSessionHasNoErrors();
        $this->assertSame('arrived', $row->refresh()->state);
        $this->get('/panel/free_wallets/withdrawals?missing=1')->assertOk()->assertSee($row->getKey());
        $this->put('/panel/free_wallets/withdrawals/'.$row->getKey().'/papers', ['certificate_no' => 'EC-9', 'paper_on' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->get('/panel/free_wallets/withdrawals?missing=1')->assertOk()->assertDontSee($row->getKey());
    }

    public function test_a_fee_a_count_and_taking_back_from_the_page(): void
    {
        $wallet = $this->wallet('Upwork', 10000);
        $at = '/panel/free_wallets/'.$wallet->getKey().'/write/';
        $this->post($at.'fee', ['form_key' => (string) Str::uuid(), 'amount' => '৬', 'day' => '2026-12-21', 'words' => 'Connects', 'project_id' => (string) $this->website->getKey()])->assertSessionHasNoErrors();
        $this->post($at.'bought', ['form_key' => (string) Str::uuid(), 'amount' => '500', 'day' => '2026-12-21', 'words' => 'hosting'])->assertSessionHasErrors('amount');
        $this->post($at.'correction', ['form_key' => (string) Str::uuid(), 'amount' => '93.50'])->assertSessionHasErrors('words');
        $this->post($at.'correction', ['form_key' => (string) Str::uuid(), 'amount' => '93.50', 'words' => 'site shows less'])->assertSessionHasNoErrors();
        $this->assertStands([9350, 1122000], $wallet);
        $move = FreeWalletMove::query()->where('kind', 'fee')->firstOrFail();
        $this->post('/panel/free_wallets/moves/'.$move->getKey().'/reverse', ['why' => 'লেখা ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->assertStands([9950, 1194000], $wallet);
        $this->get('/panel/free_wallets/'.$wallet->getKey())->assertOk()->assertSee('Connects');
    }

    public function test_every_page_in_english_with_no_missing_words(): void
    {
        $this->app->setLocale('en');
        $wallet = $this->wallet('Upwork', 100000);
        $way = $this->take($wallet, 1000, null);
        $came = $this->take($wallet, 2000, ['got' => 244000, 'fee' => 100, 'tax' => 100], ['fee_minor' => 10]);
        Rates::note($this->agency, 'USD', '2026-12-10', '121.5', 'bank site', $this->freeUserId);
        $id = $wallet->getKey();
        $pages = ['', '/create', '/fees', '/fees?by=month', '/fees?by=project', '/rates', '/rates?currency=EUR', '/withdrawals', '/'.$id, '/'.$id.'/edit', '/'.$id.'/withdraw', '/'.$id.'/write/fee', '/'.$id.'/write/bought', '/'.$id.'/write/correction', '/'.$id.'/write/opening', '/withdrawals/'.$way->getKey(), '/withdrawals/'.$came->getKey()];
        foreach (['en', 'bn'] as $locale) {
            $this->freeOwner->forceFill(['locale' => $locale])->save();
            foreach ($pages as $page) {
                $html = (string) $this->withSession(['locale' => $locale])->get('/panel/free_wallets'.$page)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/free_money\.[a-z_]+/', $html, $page);
                $locale === 'en' && $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]/u', preg_replace(['/নকশা আইটি|নমুনা ব্যাংক|বাংলা|স্কুলের ওয়েবসাইট|শাপলা স্কুল/u', '#<script.*?</script>#s'], '', self::main($html)), $page);
            }
        }
        $this->assertNotNull(ReportRegistry::find('service.freelance.fees'));
        $this->get('/panel/free_wallets/fees?export=csv')->assertOk();
    }

    public function test_who_may_see_and_who_may_write(): void
    {
        $wallet = $this->wallet('Upwork', 100000);
        $row = $this->take($wallet, 1000, null);
        $this->asFreeStaff();
        foreach (['/panel/free_wallets', '/panel/free_wallets/fees', '/panel/free_wallets/'.$wallet->getKey()] as $page) {
            $this->get($page)->assertForbidden();
        }
        // Somebody who may look but not write.
        $role = Membership::withoutGlobalScope('business')->where('user_id', $this->asNewFreeStaff('viewer')->getKey())->firstOrFail()->role;
        $this->get('/panel/free_wallets')->assertForbidden();
        $role->syncPermissions([...$role->permissionKeys(), 'service.freelance.wallet.view']);
        $this->freshAccess();
        $this->get('/panel/free_wallets/'.$wallet->getKey())->assertOk()->assertDontSee('/withdraw"', false);
        $this->get('/panel/free_wallets/'.$wallet->getKey().'/withdraw')->assertForbidden();
        $this->post('/panel/free_wallets/withdrawals/'.$row->getKey().'/arrive', ['came_on' => '2026-12-22', 'got' => '1200'])->assertForbidden();
        $this->asFreeOwner();
        $this->freeModule('M47', false);
        $this->get('/panel/free_wallets')->assertRedirect();
    }

    public function test_another_business_has_no_part_in_it(): void
    {
        $wallet = $this->wallet('Upwork', 100000);
        $row = $this->take($wallet, 1000, null);
        Rates::note($this->agency, 'USD', '2026-12-10', '121.5', null, $this->freeUserId);
        $rate = FreeRate::query()->firstOrFail();
        ['business' => $other] = $this->signInOwner('freelancer');
        $this->get('/panel/free_wallets/'.$wallet->getKey())->assertNotFound();
        $this->get('/panel/free_wallets/withdrawals/'.$row->getKey())->assertNotFound();
        $this->post('/panel/free_wallets/withdrawals/'.$row->getKey().'/cancel', ['why' => 'not mine at all'])->assertNotFound();
        $this->delete('/panel/free_wallets/rates/'.$rate->getKey())->assertNotFound();
        $this->get('/panel/free_wallets')->assertOk()->assertDontSee('Upwork (USD)');
        $this->assertSame([], Wallets::options(Business::query()->findOrFail($other->getKey())));
        $mine = WalletBook::open($other, ['form_key' => (string) Str::uuid(), 'name' => 'Upwork', 'kind' => 'marketplace', 'currency' => 'USD', 'opening' => 1000, 'opening_rate' => '120', 'opening_day' => '2026-12-01'], (string) auth()->id());
        // Its account and its wallet are nothing money of this one can go to.
        foreach (['account:'.$this->freeBank, 'wallet:'.$wallet->getKey()] as $to) {
            $this->post('/panel/free_wallets/'.$mine->getKey().'/withdraw', ['form_key' => (string) Str::uuid(), 'amount' => '1', 'to' => $to, 'left_on' => '2026-12-20'])->assertSessionHasErrors('to');
        }
        $this->assertSame(0, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'free_withdraw')->count());
    }

    public function test_rates_on_their_page(): void
    {
        $this->post('/panel/free_wallets/rates', ['currency' => 'USD', 'rate' => '১২১.৭৫', 'day' => '2026-12-22', 'source' => 'ব্যাংকের ওয়েবসাইট'])->assertSessionHasNoErrors();
        $this->get('/panel/free_wallets/rates')->assertOk()->assertSee('ব্যাংকের ওয়েবসাইট')->assertSee('১২১.৭৫');
        $this->post('/panel/free_wallets/rates', ['currency' => 'USD', 'rate' => '0', 'day' => '2026-12-22'])->assertSessionHasErrors('rate');
        $this->delete('/panel/free_wallets/rates/'.FreeRate::query()->firstOrFail()->getKey())->assertRedirect();
        $this->assertSame(0, FreeRate::query()->count());
    }

    private static function main(string $html): string
    {
        return preg_match('#<main.*?</main>#s', $html, $m) ? $m[0] : $html;
    }
}
