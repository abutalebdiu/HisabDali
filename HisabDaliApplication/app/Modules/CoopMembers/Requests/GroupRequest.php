<?php

namespace App\Modules\CoopMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M49.01 A group or day of collection. Added by hand (batch 30). */
class GroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['collect_day'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    public function rules(): array
    {
        return ['name' => ['required', ...FieldRules::shortText(60)], 'collect_day' => ['nullable', ...FieldRules::count(0, 6)]];
    }

    public function attributes(): array
    {
        return ['name' => __('coop_members.fields.group_name'), 'collect_day' => __('coop_members.fields.collect_day')];
    }
}
