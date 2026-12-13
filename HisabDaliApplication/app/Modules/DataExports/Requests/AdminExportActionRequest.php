<?php

namespace App\Modules\DataExports\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DataExports\Support\ExportSettings;

/**
 * M26.07 An admin cancels or expires an export: the reason (§6, audit
 * admin.data_export.cancelled / .expired). Written by hand.
 */
class AdminExportActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = ExportSettings::range('admin_reason');

        return ['reason' => ['required', 'string', "min:{$min}", "max:{$max}"]];
    }

    public function attributes(): array
    {
        return ['reason' => __('data_exports.fields.reason')];
    }
}
