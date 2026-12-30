<?php

namespace App\Modules\Addresses\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Addresses\Models\UserAddress;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\ServiceProviders\Tests\ProviderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M03.10 Saved addresses: pages, one default, the limit, only one's own,
 * the audit log without the address line, the app's JSON, remember() from
 * the checkout, and what happens to them on export and account deletion.
 * Added by hand (batch 13).
 */
class AddressesTest extends TestCase
{
    use LocationTree;
    use ProviderTestSetup, RefreshDatabase;

    private User $rahim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->rahim = User::factory()->create(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->actingAs($this->rahim);
    }

    /** @param array<string, mixed> $over */
    private function form(array $over = []): array
    {
        return array_replace(['label' => 'বাসা', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => 'বাড়ি ১২, কলেজ রোড'], $over);
    }

    private function shop(): UserAddress
    {
        return Addresses::create($this->rahim, ['label' => 'দোকান', 'district' => 'naogaon', 'upazila' => 'নওগাঁ সদর', 'address_line' => 'বাজার রোড, পুরাতন বাসস্ট্যান্ড']);
    }

    public function test_a_visitor_has_none_and_must_sign_in(): void
    {
        auth()->logout();
        $this->assertSame([], Addresses::of(null));
        $this->get(route('account.addresses.index'))->assertRedirect(route('login'));
    }

    public function test_the_first_is_the_default_and_a_new_one_starts_from_the_persons_area(): void
    {
        $this->get(route('account.addresses.index'))->assertOk()->assertSee(__('addresses.empty'));
        $this->get(route('account.addresses.create'))->assertOk()->assertSee('<option value="সাভার" selected', false)->assertSee(__('addresses.first_is_default'));

        $this->post(route('account.addresses.store'), $this->form())->assertRedirect(route('account.addresses.index'))->assertSessionHasNoErrors();
        $home = UserAddress::sole();
        $this->assertTrue($home->is_default);
        $this->assertSame((string) $this->rahim->id, (string) $home->user_id);

        $this->post(route('account.addresses.store'), $this->form(['label' => 'দোকান', 'district' => 'naogaon', 'upazila' => 'নওগাঁ সদর', 'address_line' => 'বাজার রোড']))->assertSessionHasNoErrors();
        $this->assertSame([true, false], array_column(Addresses::of($this->rahim), 'default'));
        $this->assertSame(['bn' => 'বাসা', 'en' => 'Home'], Addresses::of($this->rahim)[0]['label']);

        $this->get(route('account.addresses.index'))->assertOk()->assertSee('কলেজ রোড')->assertSee('বাজার রোড');
        $this->get(route('account.home'))->assertOk()->assertSee('কলেজ রোড')->assertSee(route('account.addresses.index'));
    }

    public function test_every_name_of_the_list_can_be_picked(): void
    {
        // Batch 22: "য়" and "ড়" stand in the list in one sign or in two; both must be taken as they are.
        foreach (['Kaliakair' => 'gazipur', 'Bogura Sadar' => 'bogura', 'Tongibari' => 'munshiganj'] as $en => $district) {
            $name = collect(\App\Support\Site\Upazilas::of($district))->firstWhere(1, $en)[0] ?? \App\Support\Site\Upazilas::names($district)[0];
            $this->post(route('account.addresses.store'), $this->form(['label' => $en, 'district' => $district, 'upazila' => $name]))->assertSessionHasNoErrors();
        }
        $this->assertSame(3, UserAddress::query()->count());
    }

    public function test_an_upazila_of_another_district_or_a_short_line_is_refused(): void
    {
        $this->post(route('account.addresses.store'), $this->form(['district' => 'rajshahi', 'upazila' => 'মিরপুর']))
            ->assertSessionHasErrors(['upazila' => __('location.upazila_invalid')]);
        $this->post(route('account.addresses.store'), $this->form(['address_line' => 'বাসা']))->assertSessionHasErrors('address_line');
        $this->post(route('account.addresses.store'), $this->form(['label' => str_repeat('ক', 31)]))->assertSessionHasErrors('label');
        $this->assertSame(0, UserAddress::count());
    }

    public function test_change_make_default_and_delete_keep_one_default(): void
    {
        $this->post(route('account.addresses.store'), $this->form());
        $home = UserAddress::sole();
        $shop = $this->shop();

        $this->get(route('account.addresses.edit', $shop))->assertOk()->assertSee('পুরাতন বাসস্ট্যান্ড');
        $this->put(route('account.addresses.update', $shop), $this->form(['label' => 'গুদাম', 'is_default' => '1']))->assertRedirect(route('account.addresses.index'));
        $this->assertTrue($shop->refresh()->is_default);
        $this->assertFalse($home->refresh()->is_default);
        $this->assertSame('গুদাম', $shop->label);

        $this->post(route('account.addresses.default', $home))->assertRedirect();
        $this->assertTrue($home->refresh()->is_default);

        // The default goes: the newest one left takes its place.
        $this->delete(route('account.addresses.destroy', $home))->assertRedirect();
        $this->assertSame([(string) $shop->id], UserAddress::where('is_default', true)->pluck('id')->all());
    }

    public function test_only_ones_own(): void
    {
        $other = User::factory()->create();
        $theirs = Addresses::create($other, $this->form());

        $this->get(route('account.addresses.edit', $theirs))->assertNotFound();
        $this->put(route('account.addresses.update', $theirs), $this->form())->assertNotFound();
        $this->post(route('account.addresses.default', $theirs))->assertNotFound();
        $this->delete(route('account.addresses.destroy', $theirs))->assertNotFound();
        $this->patchJson(route('account.api.addresses_update', $theirs), ['label' => 'x'])->assertNotFound();
        $this->deleteJson(route('account.api.addresses_destroy', $theirs))->assertNotFound();
        $this->assertSame(1, UserAddress::count());
        $this->assertSame([], Addresses::of($this->rahim));
    }

