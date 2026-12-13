<?php

namespace App\Modules\Forms\Controllers;

use App\Http\Controllers\Controller;
use App\Models\EntityType;
use App\Modules\Forms\Support\FormRules;
use App\Modules\Forms\Support\FormSchema;
use App\Modules\Forms\Support\FormSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use App\Support\Fields\FieldsVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * M31.07 Form schemas for the business open in the panel (added by hand, batch 8).
 * The app keeps them with their fields_version and builds forms offline; the
 * web draws the same schema with <x-forms::fields>.
 *
 *   GET  /panel/api/forms                          every form of the business (?entity=asset), for sync
 *   GET  /panel/api/forms/{entity}/{type?}         one form ("asset/land"; without a type: the entity's "*" fields)
 *   POST /panel/api/forms/validate/{entity}/{type?}  check type-field values with the server's rules
 *
 * Query ?lang=bn|en (else the page language). GETs answer with an ETag and
 * "Cache-Control: private, no-cache"; If-None-Match with the same tag gives 304.
 * Errors use the SRS shape {"error": {"code", "message", "fields"}}:
 * 404 NOT_FOUND (unknown or retired type, module off), 422 VALIDATION_FAILED
 * or UNKNOWN_FIELD (validate).
 *
 * Every member of the business may read the schemas: they hold only labels
 * and rules. Saving the record keeps its own create or update permission.
 */
class FormSchemaController extends Controller
{
    public function index(Request $request): JsonResponse|Response
    {
        $entity = $request->query('entity');

        if ($entity !== null && ! in_array($entity, EntityType::ENTITIES, true)) {
            return $this->error(422, 'VALIDATION_FAILED', __('forms.api.not_found'), ['entity' => __('forms.api.not_found')]);
        }

        $bundle = FormSchema::bundle(CurrentBusiness::get(), $entity, $this->locale($request));

        return $this->withEtag($request, $bundle['etag'], $bundle);
    }

    public function show(Request $request, string $entity, ?string $type = null): JsonResponse|Response
    {
        $schema = FormSchema::forBusiness($this->key($entity, $type), CurrentBusiness::get(), $this->locale($request));

        if ($schema === null) {
            return $this->error(404, 'NOT_FOUND', __('forms.api.not_found'));
        }

        return $this->withEtag($request, (string) $schema['etag'], $schema);
    }

    /**
     * Body: {"attributes": {...}, "core": {"ownership": "borga"}, "existing": {...}, "fields_version": 14}.
     * 200 {"valid": true, "attributes": cast values, "fields_version", "stale"}
     * 422 VALIDATION_FAILED with fields (field key => message), or UNKNOWN_FIELD.
     */
    public function validate(Request $request, string $entity, ?string $type = null): JsonResponse
    {
        $business = CurrentBusiness::get();
        $key = $this->key($entity, $type);

        if (FormSchema::forBusiness($key, $business) === null) {
            return $this->error(404, 'NOT_FOUND', __('forms.api.not_found'));
        }

        $attributes = $request->input('attributes', []);

        if (is_array($attributes) && count($attributes) > (int) FormSettings::get('max_fields')) {
            return $this->error(422, 'VALIDATION_FAILED', __('forms.api.validation_failed'), ['attributes' => __('forms.api.validation_failed')]);
        }

        $definitions = CustomFields::forBusiness($key, $business);
        $core = is_array($request->input('core')) ? $request->input('core') : [];
        $existing = is_array($request->input('existing')) ? $request->input('existing') : [];
        $result = FormRules::validate($definitions, $attributes, $core, $existing);

        $current = FieldsVersion::current();
        $sent = $request->input('fields_version');
        $stale = is_numeric($sent) && (int) $sent !== $current;

        if (! $result['valid']) {
            if ($result['unknown'] !== []) {
                return $this->error(422, 'UNKNOWN_FIELD', __('forms.api.unknown_field', ['fields' => implode(', ', $result['unknown'])]),
                    array_fill_keys($result['unknown'], __('forms.api.unknown_field', ['fields' => ''])) + $result['errors'],
                    ['fields_version' => $current, 'stale' => $stale]);
            }

            return $this->error(422, 'VALIDATION_FAILED', $stale ? __('forms.api.stale') : __('forms.api.validation_failed'), $result['errors'],
                ['fields_version' => $current, 'stale' => $stale]);
        }

        return response()->json([
            'valid' => true,
            'attributes' => (object) ($result['attributes'] ?? []),
            'fields_version' => $current,
            'stale' => $stale,
        ]);
    }

    private function key(string $entity, ?string $type): string
    {
        return $type === null || $type === '' ? $entity : $entity.'/'.$type;
    }

    private function locale(Request $request): string
    {
        $lang = (string) $request->query('lang', app()->getLocale());

        return $lang === 'en' ? 'en' : 'bn';
    }

    /** @param array<string, mixed> $body */
    private function withEtag(Request $request, string $etag, array $body): JsonResponse|Response
    {
        $headers = ['ETag' => '"'.$etag.'"', 'Cache-Control' => 'private, no-cache', 'Vary' => 'Cookie, Authorization, Accept-Language'];

        foreach (explode(',', (string) $request->header('If-None-Match', '')) as $tag) {
            if (trim(preg_replace('/^W\//', '', trim($tag)), '"') === $etag) {
                return response('', 304, $headers);
            }
        }

        return response()->json($body, 200, $headers);
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array<string, mixed>  $extra
     */
    private function error(int $status, string $code, string $message, array $fields = [], array $extra = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message, 'fields' => (object) $fields] + $extra], $status);
    }
}
