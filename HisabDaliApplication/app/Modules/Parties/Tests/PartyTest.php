<?php

namespace App\Modules\Parties\Tests;

use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M10.01 Parties and dues: list, add with roles and earlier balance, rules, archive, delete. */
class PartyTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->owner = $this->signInOwner();
    }

    private function add(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.parties.store'), array_replace([
            'name' => 'নাসির পাইকার', 'mobile' => '01811000101', 'village' => 'সাভার', 'roles' => ['customer'],
        ], $changes));
    }

    private function party(string $name): Party
    {
        return Party::withoutGlobalScope('business')->where('name', $name)->firstOrFail();
    }

    public function test_add_a_party_with_roles_and_an_earlier_balance_in_bangla_digits(): void
    {
        $this->add(['mobile' => '০১৮১১০০০১০১', 'roles' => ['customer', 'supplier'], 'opening_side' => 'receive', 'opening_amount' => '৩০০০'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $party = $this->party('নাসির পাইকার');
        $this->assertSame('+8801811000101', $party->mobile);
        $this->assertSame(['customer', 'supplier'], $party->roleKeys());
        $this->assertEquals(3000.0, $party->balance());
        $this->assertSame(now('Asia/Dhaka')->toDateString(), $party->opening_date->toDateString());
        $this->assertSame('পুরনো খাতা থেকে', $party->opening_note);
    }

    public function test_the_list_shows_totals_and_filters(): void
    {
        $this->add(['opening_side' => 'receive', 'opening_amount' => '3000']);
        $this->add(['name' => 'বাদল এন্টারপ্রাইজ', 'mobile' => '01811000105', 'roles' => ['supplier'], 'opening_side' => 'pay', 'opening_amount' => '12500']);

        $this->get(route('panel.parties.index'))->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['receive'] == 3000 && $t['pay'] == 12500 && $t['count'] === 2);
        $this->get(route('panel.parties.index', ['role' => 'supplier']))->assertSee('বাদল এন্টারপ্রাইজ')->assertDontSee('নাসির পাইকার');
        $this->get(route('panel.parties.index', ['filter' => 'receive']))->assertSee('নাসির পাইকার')->assertDontSee('বাদল এন্টারপ্রাইজ');
        $this->get(route('panel.parties.index', ['q' => '০১০৫']))->assertSee('বাদল এন্টারপ্রাইজ')->assertDontSee('নাসির পাইকার');
    }

    public function test_rules_name_role_side_date_and_same_number(): void
    {
        $this->add(['name' => 'নাসির ১২', 'roles' => []])->assertSessionHasErrors(['name', 'roles']);
        $this->add(['opening_amount' => '500'])->assertSessionHasErrors('opening_side');
        $this->add(['opening_side' => 'pay', 'opening_amount' => '500', 'opening_date' => now('Asia/Dhaka')->addDay()->toDateString()])->assertSessionHasErrors('opening_date');
        $this->add(['roles' => ['worker']])->assertSessionHasErrors('roles.0'); // a retail shop has no labour module

        $this->add()->assertSessionHasNoErrors();
        $this->add(['name' => 'অন্য কেউ'])->assertSessionHasErrors('mobile');
        $this->assertStringContainsString('নাসির পাইকার', session('errors')->first('mobile'));
    }

    public function test_edit_changes_details_and_roles_but_not_the_earlier_balance(): void
    {
        $this->add(['opening_side' => 'receive', 'opening_amount' => '3000']);
        $party = $this->party('নাসির পাইকার');

        $this->put(route('panel.parties.update', $party), ['name' => 'নাসির উদ্দিন', 'roles' => ['supplier'], 'opening_amount' => '1'])
            ->assertSessionHasNoErrors();

        $party->refresh()->load('roles');
        $this->assertSame('নাসির উদ্দিন', $party->name);
        $this->assertSame(['supplier'], $party->roleKeys());
        $this->assertEquals(3000.0, $party->balance());
    }

    public function test_archive_needs_a_zero_due_and_delete_is_owner_only(): void
    {
        $this->add(['opening_side' => 'receive', 'opening_amount' => '3000']);
        $this->add(['name' => 'মিনা বেগম', 'mobile' => '']);
        $due = $this->party('নাসির পাইকার');
        $clear = $this->party('মিনা বেগম');

        $this->post(route('panel.parties.archive', $due))->assertSessionHas('error');
        $this->post(route('panel.parties.archive', $clear))->assertSessionHas('success');
        $this->assertTrue($clear->fresh()->isArchived());
        $this->post(route('panel.parties.restore', $clear))->assertSessionHas('success');

        $this->delete(route('panel.parties.destroy', $due))->assertSessionHas('error');

        $this->signInStaff($this->owner['business'], 'manager');
        $this->delete(route('panel.parties.destroy', $clear))->assertForbidden();
    }

    public function test_another_business_cannot_see_the_party(): void
    {
        $this->add();
        $party = $this->party('নাসির পাইকার');

        $this->signInOwner();
        $this->get(route('panel.parties.show', $party))->assertNotFound();
    }
}