    public function test_the_limit_is_a_setting(): void
    {
        config(['hisabdali.addresses.max' => 1]);
        $this->post(route('account.addresses.store'), $this->form());
        $this->get(route('account.addresses.create'))->assertRedirect(route('account.addresses.index'));
        $this->post(route('account.addresses.store'), $this->form(['address_line' => 'আরেকটা জায়গা']))->assertRedirect()->assertSessionHas('error');
        Addresses::remember($this->rahim, 'dhaka', 'সাভার', 'আরেকটা জায়গা');
        $this->assertSame(1, UserAddress::count());
    }

    public function test_remember_saves_a_new_one_once_and_never_fails(): void
    {
        Addresses::remember($this->rahim, 'dhaka', 'সাভার', 'বাড়ি ১২, কলেজ রোড');
        Addresses::remember($this->rahim, 'dhaka', 'সাভার', '  বাড়ি 12  কলেজ রোড ');
        Addresses::remember($this->rahim, 'dhaka', 'মিরপুর নেই', 'বাড়ি ১২, কলেজ রোড');
        Addresses::remember($this->rahim, 'dhaka', 'সাভার', 'বা');
        $this->assertSame(['বাসা'], UserAddress::pluck('label')->all());

        Addresses::remember($this->rahim, 'dhaka', 'ধামরাই', 'বাড়ি ১২, কলেজ রোড');
        Addresses::remember($this->rahim, 'naogaon', 'নওগাঁ সদর', 'বাজার রোড', 'দোকান');
        $all = Addresses::of($this->rahim);
        $this->assertSame('বাসা', $all[0]['label']['bn']);
        $this->assertEqualsCanonicalizing(['বাসা', 'ঠিকানা ২', 'দোকান'], array_column(array_column($all, 'label'), 'bn'));
    }

    public function test_the_audit_log_never_holds_the_address_line(): void
    {
        $this->post(route('account.addresses.store'), $this->form());
        $home = UserAddress::sole();
        $this->put(route('account.addresses.update', $home), $this->form(['address_line' => 'বাড়ি ৯৯, নতুন রাস্তা']));
        $this->delete(route('account.addresses.destroy', $home));

        $logs = AuditLog::query()->where('event', 'like', 'core.user.address.%')->get();
        $this->assertEqualsCanonicalizing(['core.user.address.created', 'core.user.address.updated', 'core.user.address.deleted'], $logs->pluck('event')->all());

        foreach ($logs as $log) {
            $this->assertNull($log->business_id);
            $text = json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE).json_encode([$log->changes, $log->meta], JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('কলেজ রোড', $text);
            $this->assertStringNotContainsString('নতুন রাস্তা', $text);
        }
    }

    public function test_the_app_reads_and_writes_them_as_json(): void
    {
        $id = $this->postJson(route('account.api.addresses_store'), $this->form())->assertCreated()->assertJsonPath('is_default', true)->assertJsonPath('label_en', 'Home')->json('id');
        $this->postJson(route('account.api.addresses_store'), $this->form(['upazila' => 'নেই']))->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')->assertJsonPath('error.fields.upazila', __('location.upazila_invalid'));

        $this->patchJson(route('account.api.addresses_update', $id), ['label' => 'অফিস'])->assertOk()->assertJsonPath('label', 'অফিস')->assertJsonPath('address_line', 'বাড়ি ১২, কলেজ রোড');
        // A new district without its upazila would leave a place that is not there.
        $this->patchJson(route('account.api.addresses_update', $id), ['district' => 'naogaon'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['upazila']]]);
        $this->getJson(route('account.api.addresses'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.max', 10);
        $this->deleteJson(route('account.api.addresses_destroy', $id))->assertNoContent();
        $this->assertSame(0, UserAddress::count());
    }

    public function test_booking_starts_from_the_default_address(): void
    {
        Addresses::create($this->rahim, $this->form());
        // Real services and providers since batch 22 (M81).
        $this->provider([[$this->serviceItem('ac-wash'), [800, 1000]]]);
        $this->get(route('services.book', 'ac-wash'))->assertOk()->assertSee('কলেজ রোড')->assertDontSee('মিরপুর ১০');
    }

    public function test_they_are_in_the_persons_own_export_and_go_with_the_account(): void
    {
        Addresses::create($this->rahim, $this->form());
        Addresses::create($other = User::factory()->create(), $this->form());

        $set = collect(ExportSets::personal($this->rahim))->firstWhere('key', 'addresses');
        $this->assertSame(1, $set['query']->count());

        $request = AccountDeletion::request($this->rahim, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([(string) $other->id], UserAddress::pluck('user_id')->map(fn ($id) => (string) $id)->all());
        $this->assertSame(DeletionRequest::COMPLETED, $request->refresh()->status);
    }

    /** Batch 50: a form puts the upazila of a saved address into its list, where only the name of today stands. */
    public function test_an_address_under_a_former_name_of_its_upazila(): void
    {
        $tree = $this->locationTree();
        $user = \App\Models\User::factory()->create();
        Addresses::create($user, ['label' => 'বাড়ি', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => 'বাড়ি ৫, কলেজ রোড']);
        $tree['savar']->update(['name_bn' => 'সাভার মহানগর']);
        $this->assertSame('সাভার মহানগর', Addresses::of($user)[0]['upazila']);
        Addresses::remember($user, 'dhaka', 'সাভার মহানগর', 'বাড়ি ৫, কলেজ রোড');
        $this->assertCount(1, Addresses::of($user));
    }
}
