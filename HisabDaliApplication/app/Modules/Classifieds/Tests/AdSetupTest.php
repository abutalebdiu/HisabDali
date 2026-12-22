<?php

namespace App\Modules\Classifieds\Tests;

use App\Modules\Classifieds\Database\Seeders\AdCategorySeeder;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdConditionSet;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Models\AdModel;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\Classifieds\Support\OptionLines;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.01 The starting lists hold together, a sub-category follows the one above, and what ads use stays. Added by hand (batch 19). */
class AdSetupTest extends TestCase
{
    use AdTestSetup;

    public function test_the_starting_lists_hold_together_and_running_again_changes_nothing(): void
    {
        $this->assertSame(14, AdCategory::query()->whereNull('parent_id')->count());
        $this->assertGreaterThan(50, AdCategory::query()->whereNotNull('parent_id')->count());

        foreach (AdConditionSet::query()->get() as $set) {
            $this->assertNull(OptionLines::problem($set->choices), $set->key);
        }

        foreach (AdField::query()->get() as $field) {
            $this->assertNull($field->type === 'choice' ? OptionLines::problem($field->choices) : null, $field->key);
            $this->assertSame($field->type === 'choice', $field->choiceList() !== [], $field->key);
        }

        // No key stands both in a category and above it, and every known fact of a model fits its field.
        foreach (AdCategory::query()->with('parent')->get() as $category) {
            $keys = AdTree::fields($category)->pluck('key')->all();
            $this->assertSame($keys, array_values(array_unique($keys)), $category->key);
        }
        foreach (AdModel::query()->with('brand.category.parent')->get() as $model) {
            $fields = AdTree::fields($model->brand->category)->keyBy('key');
            foreach ((array) $model->specs as $key => $value) {
                $this->assertTrue(isset($fields[$key]) && \App\Modules\Classifieds\Support\AdCheck::fits($fields[$key], (string) $value), $model->name.' '.$key);
            }
        }

        // What an admin took away or changed does not come back.
        AdBrand::query()->where('name_en', 'Runner')->delete();
        AdCategory::query()->where('key', 'books')->update(['name_bn' => 'বইপত্র']);
        $before = [AdCategory::query()->count(), AdField::query()->count(), AdBrand::query()->count(), AdModel::query()->count()];
        $this->seed(AdCategorySeeder::class);
        $this->assertSame($before, [AdCategory::query()->count(), AdField::query()->count(), AdBrand::query()->count(), AdModel::query()->count()]);
        $this->assertSame('বইপত্র', $this->kind('books')->name_bn);
    }

    public function test_a_sub_category_follows_the_one_above_where_it_is_empty(): void
    {
        $land = AdTree::pick('sale_land');
        $this->assertSame([[], ['total'], 3, 'property', 'goods'], [AdTree::conditions($land), AdTree::priceTypes($land), AdTree::minPhotos($land), AdTree::group($land), AdTree::kind($land)]);
        $this->assertSame(['per_month'], AdTree::priceTypes(AdTree::pick('rent_homes')));
        $this->assertSame(['new_built', 'old', 'building'], array_keys(AdTree::conditions(AdTree::pick('rent_homes'))));
        $this->assertSame(['new', 'used_abroad', 'used_here'], array_keys(AdTree::conditions(AdTree::pick('cars'))));
        $this->assertSame(['service', 'services', []], [AdTree::kind(AdTree::pick('tuition')), AdTree::group(AdTree::pick('tuition')), AdTree::conditions(AdTree::pick('tuition'))]);
        // The sample pages still link with their own words.
        $this->assertSame(['home', 'farm'], [AdTree::pick('household')->key, AdTree::pick('farm-tools')->key]);
    }

