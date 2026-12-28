<?php

namespace App\Modules\MfsEntries\Tests;

use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\Voucher;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Models\MfsDrawer;
use App\Modules\MfsFloats\Tests\MfsSetup;
use App\Modules\MfsRecharges\Models\RechargeLoad;
use App\Modules\MfsRecharges\Support\Loads;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M65 Who sees balances and commission, and that nothing of a customer gets beside an entry by a side way. Added by hand (batch 39, review). */
class MfsPrivacyTest extends TestCase
{
    use MfsSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAgent();
    }

    /** Signs in a person of the shop without these keys and with those. @param list<string> $less @param list<string> $more */
    private function staff(array $less = [], array $more = []): string
    {
        $user = $this->signInStaff($this->agent, 'data_entry');
        $role = Role::withoutGlobalScope('business')->findOrFail(DB::table('memberships')->where('user_id', $user->getKey())->value('role_id'));
        $role->syncPermissions(array_values(array_unique([...array_diff($role->permissionKeys(), $less), ...$more])));
        $this->freshAccess();

        return (string) $user->getKey();
    }

    public function test_below_zero_is_said_without_the_balance_to_who_may_not_see_it(): void
    {
        $this->staff(['commerce.mfs_agent.float.view']);
        $entry = fn (string $sum) => ['float_id' => (string) $this->nagad->id, 'kind' => 'in', 'amount' => $sum, 'form_key' => (string) Str::uuid()];
        $sums = [
            ['/panel/mfs_entries', $entry('10001')],
            ['/panel/mfs_entries/total', ['day' => '2026-12-29', 'form_key' => (string) Str::uuid(), 'rows' => [(string) $this->nagad->id => ['in' => '10001', 'in_n' => '3']]]],
            ['/panel/mfs_recharges', ['float_id' => (string) $this->gp->id, 'amount' => '3001', 'form_key' => (string) Str::uuid()]],
            ['/panel/mfs_recharges/loads', ['float_id' => (string) $this->gp->id, 'account_id' => (string) MfsDrawer::query()->withoutGlobalScope('business')->where('business_id', $this->agent->getKey())->value('account_id'), 'paid' => '15001', 'got' => '15001', 'day' => '2026-12-29', 'form_key' => (string) Str::uuid()]],
        ];

        foreach ($sums as [$url, $form]) {
            $this->post($url, $form)->assertSessionHas('mfs_below', fn (string $words) => ! str_contains($words, '৳'));
        }
        $this->backAs($this->owner);
        $this->post('/panel/mfs_entries', $entry('10001'))->assertSessionHas('mfs_below', fn (string $words) => str_contains($words, '৳'));
        $this->assertSame(0, MfsEntry::query()->count());
    }

    public function test_commission_is_only_for_who_may_see_it(): void
    {
        RateBook::save($this->agent, null, ['float_id' => (string) $this->bkash->id, 'kind' => 'in', 'basis' => 'thousand', 'rate_ppm' => 4130, 'starts_on' => '2026-12-01', 'way' => 'at_once'], $this->by);
        $entry = $this->write($this->bkash, 'in', 1000);
        $this->assertSame(413, $entry->commission_paisa);
        $this->write($this->gp, 'recharge', 98, 1, ['taken' => 10700]);
        $load = Loads::write($this->agent, ['float_id' => (string) $this->gp->id, 'account_id' => (string) MfsDrawer::query()->withoutGlobalScope('business')->where('business_id', $this->agent->getKey())->value('account_id'), 'paid_paisa' => 100000, 'got_paisa' => 102700, 'day' => '2026-12-29', 'key' => (string) Str::uuid()], $this->by);

        $pages = ['/panel/mfs_floats' => __('mfs_floats.today.commission'), '/panel/mfs_days/2026-12-29' => __('mfs_days.moves.commission')];
        foreach ($pages as $page => $word) {
            $this->get($page)->assertOk()->assertSee('+৳৪.১৩')->assertSee('<dt>'.$word.'</dt>', false);
        }
        $this->get('/panel/vouchers/'.$entry->voucher_id)->assertOk()->assertSee('৪.১৩');
        $this->get('/panel/mfs_recharges/loads')->assertSee('১,০০০');
        $this->get('/panel/mfs_recharges/report')->assertSee('১,০০০');

        $this->staff();
        foreach ($pages as $page => $word) {
            $this->get($page)->assertOk()->assertDontSee('<dt>'.$word.'</dt>', false);
        }
        $this->get('/panel/vouchers/'.$entry->voucher_id)->assertForbidden();
        $this->get('/panel/vouchers/'.$load->voucher_id)->assertForbidden();
        $this->get('/panel/mfs_recharges')->assertOk()->assertDontSee('৳১০৭');
        $this->get('/panel/mfs_recharges/loads')->assertOk()->assertSee('১,০২৭')->assertDontSee('৳১,০০০');
        $this->get('/panel/mfs_recharges/report')->assertOk()->assertSee('১,০২৭')->assertDontSee('৳১,০০০')->assertDontSee('৳১০৭');
        $keys = Role::withoutGlobalScope('business')->findOrFail(DB::table('memberships')->where('user_id', auth()->id())->value('role_id'))->permissionKeys();
        $this->assertSame([], array_intersect(['mfs_entry', 'recharge_load', 'mfs_commission'], SyncEntities::voucherTypesSeen($this->agent, $keys)));
    }

    public function test_who_may_not_see_the_floats_sees_only_the_balance_he_bought_himself(): void
    {
        $load = fn (int $taka, string $by) => Loads::write($this->agent, ['float_id' => (string) $this->gp->id, 'account_id' => (string) MfsDrawer::query()->withoutGlobalScope('business')->where('business_id', $this->agent->getKey())->value('account_id'), 'paid_paisa' => $taka * 100, 'got_paisa' => $taka * 100, 'day' => '2026-12-29', 'key' => (string) Str::uuid()], $by);
        $load(2345, $this->by);
        $me = $this->staff(['commerce.mfs_agent.float.view']);
        $load(1234, $me);
        $this->assertSame(2, RechargeLoad::query()->withoutGlobalScope('business')->count());
        $this->get('/panel/mfs_recharges/loads')->assertOk()->assertSee('১,২৩৪')->assertDontSee('২,৩৪৫');
    }

    public function test_no_number_of_a_customer_gets_beside_an_entry_by_the_page_of_vouchers_or_transfers(): void
    {
        $entry = $this->write($this->bkash, 'in', 1000);
        $this->post('/panel/vouchers/'.$entry->voucher_id.'/reverse', ['reason' => 'রহিম ০১৭১২-৩৪৫ ৬৭৮ ভুল'])->assertSessionHasErrors('reason');
        $this->assertTrue($entry->fresh()->stands());
        try {
            Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($entry->voucher_id), 'ভুল 01712345678', $this->by);
            $this->fail('taken back with a number beside it');
        } catch (VoucherException $e) {
            $this->assertSame('number_in_words', $e->codeKey);
        }
        $this->assertSame(0, DB::table('audit_logs')->where('summary', 'like', '%01712345678%')->orWhere('summary', 'like', '%৩৪৫ ৬৭৮%')->count());
        $this->post('/panel/vouchers/'.$entry->voucher_id.'/reverse', ['reason' => 'ভুল করে লেখা'])->assertSessionHasNoErrors();
        $this->assertFalse($entry->fresh()->stands());

        $drawer = (string) MfsDrawer::query()->withoutGlobalScope('business')->where('business_id', $this->agent->getKey())->value('account_id');
        $move = fn (string $notes) => ['voucher_date' => '2026-12-29', 'from_account_id' => $drawer, 'to_account_id' => (string) $this->bkash->account_id, 'amount' => '100', 'notes' => $notes, 'token' => (string) Str::uuid()];
        $this->post('/panel/transfers', $move('রহিম ০১৭১২৩৪৫৬৭৮'))->assertSessionHasErrors('notes');
        $this->post('/panel/transfers', $move('ডিএসও ভরে দিয়েছে'))->assertSessionHasNoErrors();
        $this->post('/panel/cash_counts', ['account_id' => (string) $this->bkash->account_id, 'counted_amount' => '5', 'reason' => 'রহিম ০১৭১২৩৪৫৬৭৮ নেয়নি'])->assertSessionHasErrors('reason');
        $this->get('/panel/vouchers')->assertOk()->assertDontSee('৬৭৮');
    }

    public function test_the_total_with_a_strange_company_is_refused_and_not_a_fault(): void
    {
        $this->post('/panel/mfs_entries/total', ['day' => '2026-12-29', 'form_key' => (string) Str::uuid(), 'rows' => ['nobody' => ['in' => '100', 'in_n' => '1']]])->assertSessionHasErrors();
        $this->assertSame(0, MfsEntry::query()->count());
    }

    public function test_rows_of_another_agent_are_out_of_reach(): void
    {
        [$float, $entry] = [$this->bkash, $this->write($this->bkash, 'in', 1000)];
        $load = Loads::write($this->agent, ['float_id' => (string) $this->gp->id, 'account_id' => (string) MfsDrawer::query()->withoutGlobalScope('business')->where('business_id', $this->agent->getKey())->value('account_id'), 'paid_paisa' => 100000, 'got_paisa' => 100000, 'day' => '2026-12-29', 'key' => (string) Str::uuid()], $this->by);
        $account = (string) $float->account_id;
        $this->openAgent();
        $this->get('/panel/mfs_floats/'.$float->id.'/edit')->assertNotFound();
        $this->put('/panel/mfs_floats/'.$float->id, ['provider' => 'bkash', 'name' => 'নিলাম'])->assertNotFound();
        $this->post('/panel/mfs_entries/'.$entry->id.'/undo')->assertNotFound();
        $this->post('/panel/mfs_recharges/loads/'.$load->id.'/undo')->assertNotFound();
        $this->post('/panel/mfs_entries', ['float_id' => (string) $float->id, 'kind' => 'in', 'amount' => '100', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('float_id');
        $this->post('/panel/mfs_floats/fill', ['from' => $account, 'to' => (string) $this->bkash->account_id, 'amount' => '100', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('from');
        $this->post('/panel/mfs_recharges/loads', ['float_id' => (string) $this->gp->id, 'account_id' => $account, 'paid' => '10', 'got' => '10', 'day' => '2026-12-29', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('account_id');
        $this->post('/panel/mfs_commissions/received', ['float_id' => (string) $this->bkash->id, 'account_id' => $account, 'amount' => '10', 'from_on' => '2026-12-01', 'to_on' => '2026-12-28', 'came_on' => '2026-12-29', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('account_id');
        $this->put('/panel/mfs_floats/drawer', ['account_id' => $account])->assertSessionHasErrors('account_id');
        $this->assertTrue($entry->fresh()->stands());
    }

    public function test_words_on_matched_days_go_with_the_account(): void
    {
        DB::table('mfs_days')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->agent->getKey(), 'day' => '2026-12-28', 'state' => 'closed', 'difference_paisa' => 0, 'note' => 'বৃষ্টির দিন', 'closed_at' => now(), 'form_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        Days::forget($this->by);
        $this->assertSame('বৃষ্টির দিন', DB::table('mfs_days')->value('note'));
        DB::table('businesses')->where('id', $this->agent->getKey())->update(['status' => 'closed']);
        Days::forget($this->by);
        $this->assertNull(DB::table('mfs_days')->value('note'));
    }

    public function test_with_the_module_off_nothing_is_marked_as_told(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->agent->getKey())->where('module', 'M65')->update(['enabled' => false]);
        $this->agent->refresh();
        $this->freshAccess();
        $this->get('/panel/mfs_entries')->assertRedirect();
        $this->bkash->forceFill(['low_paisa' => 9900000])->save();
        \App\Modules\MfsFloats\Support\LowNews::look((string) $this->agent->getKey());
        $this->assertNull($this->bkash->fresh()->told_at);
        $this->assertTrue(VoucherAccess::isOwner());
    }
}
