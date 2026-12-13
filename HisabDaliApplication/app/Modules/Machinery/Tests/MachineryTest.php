<?php

namespace App\Modules\Machinery\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Machinery\Models\MachineCost;
use App\Modules\Machinery\Models\MachineUse;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M07.04 machinery: a hire in posts the charge to its work's expense with
 * the paid part from cash and the rest owed to the owner; hire out needs
 * "rents out"; own use posts nothing; a fuel cost posts to 5180 with the
 * machine; paid above the total is refused; cancel reverses. Written by
 * hand, not run yet (no vendor/ in the build box). Needs the agri.labor
 * permission rows (SHARED CHANGES) in place.
 */
class MachineryTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Party $babul;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->business = $this->signInOwner('farm')['business'];
        BusinessModule::query()->updateOrCreate(
            ['business_id' => $this->business->getKey(), 'module' => 'M07'],
            ['enabled' => true],
        );

        $this->babul = Party::withoutGlobalScope('business')->forceCreate([
            'business_id' => $this->business->getKey(),
            'name' => 'বাবুল মিয়া',
            'mobile' => '+8801811000301',
            'village' => 'কলমা',
        ]);
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')
            ->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    private function net(string $code, array $where = []): int
    {
        $query = JournalLine::withoutGlobalScope('business')
            ->where('business_id', $this->business->getKey())
            ->where('account_id', $this->account($code))
            ->where($where);

        return (int) (clone $query)->sum('debit') - (int) $query->sum('credit');
    }

    private function machine(string $name, string $kind, bool $rentsOut): Asset
    {
        return AssetRegister::create('machine', ['name' => $name, 'ownership' => 'own'], ['machine_kind' => $kind, 'rents_out' => $rentsOut], $this->business);
    }

    private function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    private function hireIn(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.machine_uses.store'), [
            'use_kind' => 'hire_in',
            'used_on' => $this->today(),
            'party_id' => $this->babul->getKey(),
            'work_kind' => 'tilling',
            'work' => 'ট্রাক্টরে চাষ',
            'hours' => '৩',
            'charge_basis' => 'hour',
            'rate' => '৮০০',
            'paid_amount' => '১,০০০',
            'payment_account_id' => $this->account('1010'),
            'confirm' => '1',
            ...$changes,
        ]);
    }

    public function test_a_hire_in_posts_tilling_against_cash_and_the_owner(): void
    {
        $this->hireIn()->assertSessionHasNoErrors()->assertRedirect();

        $use = MachineUse::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(240000, (int) $use->amount_paisa);
        $this->assertSame(100000, (int) $use->paid_paisa);
        $this->assertSame('5160', $use->charge_account_code);

        $this->assertSame(240000, $this->net('5160'));
        $this->assertSame(-100000, $this->net('1010'));
        $this->assertSame(-140000, $this->net('2010', ['party_id' => $this->babul->getKey()]));
        $this->assertTrue($this->babul->roles()->where('role_key', 'supplier')->exists());
    }

    public function test_a_hire_in_without_a_crop_cycle_asks_first(): void
    {
        $this->hireIn(['confirm' => null])->assertSessionHas('use_warning');
        $this->assertSame(0, MachineUse::withoutGlobalScope('business')->count());
    }

    public function test_paid_above_the_total_is_refused(): void
    {
        $this->hireIn(['paid_amount' => '৩,০০০']);

        $this->assertSame(0, MachineUse::withoutGlobalScope('business')->count());
        $this->assertSame(0, $this->net('5160'));
    }

    public function test_hire_out_needs_the_machine_to_be_rented_out(): void
    {
        $tiller = $this->machine('পাওয়ার টিলার', 'power_tiller', false);

        $this->post(route('panel.machine_uses.store'), [
            'use_kind' => 'hire_out',
            'used_on' => $this->today(),
            'asset_id' => $tiller->getKey(),
            'party_id' => $this->babul->getKey(),
            'work_kind' => 'tilling',
            'hours' => '2',
            'charge_basis' => 'hour',
            'rate' => '700',
            'paid_amount' => '0',
        ])->assertSessionHasErrors('asset_id');

        $this->assertSame(0, MachineUse::withoutGlobalScope('business')->count());
    }

    public function test_own_use_posts_nothing(): void
    {
        $pump = $this->machine('সেচ পাম্প', 'pump', true);

        $this->post(route('panel.machine_uses.store'), [
            'use_kind' => 'own_use',
            'used_on' => $this->today(),
            'asset_id' => $pump->getKey(),
            'work_kind' => 'irrigation',
            'hours' => '৫',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $use = MachineUse::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(0, (int) $use->amount_paisa);
        $this->assertFalse(JournalEntry::withoutGlobalScope('business')->where('source_id', $use->getKey())->exists());
        $this->get(route('panel.machines.show', $pump))->assertOk()->assertSee('সেচ পাম্প');
    }

    public function test_a_fuel_cost_posts_to_fuel_with_the_machine(): void
    {
        $tiller = $this->machine('পাওয়ার টিলার', 'power_tiller', true);

        $this->post(route('panel.machine_costs.store'), [
            'asset_id' => $tiller->getKey(),
            'cost_kind' => 'fuel',
            'spent_on' => $this->today(),
            'work' => 'ডিজেল',
            'qty' => '৫',
            'amount' => '৪৫০',
            'paid_amount' => '৪৫০',
            'payment_account_id' => $this->account('1010'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.machines.show', $tiller));

        $cost = MachineCost::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame('5180', $cost->account_code);
        $this->assertSame(45000, $this->net('5180', ['asset_id' => $tiller->getKey()]));
        $this->assertSame(-45000, $this->net('1010'));
    }

    public function test_cancelling_a_hire_reverses_it(): void
    {
        $this->hireIn()->assertSessionHasNoErrors();
        $use = MachineUse::withoutGlobalScope('business')->firstOrFail();

        $this->post(route('panel.machine_uses.cancel', $use), ['reason' => 'ভুল মালিকের নামে লেখা'])
            ->assertSessionHasNoErrors();

        $this->assertSame(MachineUse::CANCELLED, $use->fresh()->status);
        $this->assertSame(0, $this->net('5160'));
        $this->assertSame(0, $this->net('2010', ['party_id' => $this->babul->getKey()]));
    }
}
