<?php

namespace App\Modules\FurnitureMakes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\WorkWages\Support\Shared;
use App\Support\Access\Access;

/** M71.03, M71.04 Who made furniture for the showroom: the rows of work_wages::partials.people_fields. Added by hand (batch 42). */
class MakeWorkersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['people.*.share', 'people.*.sum'];
    }

    protected function textFields(): array
    {
        return ['people.*.step'];
    }

    public function rules(): array
    {
        return Shared::rules('people', Access::allows('commerce.furniture.wage.manage'));
    }

    public function attributes(): array
    {
        $f = (array) __('work_wages.fields');

        return ['people.*.id' => $f['party_id'], 'people.*.share' => $f['share'], 'people.*.step' => $f['step'], 'people.*.sum' => $f['sum']];
    }

    /** @return list<array{id: string, step: ?string, share: int, paisa: ?int}> */
    public function people(): array
    {
        return Shared::rows($this->validated('people'));
    }
}
