<?php

namespace App\Modules\MillCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MillCosts\Support\Costs;
use App\Modules\RentRepairs\Requests\RentCostRequest;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M61.05 A cost of the mill or the storage. Whether heading, account, room and run are of this business is asked by Support\Costs. Added by hand (batch 37). */
class MillCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum', 'day'];
    }

    protected function textFields(): array
    {
        return ['who', 'words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(Costs::KINDS))],
            'part' => ['required', ...FieldRules::oneOf(['mill', 'storage', Costs::BOTH])],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'sum' => ['required', ...FieldRules::money(), 'gt:0'],
            'day' => ['required', ...FieldRules::businessDate()],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'owed'])],
            'account_id' => ['nullable', 'required_if:pay,now', 'uuid'],
            'who' => ['nullable', 'required_if:pay,owed', ...FieldRules::shortText(80)],
            'room' => ['nullable', 'uuid'],
            'run' => ['nullable', 'uuid'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'photo' => RentCostRequest::photoRules(),
        ];
    }

    public function messages(): array
    {
        $photo = __('mill_costs.errors.photo');

        return ['photo.mimes' => $photo, 'photo.dimensions' => $photo, 'photo.max' => $photo, 'photo.uploaded' => $photo, 'who.required_if' => __('mill_costs.errors.who'), 'account_id.required_if' => __('mill_costs.errors.account'), 'heading_id.required_if' => __('mill_costs.errors.heading')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('mill_costs.fields'));
    }

    /** @return array<string, mixed> for Support\Costs::write(), the sum in paisa */
    public function values(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('sum'))] + $this->safe()->except(['photo', 'sum']);
    }

    public function photo(): ?UploadedFile
    {
        return $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null;
    }
}
