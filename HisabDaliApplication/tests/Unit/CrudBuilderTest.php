<?php

namespace Tests\Unit;

use App\Support\Crud\CrudBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CrudBuilderTest extends TestCase
{
    private function definition(): array
    {
        return require dirname(__DIR__, 2).'/app/Modules/Units/crud/units.php';
    }

    private function builder(?array $definition = null): CrudBuilder
    {
        return new CrudBuilder($definition ?? $this->definition(), dirname(__DIR__, 2).'/stubs/crud', 'units');
    }

    public function test_it_makes_every_file_of_a_module(): void
    {
        $files = $this->builder()->files('2026_12_13_100000');

        $this->assertSame([
            // Unit is shared by several modules ('shared_model'), so its model and table stay in the core folders.
            'app/Models/Unit.php',
            'database/migrations/2026_12_13_100000_create_units_table.php',
            'app/Modules/Units/Requests/UnitRequest.php',
            'app/Modules/Units/Controllers/UnitController.php',
            'app/Modules/Units/routes/admin/units.php',
            'app/Modules/Units/views/units/index.blade.php',
            'app/Modules/Units/views/units/_form.blade.php',
            'app/Modules/Units/views/units/create.blade.php',
            'app/Modules/Units/views/units/edit.blade.php',
            'app/Modules/Units/views/units/show.blade.php',
            'app/Modules/Units/lang/bn/units.php',
            'app/Modules/Units/lang/en/units.php',
            'app/Modules/Units/Tests/UnitCrudTest.php',
        ], array_keys($files));

        foreach ($files as $path => $content) {
            $this->assertStringNotContainsString('[[ ', $content, "{$path} still has a placeholder");
        }
    }

    public function test_validation_uses_the_shared_field_rules(): void
    {
        $request = $this->builder()->files('x')['app/Modules/Units/Requests/UnitRequest.php'];

        $this->assertStringContainsString("'name_bn' => ['required', ...FieldRules::shortText(30)]", $request);
        $this->assertStringContainsString("'sort' => ['required', ...FieldRules::count(0, 32767)]", $request);
        $this->assertStringContainsString("FieldRules::oneOf(['mass', 'area', 'count', 'volume', 'time', 'labour', 'package'])", $request);
        $this->assertStringContainsString("Rule::unique('units', 'key')->ignore(\$this->route('unit'))", $request);
        // The code is set once and cannot be changed on edit.
        $this->assertStringContainsString("'key' => \$this->creating() ? [", $request);
        $this->assertStringContainsString(": ['exclude']", $request);
        // Bangla digits are converted in number fields.
        $this->assertStringContainsString("return ['sort'];", $request);
    }

    public function test_both_language_files_have_every_label(): void
    {
        $files = $this->builder()->files('x');

        foreach (['bn' => 'মাপের ধরন', 'en' => 'Dimension'] as $locale => $label) {
            $this->assertStringContainsString("'dimension' => '{$label}'", $files["app/Modules/Units/lang/{$locale}/units.php"]);
        }
    }

    public function test_a_missing_label_is_reported(): void
    {
        $definition = $this->definition();
        unset($definition['labels']['en']['fields']['sort']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('labels.en.fields.sort');

        $this->builder($definition);
    }

    public function test_an_unknown_field_type_is_reported(): void
    {
        $definition = $this->definition();
        $definition['fields']['sort']['type'] = 'colour';

        $this->expectException(InvalidArgumentException::class);

        $this->builder($definition);
    }

    public function test_a_panel_module_lands_in_the_panel_folders(): void
    {
        $definition = $this->definition();
        $definition['area'] = 'panel';
        $files = $this->builder($definition)->files('x');

        $this->assertArrayHasKey('app/Modules/Units/Controllers/UnitController.php', $files);
        $this->assertArrayHasKey('app/Modules/Units/routes/panel/units.php', $files);
        $this->assertArrayHasKey('app/Modules/Units/views/units/index.blade.php', $files);
        $this->assertStringContainsString('namespace App\\Modules\\Units\\Controllers;', $files['app/Modules/Units/Controllers/UnitController.php']);
        $this->assertStringContainsString("view('units::units.index'", $files['app/Modules/Units/Controllers/UnitController.php']);
        $this->assertStringContainsString("route('panel.units.index')", $files['app/Modules/Units/views/units/index.blade.php']);
        $this->assertStringContainsString('<x-layouts.panel', $files['app/Modules/Units/views/units/index.blade.php']);
    }

    public function test_a_module_model_lives_in_its_own_folder(): void
    {
        $definition = $this->definition();
        unset($definition['shared_model']);
        $files = (new CrudBuilder($definition, dirname(__DIR__, 2).'/stubs/crud', 'units', 'Measures'))->files('x');

        $this->assertArrayHasKey('app/Modules/Measures/Models/Unit.php', $files);
        $this->assertArrayHasKey('app/Modules/Measures/Database/Migrations/x_create_units_table.php', $files);
        $this->assertStringContainsString('namespace App\\Modules\\Measures\\Models;', $files['app/Modules/Measures/Models/Unit.php']);
        $this->assertStringContainsString('use App\\Modules\\Measures\\Models\\Unit;', $files['app/Modules/Measures/Controllers/UnitController.php']);
        $this->assertStringContainsString("@include('measures::units._form'", $files['app/Modules/Measures/views/units/create.blade.php']);
    }

    public function test_an_unknown_area_is_reported(): void
    {
        $definition = $this->definition();
        $definition['area'] = 'shop';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("'area'");

        $this->builder($definition);
    }

    private function moduleFiles(string $name): array
    {
        $path = glob(dirname(__DIR__, 2).'/app/Modules/*/crud/'.$name.'.php')[0];

        return (new CrudBuilder(require $path, dirname(__DIR__, 2).'/stubs/crud', $name, basename(dirname($path, 2))))->files('x');
    }

    public function test_a_business_module_keeps_each_business_to_its_own_rows(): void
    {
        $files = $this->moduleFiles('staff');

        $this->assertStringContainsString('use BelongsToBusiness;', $files['app/Models/Membership.php']);
        $this->assertStringContainsString("foreignUuid('business_id')->constrained()->cascadeOnDelete()", $files['database/migrations/x_create_memberships_table.php']);
        $this->assertStringContainsString("->where('business_id', \\App\\Support\\Access\\CurrentBusiness::id())", $files['app/Modules/Staff/Requests/MembershipRequest.php']);
    }

    public function test_a_relation_field_offers_only_the_rows_it_may_point_to(): void
    {
        $files = $this->moduleFiles('staff');

        $this->assertStringContainsString("foreignUuid('role_id')->constrained('roles')->restrictOnDelete()", $files['database/migrations/x_create_memberships_table.php']);
        $this->assertStringContainsString("Rule::in(array_map('strval', array_keys(\\App\\Models\\Role::options())))", $files['app/Modules/Staff/Requests/MembershipRequest.php']);
        $this->assertStringContainsString('public function role(): BelongsTo', $files['app/Models/Membership.php']);
    }

    public function test_a_permission_guards_every_route_and_button(): void
    {
        $files = $this->moduleFiles('staff');

        $this->assertStringContainsString("->middlewareFor(['create', 'store'], 'permission:core.business.member.create')", $files['app/Modules/Staff/routes/panel/staff.php']);
        $this->assertStringContainsString("->middlewareFor('destroy', 'permission:core.business.member.delete')", $files['app/Modules/Staff/routes/panel/staff.php']);
        $this->assertStringContainsString("@allowed('core.business.member.create')", $files['app/Modules/Staff/views/staff/index.blade.php']);
        $this->assertStringContainsString("signInFor('panel')", $files['app/Modules/Staff/Tests/MembershipCrudTest.php']);
    }

    public function test_checkboxes_store_a_list_of_allowed_keys(): void
    {
        $files = $this->moduleFiles('admins');

        $this->assertStringContainsString("'roles' => ['required', 'array', 'min:1']", $files['app/Modules/Admins/Requests/PlatformAdminRequest.php']);
        $this->assertStringContainsString("'roles.*' => ['string', ...FieldRules::oneOf(['super', 'operations', 'support', 'content', 'rollout', 'finance', 'verification', 'agronomist'])]", $files['app/Modules/Admins/Requests/PlatformAdminRequest.php']);
        $this->assertStringContainsString("'roles' => 'array'", $files['app/Models/PlatformAdmin.php']);
        $this->assertStringContainsString('<x-form.checkboxes name="roles"', $files['app/Modules/Admins/views/admins/_form.blade.php']);
        $this->assertStringContainsString("signInFor('admin')", $files['app/Modules/Admins/Tests/PlatformAdminCrudTest.php']);
    }
}
