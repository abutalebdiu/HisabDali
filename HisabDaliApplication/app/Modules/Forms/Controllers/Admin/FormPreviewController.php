<?php

namespace App\Modules\Forms\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EntityType;
use App\Modules\EntityTypes\Support\DefinitionRules;
use App\Modules\Forms\Support\FormSchema;
use App\Support\Fields\CustomFields;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M31.07 PG-D13 form preview (added by hand, batch 8): the whole form of one
 * type, drawn with the same builder as the panel, and the JSON the app gets.
 * GET /admin/forms/preview?entity=asset&type=land&business_type=farm
 * (route admin.forms.preview, permission admin.master_data.view). Read-only;
 * nothing is saved and nothing is audited.
 */
class FormPreviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $entity = (string) $request->query('entity', EntityType::ENTITIES[0]);
        $entity = in_array($entity, EntityType::ENTITIES, true) ? $entity : EntityType::ENTITIES[0];
        $type = $request->query('type');
        $type = is_string($type) && preg_match('/^[a-z0-9_]{2,40}$/', $type) === 1 ? $type : null;
        $businessTypes = DefinitionRules::businessTypeOptions();
        $businessType = $request->query('business_type');
        $businessType = is_string($businessType) && array_key_exists($businessType, $businessTypes) ? $businessType : null;

        try {
            $types = EntityType::query()->platform()->active()->where('entity', $entity)
                ->orderBy('sort')->orderBy('type_key')->get();
        } catch (QueryException) {
            $types = collect();
        }

        $key = $type ? $entity.'/'.$type : $entity;
        $schema = FormSchema::forPlatform($key, $businessType);
        $definitions = $schema !== null ? CustomFields::forType($key, $businessType) : collect();

        return view('forms::preview.index', [
            'entity' => $entity,
            'type' => $type,
            'types' => $types,
            'businessType' => $businessType,
            'businessTypes' => $businessTypes,
            'schema' => $schema,
            'definitions' => $definitions,
        ]);
    }
}
