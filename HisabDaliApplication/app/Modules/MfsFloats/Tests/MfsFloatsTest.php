<?php

namespace App\Modules\MfsFloats\Tests;

use App\Models\Account;
use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\Floats;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsFloats\Support\PlainWord;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65.01, M65.05 Floats, the drawer, filling and the notice when one runs low. Added by hand (batch 39). */
class MfsFloatsTest extends TestCase
{
    use MfsSetup;
    use RefreshDatabase;

    public function test_the_first_day_is_written_once_with_bangla_digits(): void
    {
        $this->openAgent(start: false);
        $this->get('/panel/mfs_floats')->assertOk()->assertSee(__('mfs_floats.start.why'));
        $this->post('/panel/mfs_floats/start', ['rows' => []])->assertSessionHasErrors('rows');
        $form = ['rows' => ['agent-bkash' => ['on' => '1', 'now' => '২০,০০০', 'low' => '৫০০০'], 'agent-rocket' => ['now' => '৭০০০.৫০'], 'recharge-gp' => ['on' => '1']], 'cash' => '১৫০০০', 'cash_low' => '২০০০'];
        $this->post('/panel/mfs_floats/start', $form)->assertRedirect('/panel/mfs_floats')->assertSessionHasNoErrors();

        $rows = FloatBook::rows($this->agent);
        $this->assertSame([2000000, 700050, 0, 1500000], array_column($rows, 'balance'));
        $this->assertSame([500000, null, null, 200000], array_column($rows, 'low'));
        $this->assertSame('1030', $rows[0]['float']->account->code, 'the account of the template is used');
        $this->assertSame('mobile_wallet', $rows[1]['float']->account->subtype);
        $this->assertSame(['2026-12-28'], Voucher::query()->ofType('opening_balance')->pluck('voucher_date')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $this->assertSame(2000000, FloatBook::day($this->agent, '2026-12-29')[0]['start'], 'the first day begins with it');

        $this->post('/panel/mfs_floats/start', $form)->assertSessionHasErrors('form');
        $this->assertSame(3, MfsFloat::query()->count());
        $this->get('/panel/mfs_floats/start')->assertRedirect('/panel/mfs_floats');
        $this->get('/panel/mfs_floats')->assertOk()->assertSee('৪২,০০০.৫০')->assertSee('এখানে শুধু আপনার হিসাব থাকে');
    }

    public function test_all_floats_and_the_cash_are_the_ledger(): void
    {
        $this->openAgent();
        $this->write($this->bkash, 'in', 5000);
        $this->write($this->nagad, 'out', 2000);
        $this->write($this->gp, 'recharge', 50);
        $sum = Account::query()->where('is_payment_account', true)->get()->sum(fn (Account $a) => $a->balance());
        $this->assertSame($sum / 100, array_sum($this->balances()));
        $this->assertEquals(48000, $sum / 100, 'cash and floats only change places');
        $this->assertEquals([15000, 12000, 2950, 18050], array_values($this->balances()));
    }

    public function test_a_float_is_added_changed_and_closed(): void
    {
        $this->openAgent();
        $this->get('/panel/mfs_floats/create')->assertOk();
        $this->get('/panel/mfs_floats/create?kind=agent')->assertOk()->assertSee('রকেট');
        $add = fn (array $form) => $this->post('/panel/mfs_floats', $form + ['kind' => 'agent', 'provider' => 'rocket', 'name' => 'রকেট এজেন্ট']);
        $add(['provider' => 'gp'])->assertSessionHasErrors('provider');
        $add(['name' => 'রকেট ০১৭১১-২২৩৩৪৪'])->assertSessionHasErrors('name');
        $add(['now' => '৮০০', 'number' => '০১৯১১০০০৬৭১'])->assertRedirect('/panel/mfs_floats')->assertSessionHasNoErrors();
        $rocket = MfsFloat::query()->where('provider', 'rocket')->sole();
        $this->assertEquals(800, $this->balances()[$rocket->id]);
        $this->assertSame('0671', $rocket->account->account_ref_last4);
        $this->get('/panel/mfs_floats/'.$rocket->id.'/edit')->assertOk()->assertSee('০৬৭১')->assertDontSee('01911000671')->assertDontSee('০১৯১১০০০৬৭১');
        $add([])->assertSessionHasErrors('name', 'the name is taken');

        $this->put('/panel/mfs_floats/'.$rocket->id, ['provider' => 'rocket', 'name' => 'রকেট ২', 'low' => '১০০'])->assertSessionHasNoErrors();
        $this->assertSame([10000, 'রকেট ২'], [$rocket->fresh()->low_paisa, $rocket->fresh()->name]);
        $this->post('/panel/mfs_floats/'.$rocket->id.'/close')->assertSessionHasErrors('form', 'there is money in it');
        Floats::transfer($this->agent, (string) $rocket->account_id, (string) $this->bkash->account_id, 80000, (string) Str::uuid(), $this->by);
        $this->post('/panel/mfs_floats/'.$rocket->id.'/close')->assertSessionHasNoErrors();
        $this->assertCount(4, FloatBook::rows($this->agent));
        $this->post('/panel/mfs_floats/'.$rocket->id.'/reopen')->assertSessionHasNoErrors();
        $this->assertCount(5, FloatBook::rows($this->agent));
        $this->assertStringNotContainsString('01911', DB::table('audit_logs')->get()->toJson());
    }

    public function test_an_old_wallet_is_taken_and_not_twice(): void
    {
        $this->openAgent();
        $old = MoneyAccounts::create($this->agent, 'mobile_wallet', 'পুরোনো উপায়', null, null, $this->by);
        $form = ['kind' => 'agent', 'provider' => 'upay', 'name' => 'উপায়', 'account_id' => (string) $old->id];
        $this->post('/panel/mfs_floats', $form)->assertSessionHasNoErrors();
        $this->assertSame((string) $old->id, (string) MfsFloat::query()->where('provider', 'upay')->value('account_id'));
        $this->post('/panel/mfs_floats', $form)->assertSessionHasErrors('account_id');
        $this->post('/panel/mfs_floats', ['account_id' => (string) Drawer::of($this->agent)->account_id] + $form)->assertSessionHasErrors('account_id');
    }

    public function test_filling_is_the_common_transfer_and_below_zero_is_asked_first(): void
    {
        $this->openAgent();
        $drawer = (string) Drawer::of($this->agent)->account_id;
        $this->get('/panel/mfs_floats/fill?to='.$this->bkash->account_id)->assertOk();
        $form = ['from' => $drawer, 'to' => (string) $this->bkash->account_id, 'amount' => '৫০০০', 'form_key' => (string) Str::uuid()];
        $this->post('/panel/mfs_floats/fill', $form)->assertRedirect('/panel/mfs_floats')->assertSessionHasNoErrors();
        $this->post('/panel/mfs_floats/fill', $form)->assertRedirect('/panel/mfs_floats');
        $this->assertSame(1, Voucher::query()->ofType('account_transfer')->count(), 'sent twice, written once');
        $this->assertEquals([25000, 10000, 3000, 10000], array_values($this->balances()));

        $more = ['amount' => '10001', 'form_key' => (string) Str::uuid()] + $form;
        $this->from('/panel/mfs_floats/fill')->post('/panel/mfs_floats/fill', $more)->assertRedirect('/panel/mfs_floats/fill')->assertSessionHas('mfs_below');
        $this->assertEquals(10000, array_values($this->balances())[3]);
        $this->post('/panel/mfs_floats/fill', $more + ['sure' => '1'])->assertRedirect('/panel/mfs_floats');
        $this->assertEquals(-1, array_values($this->balances())[3]);
        $this->post('/panel/mfs_floats/fill', ['to' => $drawer] + $form)->assertSessionHasErrors('to');
    }

    public function test_one_notice_when_a_float_runs_low_and_not_again_until_it_was_above(): void
    {
        $this->openAgent();
        $news = fn () => DB::table('notifications')->where('type', 'mfs.low')->where('channel', 'in_app')->orderBy('created_at')->get();
        $this->write($this->bkash, 'in', 15000);
        $this->assertCount(0, $news(), 'just at the limit');
        $this->write($this->bkash, 'in', 1000);
        $this->assertCount(1, $news());
        $this->assertStringContainsString('bKash এজেন্ট কমে গেছে', $news()[0]->title);
        $this->assertDoesNotMatchRegularExpression('/[0-9০-৯]{2,}|৳/u', str_replace('bKash', '', $news()[0]->title.$news()[0]->body), 'no sum');
        $this->write($this->bkash, 'in', 1000);
        $this->assertCount(1, $news(), 'not again');
        // Filled from another page, then low again by a transfer from another page.
        Floats::transfer($this->agent, (string) $this->nagad->account_id, (string) $this->bkash->account_id, 500000, (string) Str::uuid(), $this->by);
        $this->assertNull($this->bkash->fresh()->told_at);
        $back = Floats::transfer($this->agent, (string) $this->bkash->account_id, (string) $this->nagad->account_id, 400000, (string) Str::uuid(), $this->by);
        $this->assertCount(2, $news());
        Vouchers::reverse($back, 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertNull($this->bkash->fresh()->told_at, 'taking back counts too');
        Floats::setDrawer($this->agent, (string) Drawer::of($this->agent)->account_id, 9000000);
        $this->assertCount(3, $news(), 'the drawer has its own limit');
        $this->get('/panel/mfs_entries')->assertOk()->assertSee('হাতের ক্যাশ কমে গেছে');
        $this->assertSame(0, DB::table('notifications')->where('channel', 'sms')->count());
    }

    public function test_who_may_see_and_change(): void
    {
        $this->openAgent();
        $id = $this->bkash->id;
        $staff = $this->signInStaff($this->agent, 'data_entry');
        $this->get('/panel/mfs_floats')->assertOk();
        $this->get('/panel/mfs_floats/create')->assertForbidden();
        $this->put('/panel/mfs_floats/'.$id, ['provider' => 'bkash', 'name' => 'xx'])->assertForbidden();
        $this->signInStaff($this->agent, 'viewer');
        $this->get('/panel/mfs_floats')->assertForbidden();
        $this->get('/panel/mfs_entries')->assertForbidden();
        $this->get('/panel/mfs_days')->assertForbidden();
        // Another agent sees nothing of this one.
        ['business' => $other] = $this->signInOwner('mfs_agent');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M65'], ['enabled' => true]);
        $this->get('/panel/mfs_floats/'.$id.'/edit')->assertNotFound();
        $this->post('/panel/mfs_entries', ['float_id' => $id, 'kind' => 'in', 'amount' => '100', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('float_id');
        $this->assertNotNull($staff);
    }

    public function test_the_dashboard_of_an_agent(): void
    {
        $this->openAgent();
        $this->write($this->bkash, 'in', 16000);
        $page = $this->get('/panel')->assertOk()->assertSee('কমে গেছে')->assertSee('৪,০০০')->assertSee(route('panel.mfs_entries.index', ['kind' => 'out']), false);
        $page->assertDontSee(route('panel.sales.create'), false)->assertDontSee(route('panel.purchases.create'), false);
        // The menu and the cards without goods and customers' dues; with the sales module on they are there.
        $page->assertDontSee(route('panel.sales.index'), false)->assertDontSee(route('panel.collections.index'), false)->assertDontSee('পাবো ও দেবো')->assertSee(route('panel.expenses.index'), false);
        $this->get('/panel/vouchers/'.Voucher::query()->ofType('mfs_entry')->value('id'))->assertOk()->assertDontSee('<dd class="text-amber-800">', false);
        $this->assertSame(0, Voucher::query()->ofType('mfs_entry')->sole()->duePaisa(), 'nobody owes anything');
        BusinessModule::query()->updateOrCreate(['business_id' => $this->agent->getKey(), 'module' => 'M12'], ['enabled' => true]);
        $this->freshAccess();
        $this->get('/panel')->assertOk()->assertSee(route('panel.sales.index'), false);
    }

    public function test_nothing_of_a_customer_has_a_place(): void
    {
        foreach (['mfs_floats', 'mfs_drawers', 'mfs_entries', 'mfs_days', 'mfs_day_lines'] as $table) {
            $this->assertSame([], preg_grep('/customer|mobile|phone|party|trx|txn|transaction|address|nid/', Schema::getColumnListing($table)), $table);
        }
        $this->assertSame([], preg_grep('/note|word|memo|text/', Schema::getColumnListing('mfs_entries')), 'no words beside an entry');
        foreach (['০১৭১১২২৩৩৪৪', '01711 223 344', '০১৭১-১২২-৩৩৪', 'করিম 12 34 56', "১২৩\u{200c}৪৫৬"] as $bad) {
            $this->assertTrue(PlainWord::hasNumber($bad), $bad);
        }
        $this->assertFalse(PlainWord::hasNumber('৫০০০ টাকার নোট ২টা'));
    }

    public function test_the_book_refuses_a_second_start(): void
    {
        $this->openAgent();
        $this->expectException(MfsException::class);
        Floats::start($this->agent, [['kind' => 'agent', 'provider' => 'upay', 'name' => 'উপায়', 'now' => 0]], null, $this->by);
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->openAgent();
        $entry = $this->write($this->bkash, 'in', 16000);
        $this->owner->forceFill(['locale' => 'en'])->save();
        foreach (['mfs_floats', 'mfs_floats/create', 'mfs_floats/create?kind=recharge', 'mfs_floats/drawer', 'mfs_floats/fill', 'mfs_floats/'.$this->bkash->id.'/edit', 'mfs_entries', 'mfs_entries/total', 'mfs_entries/all', 'mfs_entries/report', 'mfs_entries/report?by=float', 'mfs_entries/report?by=kind', 'mfs_days', 'mfs_days/2026-12-29', 'mfs_days/2026-12-28', 'mfs_days/report'] as $page) {
            $html = $this->withSession(['locale' => 'en'])->get('/panel/'.$page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\bmfs_(floats|entries|days)\.[a-z_]+\.?[a-z_]*(?=[<"\s])/', $html, $page);
            $this->assertStringContainsString('lang="en"', $html, $page);
        }
        $this->assertNotNull($entry);
    }

    /** Every voucher of every business passes the watcher: one look at mfs_drawers, and that is all where nobody is an agent. */
    public function test_the_watcher_costs_other_businesses_one_look(): void
    {
        ['user' => $user, 'business' => $shop] = $this->signInOwner('retail');
        \App\Modules\Ledger\Support\BusinessBooks::setUp($shop);
        $id = fn (string $code) => (string) Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', $code)->value('id');
        \App\Modules\Ledger\Support\Posting::post($shop, now()->toDateString(), ['1010' => 5000_00, '3010' => -5000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            preg_match('/"mfs_[a-z_]+"/', $query->sql, $m) && $seen[] = trim($m[0], '"');
        });
        $voucher = \App\Modules\IncomeExpense\Support\CategoryVouchers::record($shop, 'expense', ['voucher_date' => now()->toDateString(), 'lines' => [['account_id' => $id('5110'), 'amount_paisa' => 100_00]], 'payments' => [['account_id' => $id('1010'), 'amount_paisa' => 100_00]]], (string) $user->getKey());
        $this->assertSame(['mfs_drawers'], $seen);
        Vouchers::reverse($voucher, 'Wrong account', (string) $user->getKey());
        $this->assertSame(['mfs_drawers', 'mfs_drawers'], $seen);
    }
}