    public function test_the_admin_builds_a_category_with_fields_and_a_model_with_facts(): void
    {
        $this->signInAdmin();
        $this->post(route('admin.ad_categories.store'), ['key' => 'boats', 'name_bn' => 'নৌকা', 'name_en' => 'Boats', 'parent_id' => $this->kind('vehicles')->getKey(), 'kind' => 'service', 'sort' => '৯০', 'is_active' => '1', 'words' => 'নৌকা, boat'])->assertSessionHasNoErrors();
        $boats = $this->kind('boats');
        $this->assertSame(['goods', 90], [$boats->kind, $boats->sort]);
        // Only two levels.
        $this->post(route('admin.ad_categories.store'), ['key' => 'small_boats', 'name_bn' => 'ছোট', 'name_en' => 'Small', 'parent_id' => $boats->getKey(), 'kind' => 'goods', 'sort' => 1])->assertSessionHasErrors('parent_id');
        $home = $this->kind('home');
        $this->put(route('admin.ad_categories.update', $home), ['name_bn' => 'ঘর', 'name_en' => 'Home', 'parent_id' => $boats->parent_id, 'kind' => 'goods', 'sort' => 1])->assertSessionHasErrors('parent_id');

        $field = ['ad_category_id' => $boats->getKey(), 'key' => 'engine', 'label_bn' => 'ইঞ্জিন', 'label_en' => 'Engine', 'type' => 'choice', 'sort' => '১০', 'is_active' => '1'];
        $this->post(route('admin.ad_fields.store'), $field)->assertSessionHasErrors('choices');
        $this->post(route('admin.ad_fields.store'), $field + ['choices' => 'diesel ডিজেল'])->assertSessionHasErrors('choices');
        $this->post(route('admin.ad_fields.store'), $field + ['choices' => "diesel | ডিজেল | Diesel\nnone | নেই | None"])->assertSessionHasNoErrors();
        $this->post(route('admin.ad_fields.store'), ['ad_category_id' => $boats->parent_id, 'type' => 'text'] + $field)->assertSessionHasErrors('key');
        $this->post(route('admin.ad_fields.store'), ['key' => 'feet', 'type' => 'number', 'label_en' => 'Length'] + $field)->assertSessionHasNoErrors();

        $this->post(route('admin.ad_brands.store'), ['ad_category_id' => $boats->getKey(), 'name_en' => 'Yamaha', 'name_bn' => 'ইয়ামাহা', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->post(route('admin.ad_brands.store'), ['ad_category_id' => $boats->getKey(), 'name_en' => 'yamaha', 'name_bn' => 'ইয়ামাহা', 'is_active' => '1'])->assertSessionHasErrors('name_en');
        $brand = $this->brandOf('boats', 'Yamaha');
        $this->get(route('admin.ad_models.create', ['brand' => $brand->getKey()]))->assertOk()->assertSee('specs[engine]');
        $this->post(route('admin.ad_models.store'), ['ad_brand_id' => $brand->getKey(), 'name' => 'B1', 'is_active' => '1', 'specs' => ['feet' => 'লম্বা', 'engine' => 'diesel']])->assertSessionHasErrors('specs.feet');
        $this->post(route('admin.ad_models.store'), ['ad_brand_id' => $brand->getKey(), 'name' => 'B1', 'is_active' => '1', 'specs' => ['feet' => '২০.৫', 'engine' => 'diesel', 'nothing' => 'x']])->assertSessionHasNoErrors();
        $this->assertEquals(['feet' => '20.5', 'engine' => 'diesel'], $this->modelOf('boats', 'Yamaha', 'B1')->specs);
        $this->get(route('admin.ad_models.show', $this->modelOf('boats', 'Yamaha', 'B1')))->assertOk()->assertSee('২০.৫')->assertSee('ডিজেল');
        $this->get(route('admin.ad_categories.show', $boats))->assertOk()->assertSee('ইঞ্জিন');
        $this->assertGreaterThanOrEqual(5, DB::table('audit_logs')->where('event', 'like', 'platform.ad_%.created')->count());

        // The new category stands on the form at once.
        $this->actingAs($this->person, 'web')->get(route('ads.create'))->assertOk()->assertSee('নৌকা');
    }

    public function test_what_ads_use_is_switched_off_and_not_deleted(): void
    {
        $ad = $this->sentAd();
        $this->signInAdmin();
        $fridges = $ad->category;
        $warranty = $fridges->fields()->where('key', 'warranty')->firstOrFail();
        $unused = $this->kind('acs')->fields()->where('key', 'inverter')->firstOrFail();

        $this->delete(route('admin.ad_categories.destroy', $fridges))->assertSessionHas('error');
        $this->delete(route('admin.ad_fields.destroy', $warranty))->assertSessionHas('error');
        $this->delete(route('admin.ad_brands.destroy', $ad->brand))->assertSessionHas('error');
        $this->delete(route('admin.ad_condition_sets.destroy', AdConditionSet::query()->where('key', 'goods')->first()))->assertSessionHas('error');
        $this->delete(route('admin.ad_fields.destroy', $unused))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertNull($unused->fresh());

        // A choice or a condition an ad has stays in its list; one nobody has may go.
        $data = ['label_bn' => 'ওয়ারেন্টি', 'label_en' => 'Warranty', 'sort' => 20, 'is_active' => '1'];
        $this->put(route('admin.ad_fields.update', $warranty), $data + ['choices' => 'running | আছে | Running'])->assertSessionHasErrors('choices');
        $this->put(route('admin.ad_fields.update', $warranty), $data + ['choices' => 'none | নেই একদম | None'])->assertSessionHasNoErrors();
        $goods = AdConditionSet::query()->where('key', 'goods')->firstOrFail();
        $this->put(route('admin.ad_condition_sets.update', $goods), ['name_bn' => 'সব', 'name_en' => 'All', 'choices' => 'new | নতুন | New'])->assertSessionHasErrors('choices');
        $this->put(route('admin.ad_condition_sets.update', $goods), ['name_bn' => 'সব', 'name_en' => 'All', 'choices' => 'good | ভালো | Good'])->assertSessionHasNoErrors();
        $this->put(route('admin.ad_brands.update', $ad->brand), ['name_en' => 'Walton', 'name_bn' => 'ওয়ালটন'])->assertSessionHasNoErrors();
        $this->assertFalse($ad->brand->refresh()->is_active);
        // The ad keeps what it says.
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee('নেই একদম')->assertSee('ওয়ালটন');
    }
}
