<?php

namespace App\Modules\Forms\Tests;

use App\Models\FieldDefinition;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Forms\Support\FormSchema;
use App\Support\Fields\CustomFields;
use App\Support\Fields\FieldsVersion;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M31.07 Form schema JSON for the app: order, groups, widgets, read-only
 * computed fields, visible_if, min_field, retired fields and options, ETag
 * and 304, module off, and the validate endpoint (VALIDATION_FAILED with
 * MSG-M31.07-08, UNKNOWN_FIELD, cast values).
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class FormSchemaTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        CustomFields::flush();
        config(['hisabdali.forms.cache_seconds' => 0]);
        $this->owner = $this->signInOwner('farm');
    }

    /** @return array<string, array<string, mixed>> */
    private function fieldsByKey(array $schema): array
    {
        return collect($schema['fields'])->keyBy('key')->all();
    }

    public function test_the_plot_form_comes_in_sort_order_with_groups_and_widgets(): void
    {
        $response = $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land']))->assertOk();
        $response->assertHeader('Cache-Control');
        $this->assertNotEmpty($response->headers->get('ETag'));

        $schema = $response->json();
        $this->assertSame('asset', $schema['entity']);
        $this->assertSame('land', $schema['type_key']);
        $this->assertSame(FieldsVersion::current(), $schema['fields_version']);

        $keys = array_column($schema['fields'], 'key');
        $this->assertSame('area_value', $keys[0]);
        $this->assertLessThan(array_search('lease_to', $keys), array_search('lease_from', $keys));

        $fields = $this->fieldsByKey($schema);

        // Computed fields: read-only, never required (FR-M31.07-06).
        $this->assertTrue($fields['area_dec']['read_only']);
        $this->assertFalse($fields['area_dec']['required']);

        // Required and conditional fields stay in the main part; later optional ones go under "more" (FR-M31.07-03).
        $this->assertSame('main', $fields['share_pct']['group']);
        $this->assertEquals(['field' => 'ownership', 'in' => ['borga']], $fields['share_pct']['visible_if']);
        $this->assertSame('main', $fields['lease_to']['group']);
        $this->assertSame('main', $fields['land_class']['group']);
        $this->assertSame('more', $fields['khatian_no']['group']);

        // Widgets: a select with ≤ 5 options is chips, more is a bottom sheet (FR-M31.07-08).
        $this->assertSame('chips', $fields['land_class']['widget']['app']);
        $this->assertSame('bottom_sheet', $fields['soil_type']['widget']['app']);
        $this->assertSame('checkbox_list', $fields['landlord_pays']['widget']['app']);

        // min_field mirrored for the client with the other field's labels (BR-M31.07-04).
        $check = collect($fields['lease_to']['checks'])->firstWhere('rule', 'min_field');
        $this->assertSame('lease_from', $check['field']);
        $this->assertSame('core.validation.not_before_field', $check['message']);
        $this->assertSame('লিজ শুরু', $check['field_label_bn']);

        // Message texts in both languages under their SRS keys.
        $this->assertSame('আরও তথ্য (ঐচ্ছিক)', $schema['messages']['core.registry.form.more_info']['bn']);
        $this->assertSame('Cannot be before {field}', $schema['messages']['core.validation.not_before_field']['en']);
    }

    public function test_same_etag_gives_304_and_a_change_gives_a_new_one(): void
    {
        $etag = $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land']))->headers->get('ETag');

        $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land']), ['If-None-Match' => $etag])->assertStatus(304);

        FieldsVersion::bump();
        CustomFields::flush();

        $next = $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land']), ['If-None-Match' => $etag])->assertOk();
        $this->assertNotSame($etag, $next->headers->get('ETag'));
    }

    public function test_retired_fields_and_options_are_left_out_of_new_input(): void
    {
        FieldDefinition::query()->where('entity', 'asset')->where('type_key', 'land')->where('field_key', 'mouza')->update(['retired_at' => now()]);
        $soil = FieldDefinition::query()->where('entity', 'asset')->where('type_key', 'land')->where('field_key', 'soil_type')->first();
        $rules = $soil->rules;
        $rules['options'] = array_map(fn ($o) => $o['key'] === 'silt' ? $o + ['retired' => true] : $o, $rules['options']);
        $soil->forceFill(['rules' => $rules])->save();
        CustomFields::flush();

        $fields = $this->fieldsByKey($this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land']))->json());

        $this->assertArrayNotHasKey('mouza', $fields);
        $silt = collect($fields['soil_type']['options'])->firstWhere('value', 'silt');
        $this->assertTrue($silt['retired']);
        $inCheck = collect($fields['soil_type']['checks'])->firstWhere('rule', 'in');
        $this->assertNotContains('silt', $inCheck['values']);

        // Records that hold the retired field show it under "পুরনো তথ্য".
        $old = FormSchema::oldFields('asset', 'land', ['mouza' => 'কলমা', 'dag_no' => '12']);
        $this->assertSame([['key' => 'mouza', 'label' => 'মৌজা', 'value' => 'কলমা']], $old);
    }

    public function test_english_labels_fall_back_and_lang_is_respected(): void
    {
        $schema = $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land', 'lang' => 'en']))->json();
        $this->assertSame('en', $schema['locale']);
        $this->assertSame('Area', $this->fieldsByKey($schema)['area_value']['label']);

        $this->assertSame('Land', FormSchema::label('', 'Land', 'bn'));
        $this->assertSame('জমি', FormSchema::label('জমি', '', 'en'));
    }

    public function test_unknown_type_and_switched_off_module_answer_404(): void
    {
        $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'spaceship']))
            ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');

        $this->signInOwner('pharmacy');
        $this->freshAccess();
        CustomFields::flush();

        $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'pond']))
            ->assertNotFound();
    }

    public function test_the_bundle_lists_the_forms_of_the_business(): void
    {
        $bundle = $this->getJson(route('panel.api_forms.index', ['entity' => 'asset']))->assertOk()->json();

        $types = array_column($bundle['forms'], 'type_key');
        $this->assertContains('land', $types);
        $this->assertSame(FieldsVersion::current(), $bundle['fields_version']);

        $this->getJson(route('panel.api_forms.index', ['entity' => 'spaceship']))->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_validate_mirrors_the_server_rules(): void
    {
        $url = route('panel.api_forms.validate', ['entity' => 'asset', 'type' => 'land']);

        // AC-M31.07-02: lease to before lease from.
        $this->postJson($url, [
            'core' => ['ownership' => 'lease'],
            'attributes' => ['area_value' => '৩৩', 'area_unit' => 'decimal', 'lease_from' => '2026-07-01', 'lease_to' => '2026-06-01', 'rent_timing' => 'advance'],
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.fields.lease_to', 'লিজ শুরু-এর আগের হতে পারবে না');

        // AC-M31.07-01: share is required only while ownership is borga; hidden fields are dropped.
        $this->postJson($url, ['core' => ['ownership' => 'borga'], 'attributes' => ['area_value' => '33', 'area_unit' => 'decimal', 'share_applies_to' => 'main_only']])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['share_pct']]]);

        $ok = $this->postJson($url, ['core' => ['ownership' => 'own'], 'attributes' => ['area_value' => '৩৩.৫', 'area_unit' => 'decimal', 'share_pct' => '50'], 'fields_version' => FieldsVersion::current()])
            ->assertOk()->json();
        $this->assertTrue($ok['valid']);
        $this->assertFalse($ok['stale']);
        $this->assertSame(33.5, $ok['attributes']['area_value']);
        $this->assertArrayNotHasKey('share_pct', $ok['attributes']);

        // Unknown keys: UNKNOWN_FIELD.
        $this->postJson($url, ['core' => ['ownership' => 'own'], 'attributes' => ['area_value' => '33', 'area_unit' => 'decimal', 'owner_nid' => '1234']])
            ->assertStatus(422)->assertJsonPath('error.code', 'UNKNOWN_FIELD');
    }

    public function test_a_guest_cannot_read_forms(): void
    {
        auth()->logout();

        $this->getJson(route('panel.api_forms.show', ['entity' => 'asset', 'type' => 'land']))->assertUnauthorized();
    }
}
