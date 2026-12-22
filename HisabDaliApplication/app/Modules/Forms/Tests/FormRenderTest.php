<?php

namespace App\Modules\Forms\Tests;

use App\Models\FieldDefinition;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Support\Fields\CustomFields;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * M31.07 The web draws the same schema: <x-form.custom-fields> now goes
 * through <x-forms::fields> (same input names), "আরও তথ্য (ঐচ্ছিক)",
 * read-only computed fields, retired options and values, the legacy switch,
 * and the PG-D13 preview page.
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class FormRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        CustomFields::flush();
        config(['hisabdali.forms.cache_seconds' => 0]);
    }

    private function render(string $type, array $values = [], string $businessType = 'farm'): string
    {
        $this->withViewErrors([]); // a page has $errors from the web middleware

        return Blade::render('<form><x-form.custom-fields :definitions="$defs" :values="$values" /></form>', [
            'defs' => CustomFields::forType($type, $businessType),
            'values' => $values,
        ]);
    }

    public function test_the_wrapper_draws_the_schema_with_the_old_input_names(): void
    {
        $html = $this->render('asset/machine', ['horsepower' => 45]);

        $this->assertStringContainsString('data-form-fields', $html);
        $this->assertStringContainsString('name="attributes[machine_kind]"', $html);
        $this->assertStringContainsString('name="attributes[horsepower]"', $html);
        $this->assertStringContainsString('data-visible-field="attributes[machine_kind]"', $html);
    }

    public function test_later_optional_fields_sit_under_more_details_and_computed_ones_are_read_only(): void
    {
        $html = $this->render('asset/land');

        $this->assertStringContainsString('আরও তথ্য (ঐচ্ছিক)', $html);
        $this->assertStringContainsString('name="attributes[khatian_no]"', $html);
        $this->assertStringNotContainsString('name="attributes[area_dec]"', $html);
        $this->assertStringContainsString('শতাংশে', $html);
        $this->assertStringContainsString('data-compare', $html);
        $this->assertMatchesRegularExpression('/<details class="sm:col-span-2 [^"]*"\s*>/', $html);

        $open = $this->render('asset/land', ['khatian_no' => '৪৫']);
        $this->assertMatchesRegularExpression('/<details class="sm:col-span-2 [^"]*"\s+open\s*>/', $open);
    }

    public function test_a_retired_option_shows_only_for_a_record_that_holds_it(): void
    {
        $soil = FieldDefinition::query()->where('entity', 'asset')->where('type_key', 'land')->where('field_key', 'soil_type')->first();
        $rules = $soil->rules;
        $rules['options'] = array_map(fn ($o) => $o['key'] === 'silt' ? $o + ['retired' => true] : $o, $rules['options']);
        $soil->forceFill(['rules' => $rules])->save();
        CustomFields::flush();

        $this->assertStringNotContainsString('value="silt"', $this->render('asset/land'));

        $held = $this->render('asset/land', ['soil_type' => 'silt']);
        $this->assertStringContainsString('value="silt"', $held);
        $this->assertStringContainsString('(বাদ দেওয়া বিকল্প)', $held);
    }

    public function test_retired_fields_with_a_value_are_listed_as_older_details(): void
    {
        FieldDefinition::query()->where('entity', 'asset')->where('type_key', 'land')->where('field_key', 'mouza')->update(['retired_at' => now()]);
        CustomFields::flush();

        $html = $this->render('asset/land', ['mouza' => 'কলমা']);

        $this->assertStringContainsString('পুরনো তথ্য', $html);
        $this->assertStringContainsString('কলমা', $html);
        $this->assertStringNotContainsString('name="attributes[mouza]"', $html);
    }

    public function test_the_legacy_switch_keeps_the_old_component(): void
    {
        config(['hisabdali.forms.web_renderer' => 'legacy']);

        $html = $this->render('asset/machine');

        $this->assertStringContainsString('data-custom-fields', $html);
        $this->assertStringNotContainsString('data-form-fields', $html);
    }

    public function test_the_admin_preview_shows_the_form_and_its_json(): void
    {
        $this->signInAdmin();

        $this->get(route('admin.forms.preview', ['entity' => 'asset', 'type' => 'land']))
            ->assertOk()
            ->assertSee('name="preview[area_value]"', false)
            ->assertSee('"type_key": "land"');

        $this->get(route('admin.forms.preview', ['entity' => 'asset', 'type' => 'spaceship']))
            ->assertOk()
            ->assertSee(__('forms.preview.not_found'));
    }

    public function test_an_admin_without_the_view_key_cannot_open_the_preview(): void
    {
        $this->signInAdmin(['finance']);

        $this->get(route('admin.forms.preview'))->assertForbidden();
    }
}
