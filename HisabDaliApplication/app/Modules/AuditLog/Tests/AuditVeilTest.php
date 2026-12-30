<?php

namespace App\Modules\AuditLog\Tests;

use App\Models\Role;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Permissions;
use App\Support\Audit\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The change log names nobody in a line about a thing whose list the reader may not open. Added by hand (batch 51). */
class AuditVeilTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_line_about_a_wage_names_nobody_to_who_may_not_see_wages(): void
    {
        $this->withoutVite();
        $business = $this->signInOwner('bakery')['business'];
        $party = new Party(['name' => 'করিম কারিগর']);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        foreach (['commerce.bakery.wage.written' => 'মজুরি লেখা: করিম কারিগর', 'hr.payroll.typed' => 'বেতন বদল: করিম কারিগর', 'core.party.party.updated' => 'পার্টি বদল: রহিম স্টোর'] as $event => $words) {
            Audit::record($event, $party, summary: $words, changes: ['name' => ['x', $words]], meta: ['reason' => $words], business: $business);
        }
        $this->get(route('panel.audit_log.index', ['q' => 'করিম কারিগর']))->assertOk()->assertSee('মজুরি লেখা: করিম কারিগর');

        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', 'manager')->firstOrFail();
        $role->syncPermissions(array_values(array_diff(Permissions::templates()['manager'], ['commerce.bakery.wage.view', 'hr.salary.view'])));
        $this->signInStaff($business, 'manager');
        $page = $this->get(route('panel.audit_log.index'))->assertOk()->assertSee(__('payroll.hidden_person'));
        $page->assertDontSee('মজুরি লেখা: করিম')->assertDontSee('বেতন বদল: করিম')->assertSee('রহিম স্টোর');
        $this->get(route('panel.audit_log.index', ['q' => 'মজুরি লেখা']))->assertOk()->assertDontSee(__('payroll.hidden_person'));
        foreach (\App\Models\AuditLog::query()->where('event', '!=', 'core.party.party.updated')->pluck('id') as $id) {
            $this->get(route('panel.audit_log.show', $id))->assertOk()->assertDontSee('করিম কারিগর');
        }
    }

    public function test_an_event_with_more_parts_goes_by_the_longest_key_that_fits(): void
    {
        $this->withoutVite();
        $business = $this->signInOwner('dairy')['business'];
        $words = ['agri.livestock.milk.customer.created' => 'দুধের গ্রাহক: করিম', 'agri.livestock.milk.bill.undone' => 'দুধের বিল: করিম', 'service.garage.mechanic.commission_back' => 'কমিশন ফেরত: করিম'];
        foreach ($words as $event => $said) {
            Audit::record($event, $business, summary: $said, business: $business);
        }
        $role = Role::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', 'manager')->firstOrFail();
        $see = function (array $without) use ($business, $role) {
            $role->syncPermissions(array_values(array_diff(Permissions::templates()['manager'], $without)));
            $this->signInStaff($business, 'manager');

            return $this->get(route('panel.audit_log.index'))->assertOk();
        };
        $see(['agri.livestock.milk.view', 'service.garage.wage.view'])->assertDontSee('করিম')->assertSee(__('payroll.hidden_person'));
        $this->get(route('panel.audit_log.index', ['q' => 'দুধের']))->assertOk()->assertDontSee(__('payroll.hidden_person'));
        $see([])->assertSee('দুধের গ্রাহক: করিম')->assertSee('দুধের বিল: করিম');
    }
}
