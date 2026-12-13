<?php

namespace App\Modules\Assets\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M33.01 Asset register: add with type fields, cost as information only
 * (BR-M33.01-04), rules, close with reason, restore, delete only when free.
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class AssetTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->owner = $this->signInOwner('farm');
    }

    private function add(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.assets.store'), array_replace_recursive([
            'asset_type' => 'machine',
            'name' => 'পাওয়ার টিলার',
            'ownership' => 'own',
            'purchase_date' => '2024-11-20',
            'purchase_cost' => '১,৮৫,০০০',
            'attributes' => ['machine_kind' => 'power_tiller', 'horsepower' => '১২'],
        ], $changes));
    }

    private function asset(string $name): Asset
    {
        return Asset::withoutGlobalScope('business')->where('name', $name)->firstOrFail();
    }

    public function test_add_a_machine_with_cost_kept_as_information_only(): void
    {
        $this->add()->assertSessionHasNoErrors()->assertRedirect();

        $asset = $this->asset('পাওয়ার টিলার');
        $this->assertSame('MC-001', $asset->code);
        $this->assertSame('machine', $asset->asset_type);
        $this->assertSame(18500000, (int) $asset->purchase_cost_paisa);
        $this->assertSame('power_tiller', $asset->typeAttribute('machine_kind'));
        $this->assertSame((string) $this->owner['business']->getKey(), (string) $asset->business_id);

        // BR-M33.01-04: nothing goes to the books.
        if (Schema::hasTable('journal_lines')) {
            $this->assertSame(0, DB::table('journal_lines')->count());
        }
        $this->assertTrue(AuditLog::query()->where('event', 'core.asset.asset.created')->exists());

        $this->get(route('panel.assets.show', $asset))->assertOk()->assertSee('MC-001');
        $this->get(route('panel.assets.index', ['type' => 'machine']))->assertOk()->assertSee('পাওয়ার টিলার');
    }

    public function test_the_second_asset_of_a_type_gets_the_next_code(): void
    {
        $this->add();
        $this->add(['name' => 'সেচ পাম্প', 'attributes' => ['machine_kind' => 'pump']]);

        $this->assertSame('MC-002', $this->asset('সেচ পাম্প')->code);
    }

    public function test_the_same_name_in_the_same_type_is_refused(): void
    {
        $this->add();
        $this->add()->assertSessionHasErrors('name');
        $this->assertSame(1, Asset::withoutGlobalScope('business')->count());
    }

    public function test_a_hired_asset_needs_the_party_and_drops_the_cost(): void
    {
        $this->add(['ownership' => 'hired'])->assertSessionHasErrors('owner_party_id');

        $party = new Party(['name' => 'জামাল হক']);
        $party->save();
        $party->roles()->create(['role_key' => 'supplier']);

        $this->add(['ownership' => 'hired', 'owner_party_id' => $party->getKey()])->assertSessionHasNoErrors();
        $asset = $this->asset('পাওয়ার টিলার');
        $this->assertSame((string) $party->getKey(), (string) $asset->owner_party_id);
        $this->assertNull($asset->purchase_cost_paisa);
    }

    public function test_land_is_added_on_the_plot_pages(): void
    {
        $this->get(route('panel.assets.create', ['type' => 'land']))->assertRedirect(route('panel.plots.create'));
        $this->add(['asset_type' => 'land'])->assertSessionHasErrors('asset_type');
    }

    public function test_selling_needs_a_reason_and_restore_brings_it_back(): void
    {
        $this->add();
        $asset = $this->asset('পাওয়ার টিলার');

        $this->post(route('panel.assets.status', $asset), ['status' => 'sold'])->assertSessionHasErrors('reason');

        $this->post(route('panel.assets.status', $asset), ['status' => 'sold', 'reason' => 'পুরনো হয়ে গেছে, বিক্রি করেছি'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $asset->refresh();
        $this->assertSame('sold', $asset->status);
        $this->assertSame('পুরনো হয়ে গেছে, বিক্রি করেছি', $asset->status_reason);
        $this->assertTrue(AuditLog::query()->where('event', 'core.asset.asset.sold')->exists());

        $this->post(route('panel.assets.restore', $asset))->assertRedirect();
        $this->assertSame('active', $asset->refresh()->status);
    }

    public function test_an_asset_with_papers_cannot_be_deleted_but_a_free_one_can(): void
    {
        Storage::fake('local');
        $this->add();
        $this->add(['name' => 'সেচ পাম্প', 'attributes' => ['machine_kind' => 'pump']]);
        $tiller = $this->asset('পাওয়ার টিলার');
        $pump = $this->asset('সেচ পাম্প');

        DocumentStore::store(UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'), $tiller, ['kind' => 'other', 'title' => 'কেনার রসিদ'], CurrentBusiness::get() ?? $this->owner['business']);

        $this->delete(route('panel.assets.destroy', $tiller))->assertSessionHas('error', __('assets.delete_blocked'));
        $this->assertNotNull(Asset::withoutGlobalScope('business')->find($tiller->getKey()));

        $this->delete(route('panel.assets.destroy', $pump))->assertRedirect(route('panel.assets.index'));
        $this->assertNull(Asset::withoutGlobalScope('business')->find($pump->getKey()));
        $this->assertTrue(AuditLog::query()->where('event', 'core.asset.asset.deleted')->exists());
    }

    public function test_another_business_cannot_see_the_asset(): void
    {
        $this->add();
        $asset = $this->asset('পাওয়ার টিলার');

        $this->signInOwner('farm');
        $this->get(route('panel.assets.show', $asset))->assertNotFound();
        $this->delete(route('panel.assets.destroy', $asset))->assertNotFound();
    }

    public function test_data_entry_may_add_but_not_delete(): void
    {
        $this->add();
        $asset = $this->asset('পাওয়ার টিলার');

        $this->signInStaff($this->owner['business'], 'data_entry');
        $this->get(route('panel.assets.index'))->assertOk();
        $this->delete(route('panel.assets.destroy', $asset))->assertForbidden();
    }
}
