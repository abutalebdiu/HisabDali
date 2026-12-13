<?php

namespace Tests\Unit;

use App\Support\Crud\CrudBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CrudBuilderTest extends TestCase
{
    private function definition(): array
    {
        return require dirname(__DIR__, 2).'/crud/units.php';
    }

    private function builder(?array $definition = null): CrudBuilder
    {
        return new CrudBuilder($definition ?? $this->definition(), dirname(__DIR__, 2).'/stubs/crud', 'units');
    }

    public function test_it_makes_every_file_of_a_module(): void
    {
        $files = $this->builder()->files('2026_12_13_100000');

        $this->assertSame([
            'app/Models/Unit.php',
            'database/migrations/2026_12_13_100000_create_units_table.php',
            'app/Http/Requests/Admin/UnitRequest.php',
            'app/Http/Controllers/Admin/UnitController.php',
            'routes/admin/units.php',
            'resources/views/admin/units/index.blade.php',
            'resources/views/admin/units/_form.blade.php',
            'resources/views/admin/units/create.blade.php',
            'resources/views/admin/units/edit.blade.php',
            'resources/views/admin/units/show.blade.php',
            'lang/bn/units.php',
            'lang/en/units.php',
            'tests/Feature/Admin/UnitCrudTest.php',
        ], array_keys($files));

        foreach ($files as $path => $content) {
            $this->assertStringNotContainsString('[[ ', $content, "{$path} still has a placeholder");
        }
    }

    public function test_validation_uses_the_shared_field_rules(): void
    {
        $request = $this->builder()->files('x')['app/Http/Requests/Admin/UnitRequest.php'];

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
            $this->assertStringContainsString("'dimension' => '{$label}'", $files["lang/{$locale}/units.php"]);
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

        $this->assertArrayHasKey('app/Http/Controllers/Panel/UnitController.php', $files);
        $this->assertArrayHasKey('routes/panel/units.php', $files);
        $this->assertArrayHasKey('resources/views/panel/units/index.blade.php', $files);
        $this->assertStringContainsString('namespace App\\Http\\Controllers\\Panel;', $files['app/Http/Controllers/Panel/UnitController.php']);
        $this->assertStringContainsString("route('panel.units.index')", $files['resources/views/panel/units/index.blade.php']);
        $this->assertStringContainsString('<x-layouts.panel', $files['resources/views/panel/units/index.blade.php']);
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
        $definition = require dirname(__DIR__, 2).'/crud/'.$name.'.php';

        return (new CrudBuilder($definition, dirname(__DIR__, 2).'/stubs/crud', $name))->files('x');
    }

    public function test_a_business_module_keeps_each_business_to_its_own_rows(): void
    {
        $files = $this->moduleFiles('staff');

        $this->assertStringContainsString('use BelongsToBusiness;', $files['app/Models/Membership.php']);
        $this->assertStringContainsString("foreignUuid('business_id')->constrained()->cascadeOnDelete()", $files['database/migrations/x_create_memberships_table.php']);
        $this->assertStringContainsString("->where('business_id', \\App\\Support\\Access\\CurrentBusiness::id())", $files['app/Http/Requests/Panel/MembershipRequest.php']);
    }

    public function test_a_relation_field_offers_only_the_rows_it_may_point_to(): void
    {
        $files = $this->moduleFiles('staff');

        $this->assertStringContainsString("foreignUuid('role_id')->constrained('roles')->restrictOnDelete()", $files['database/migrations/x_create_memberships_table.php']);
        $this->assertStringContainsString("Rule::in(array_map('strval', array_keys(\\App\\Models\\Role::options())))", $files['app/Http/Requests/Panel/MembershipRequest.php']);
        $this->assertStringContainsString('public function role(): BelongsTo', $files['app/Models/Membership.php']);
    }

    public function test_a_permission_guards_every_route_and_button(): void
    {
        $files = $this->moduleFiles('staff');

        $this->assertStringContainsString("->middlewareFor(['create', 'store'], 'permission:core.business.member.create')", $files['routes/panel/staff.php']);
        $this->assertStringContainsString("->middlewareFor('destroy', 'permission:core.business.member.delete')", $files['routes/panel/staff.php']);
        $this->assertStringContainsString("@allowed('core.business.member.create')", $files['resources/views/panel/staff/index.blade.php']);
        $this->assertStringContainsString("signInFor('panel')", $files['tests/Feature/Panel/MembershipCrudTest.php']);
    }

    public function test_checkboxes_store_a_list_of_allowed_keys(): void
    {
        $files = $this->moduleFiles('admins');

        $this->assertStringContainsString("'roles' => ['required', 'array', 'min:1']", $files['app/Http/Requests/Admin/PlatformAdminRequest.php']);
        $this->assertStringContainsString("'roles.*' => ['string', ...FieldRules::oneOf(['super', 'operations', 'support', 'content', 'rollout', 'finance', 'verification'])]", $files['app/Http/Requests/Admin/PlatformAdminRequest.php']);
        $this->assertStringContainsString("'roles' => 'array'", $files['app/Models/PlatformAdmin.php']);
        $this->assertStringContainsString('<x-form.checkboxes name="roles"', $files['resources/views/admin/admins/_form.blade.php']);
        $this->assertStringContainsString("signInFor('admin')", $files['tests/Feature/Admin/PlatformAdminCrudTest.php']);
    }
}
