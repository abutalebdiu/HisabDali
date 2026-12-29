<?php

namespace App\Modules\BrickCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\Ledger\Support\Money;
use App\Modules\RentRepairs\Requests\RentCostRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M72.02 A cost of the kiln, or coal out of the own stock. Whether season, round, account and supplier are of this business is asked by the services. Added by hand (batch 42). */
class BrickCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum', 'qty', 'goods.*.qty'];
    }

    protected function textFields(): array
    {
        return ['who', 'words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($day = $this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($day))]);
        $this->routeIs('panel.brick_costs.use.store') && $this->merge(['goods' => array_filter((array) $this->input('goods', []), fn ($g) => is_array($g) && (filled($g['item_id'] ?? null) || filled($g['qty'] ?? null)))]);
    }

    public function rules(): array
    {
        $all = ['form_key' => ['required', 'uuid'], 'season' => ['required', 'string', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'lot' => ['nullable', 'string', 'uuid'], 'words' => ['nullable', ...FieldRules::shortText(300)]];

        if ($this->routeIs('panel.brick_costs.use.store')) {
            return $all + ['goods' => ['array', 'max:20'], 'goods.*.item_id' => ['required', 'string', 'uuid'], 'goods.*.qty' => ['required', ...FieldRules::quantity()], 'goods.*.unit_id' => ['nullable', 'string', 'uuid']];
        }

        return $all + [
            'kind' => ['required', ...FieldRules::oneOf(array_keys(Costs::KINDS))],
            'sum' => ['required', ...FieldRules::money(), 'gt:0'],
            'qty' => ['nullable', ...FieldRules::quantity(), 'gt:0'],
            'unit' => ['nullable', 'required_with:qty', ...FieldRules::oneOf(Costs::UNITS)],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'owed'])],
            'account_id' => ['nullable', 'required_if:pay,now', 'string', 'uuid'],
            'party_id' => ['nullable', 'string', 'uuid'],
            'who' => ['nullable', ...FieldRules::shortText(100)],
            'photo' => RentCostRequest::photoRules(),
        ];
    }

    public function messages(): array
    {
        $photo = __('brick_costs.errors.photo');

        return ['photo.mimes' => $photo, 'photo.dimensions' => $photo, 'photo.max' => $photo, 'photo.uploaded' => $photo, 'account_id.required_if' => __('brick_costs.errors.account'), 'unit.required_with' => __('brick_costs.errors.unit'), 'season.required' => __('brick_costs.errors.no_operation')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('brick_costs.fields'));

        return $f + ['goods.*.item_id' => $f['item'], 'goods.*.qty' => $f['how_much'], 'goods.*.unit_id' => $f['unit']];
    }

    /** @return array<string, mixed> for Support\Costs::write(), the sum in paisa */
    public function cost(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('sum'))] + $this->safe()->except(['photo', 'sum']);
    }

    public function photo(): ?UploadedFile
    {
        return $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null;
    }
}
