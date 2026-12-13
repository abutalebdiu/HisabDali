<?php

namespace App\Modules\Business\Tests;

use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M02.01 Business details: view, edit, settings, fixed type, unique name per owner. */
class BusinessProfileTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->owner = $this->signInOwner();
    }

    private function save(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->put(route('panel.business.update'), array_replace([
            'name' => 'রহিম স্টোর', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'বাজার রোড',
            'document_language' => 'bn', 'reversal_needs_owner_approval' => '1', 'low_stock_alert' => '0',
        ], $changes));
    }

    public function test_the_owner_sees_the_details_and_defaults(): void
    {
        $this->get(route('panel.business.show'))->assertOk()->assertSee('পরীক্ষার দোকান');
        $business = $this->owner['business']->fresh();
        $this->assertSame('bn', $business->setting('document_language'));
        $this->assertFalse($business->setting('reversal_needs_owner_approval'));
        $this->assertTrue($business->setting('low_stock_alert'));
    }

    public function test_the_owner_saves_details_and_settings_with_bangla_digits(): void
    {
        $this->save(['lat' => '২৩.৮৫', 'lng' => '৯০.২৬'])->assertRedirect(route('panel.business.show'))->assertSessionHasNoErrors();

        $business = $this->owner['business']->fresh();
        $this->assertSame('রহিম স্টোর', $business->name);
        $this->assertEquals(23.85, (float) $business->lat);
        $this->assertTrue($business->setting('reversal_needs_owner_approval'));
        $this->assertFalse($business->setting('low_stock_alert'));
    }

    public function test_the_type_cannot_be_changed(): void
    {
        $this->save(['type' => 'farm'])->assertSessionHasNoErrors();
        $this->assertSame('retail', $this->owner['business']->fresh()->type);
    }

    public function test_the_name_must_be_unique_among_the_owners_businesses(): void
    {
        BusinessSetup::create($this->owner['user'], ['name' => 'Rahim  Store', 'type' => 'farm', 'district' => 'dhaka', 'upazila' => 'সাভার']);

        $this->save(['name' => 'rahim store'])->assertSessionHasErrors('name');
        $this->save(['name' => 'রহিম খামার'])->assertSessionHasNoErrors();
    }

    public function test_bad_values_are_refused(): void
    {
        $this->save(['name' => 'ক', 'district' => 'nowhere', 'lat' => '50', 'lng' => '', 'document_language' => 'fr'])
            ->assertSessionHasErrors(['name', 'district', 'lat', 'document_language']);
    }

    public function test_staff_without_the_permission_cannot_edit(): void
    {
        $this->signInStaff($this->owner['business'], 'viewer');

        $this->get(route('panel.business.show'))->assertOk();
        $this->get(route('panel.business.edit'))->assertForbidden();
        $this->save()->assertForbidden();
    }
}
