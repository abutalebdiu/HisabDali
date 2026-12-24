<?php

namespace App\Modules\Parties\Tests;

use App\Models\Business;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Parties\Support\DuesAge;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Sales\Support\SalesException;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Batch 5: M10.04 roles (several per party, close and reopen, the rules
 * on closing a role that has dues), M10.06 credit limit check and dues
 * age. Hand-written; not run in the build box (no vendor/). The routes
 * need the new keys of the batch report (core.party.ledger.view) in
 * Permissions::rows(). Entries are posted straight through Posting.
 */
class PartyRolesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
    }

    private function party(string $name, array $roles = ['customer'], ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();
        foreach ($roles as $role) {
            $party->roles()->create(['role_key' => $role]);
        }

        return $party->fresh();
    }

    private function day(int $ago): string
    {
        return Carbon::now('Asia/Dhaka')->subDays($ago)->toDateString();
    }

    private function postEntry(string $date, string $debit, string $credit, int $paisa, Party $party): void
    {
        Posting::post($this->business, $date, [
            ['account' => $debit, 'debit' => $paisa, 'party_id' => (string) $party->getKey()],
            ['account' => $credit, 'credit' => $paisa, 'party_id' => (string) $party->getKey()],
        ], ['type' => 'test', 'id' => uniqid()], memo: 'পরীক্ষা');
    }

    public function test_a_party_can_be_driver_and_guarantor_too(): void
    {
        $this->post(route('panel.parties.store'), [
            'name' => 'রফিক মিয়া', 'mobile' => '01811000109', 'roles' => ['customer', 'driver', 'guarantor'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $party = Party::query()->where('name', 'রফিক মিয়া')->firstOrFail();
        $this->assertSame(['customer', 'driver', 'guarantor'], $party->roleKeys());
        $this->get(route('panel.parties.index', ['role' => 'driver']))->assertSee('রফিক মিয়া');
    }

    public function test_adding_a_role_twice_is_a_no_op_and_adding_a_closed_one_reopens_it(): void
    {
        $karim = $this->party('করিম মিয়া', ['landlord', 'customer']);
        $karim->roles()->create(['role_key' => 'customer']);
        $this->assertSame(1, PartyRole::query()->where('party_id', $karim->id)->where('role_key', 'customer')->count());

        PartyRoles::close($karim, 'customer');
        $this->assertSame(['landlord'], $karim->fresh()->roleKeys());
        $this->get(route('panel.parties.index', ['role' => 'customer']))->assertDontSee('করিম মিয়া');

        // FR-M10.04-05: a document for the closed role reopens it.
        $karim->roles()->create(['role_key' => 'customer']);
        $this->assertSame(['customer', 'landlord'], $karim->fresh()->roleKeys());
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.party.role.reopened']);
    }

    public function test_closing_a_role_with_a_due_is_refused_naming_the_amount(): void
    {
        $karim = $this->party('করিম মিয়া', ['landlord', 'customer']);
        $this->postEntry($this->day(4), '1100', '4090', 200000, $karim);

        $this->post(route('panel.parties.role_close', [$karim, 'customer']))
            ->assertSessionHas('error', fn ($m) => str_contains($m, '৳২,০০০.০০') && str_contains($m, 'ক্রেতা'));
        $this->assertSame(['customer', 'landlord'], $karim->fresh()->roleKeys());

        // Paid in full: now it closes (MSG-M10.04-01), the landlord role stays.
        $this->postEntry($this->day(1), '1010', '1100', 200000, $karim);
        $this->post(route('panel.parties.role_close', [$karim, 'customer']))->assertSessionHas('success');
        $this->assertSame(['landlord'], $karim->fresh()->roleKeys());
    }

    public function test_the_last_open_role_cannot_be_closed(): void
    {
        $party = $this->party('বাদল', ['supplier']);

        $this->post(route('panel.parties.role_close', [$party, 'supplier']))
            ->assertSessionHas('error', __('parties.role.last_role'));
    }

    public function test_unticking_a_role_on_the_form_closes_it_unless_it_has_a_due(): void
    {
        $jamal = $this->party('জামাল হক', ['customer', 'supplier'], '+8801811000104');
        $this->postEntry($this->day(3), '4090', '2010', 50000, $jamal);

        $this->put(route('panel.parties.update', $jamal), ['name' => 'জামাল হক', 'mobile' => '01811000104', 'roles' => ['customer']])
            ->assertSessionHasErrors('roles');
        $this->assertSame(['customer', 'supplier'], $jamal->fresh()->roleKeys());

        $this->put(route('panel.parties.update', $jamal), ['name' => 'জামাল হক', 'mobile' => '01811000104', 'roles' => ['supplier']])
            ->assertSessionHasNoErrors();
        $jamal = $jamal->fresh();
        $this->assertSame(['supplier'], $jamal->roleKeys());
        $this->assertSame(['customer'], $jamal->closedRoleKeys());
    }

    public function test_a_landlord_with_a_leased_plot_cannot_close_the_role(): void
    {
        $hasan = $this->party('হাসান আলী', ['landlord', 'customer']);
        \Illuminate\Support\Facades\DB::table('assets')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'business_id' => $this->business->id, 'asset_type' => 'land',
            'code' => 'PL-003', 'name' => 'নদীর পাড়', 'ownership' => 'borga', 'owner_party_id' => $hasan->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $refusal = PartyRoles::closeRefusal($hasan, 'landlord');
        $this->assertNotNull($refusal);
        $this->assertSame('in_use', $refusal->reason);
        $this->assertStringContainsString('PL-003', $refusal->getMessage());
    }

    public function test_credit_limit_is_saved_from_bangla_digits_and_checked(): void
    {
        $karim = $this->party('করিম মিয়া', ['customer'], '+8801811000201');

        $this->put(route('panel.parties.update', $karim), [
            'name' => 'করিম মিয়া', 'mobile' => '01811000201', 'roles' => ['customer'], 'credit_limit' => '১০,০০০', 'credit_days' => '১৫',
        ])->assertSessionHasNoErrors();
        $karim = $karim->fresh();
        $this->assertSame(1000000, $karim->credit_limit_paisa);
        $this->assertSame(15, $karim->credit_days);

        $this->put(route('panel.parties.update', $karim), ['name' => 'করিম মিয়া', 'roles' => ['customer'], 'credit_limit' => '-১০০'])
            ->assertSessionHasErrors('credit_limit');
        $this->put(route('panel.parties.update', $karim), ['name' => 'করিম মিয়া', 'roles' => ['customer'], 'credit_days' => '400'])
            ->assertSessionHasErrors('credit_days');

        // AC-M10.06-01 figures: owes ৳9,000, a sale with ৳2,000 due → ৳11,000 over ৳10,000.
        $this->postEntry($this->day(10), '1100', '4090', 900000, $karim);
        $this->assertNull(CreditLimit::check($this->business, $karim->id, 100000, null, null, true));

        try {
            CreditLimit::check($this->business, $karim->id, 200000, null, null, true);
            $this->fail('A due over the limit without the key must be refused.');
        } catch (SalesException $e) {
            $this->assertSame('credit_limit_blocked', $e->reason);
            $this->assertStringContainsString('৳১১,০০০.০০', $e->userMessage());
        }

        // The owner may go over, but only with a reason of 3-200 letters.
        $ownerId = (string) $this->owner['user']->id;
        try {
            CreditLimit::check($this->business, $karim->id, 200000, $ownerId, 'ok', true);
            $this->fail('A two-letter reason must be refused.');
        } catch (SalesException $e) {
            $this->assertSame('credit_limit_reason_length', $e->reason);
        }

        $flag = CreditLimit::check($this->business, $karim->id, 200000, $ownerId, 'পুরনো ক্রেতা, হাটে শোধ দেবে', true);
        $this->assertSame(1100000, $flag['after_paisa']);
        $this->assertSame(1000000, $flag['limit_paisa']);
        $this->assertSame($ownerId, $flag['approved_by']);

        // Synced or app sales are never refused: they only carry the flag.
        $app = CreditLimit::check($this->business, $karim->id, 200000, null, null, false);
        $this->assertFalse($app['strict']);
    }

    public function test_dues_age_splits_by_age_and_marks_late(): void
    {
        $karim = $this->party('করিম মিয়া');
        $karim->forceFill(['credit_days' => 30])->save();
        $this->postEntry($this->day(95), '1100', '4090', 50000, $karim);
        $this->postEntry($this->day(45), '1100', '4090', 30000, $karim);
        $this->postEntry($this->day(5), '1100', '4090', 20000, $karim);

        $list = DuesAge::list((string) $this->business->id, $this->day(0));
        $row = $list['rows'][0];
        $this->assertSame(100000, $row['due']);
        $this->assertSame(['0_30' => 20000, '31_60' => 30000, '61_90' => 0, 'over_90' => 50000], $row['buckets']);
        $this->assertSame(95, $row['oldest_age']);
        $this->assertTrue($row['late']);

        $this->assertCount(0, DuesAge::list((string) $this->business->id, $this->day(0), ['61_90'])['rows']);
        $this->get(route('panel.parties.dues_age', ['bucket' => ['over_90']]))->assertOk()->assertSee('করিম মিয়া');
    }

    /** Batch 31 (M49.05): shared profit that was not paid out yet holds a member as his savings do. */
    public function test_a_member_with_shared_profit_to_be_paid_stays_a_member(): void
    {
        \App\Modules\Ledger\Support\SystemAccounts::ensure($this->business, '2210');
        $karim = $this->party('করিম মিয়া', ['member', 'customer']);
        $this->assertNull(PartyRoles::closeRefusal($karim, 'member'));
        Posting::post($this->business, '2026-07-01', [['account' => '3010', 'debit' => 500_00], ['account' => '2210', 'credit' => 500_00, 'party_id' => (string) $karim->getKey()]], ['type' => 'test', 'id' => uniqid()], memo: 'পরীক্ষা');
        $this->assertNotNull(PartyRoles::closeRefusal($karim->fresh(), 'member'));
    }
}
