<?php

namespace App\Modules\Vehicles\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Asset;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Vehicles\Support\RegNo;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M37.01 Adding or changing a vehicle. Without a name the kind and the number are its name. Added by hand (batch 21). */
class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['made_year', 'seats', 'load_kg', 'purchase_cost'];
    }

    protected function textFields(): array
    {
        return ['name', 'reg_no', 'brand', 'model', 'colour', 'engine_no', 'chassis_no', 'route', 'stand', 'notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['engine_no', 'chassis_no'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtoupper((string) BanglaInput::digits($this->input($field)))]);
            }
        }

        // A name that was only the old kind and number moves along with them.
        $vehicle = $this->vehicle();
        $name = $this->input('name');

        if (filled($this->input('reg_no')) && is_string($this->input('reg_no')) && (blank($name) || ($vehicle !== null && $name === $vehicle->name && in_array($name, [$this->own(Vehicles::kindOf($vehicle), Vehicles::regOf($vehicle), 'bn'), $this->own(Vehicles::kindOf($vehicle), Vehicles::regOf($vehicle), 'en')], true)))) {
            $this->merge(['name' => mb_substr($this->own((string) $this->input('vehicle_kind'), $this->input('reg_no')), 0, 100)]);
        }
    }

    public function rules(): array
    {
        $year = (int) now('Asia/Dhaka')->year;

        return [
            'vehicle_kind' => ['required', 'string', Rule::in(array_keys(Vehicles::kinds()))],
            'reg_no' => ['nullable', 'regex:/\d|[০-৯]/u', ...FieldRules::shortText(30)],
            'name' => ['required', 'min:2', ...FieldRules::shortText(100)],
            'brand' => ['nullable', ...FieldRules::shortText(60)],
            'model' => ['nullable', ...FieldRules::shortText(60)],
            'made_year' => ['nullable', ...FieldRules::count((int) VehicleSettings::get('oldest_year'), $year + 1)],
            'colour' => ['nullable', ...FieldRules::shortText(40)],
            'fuel' => ['nullable', ...FieldRules::oneOf(VehicleSettings::FUELS)],
            'engine_no' => ['nullable', ...FieldRules::shortText(40)],
            'chassis_no' => ['nullable', ...FieldRules::shortText(40)],
            'seats' => ['nullable', ...FieldRules::count(1, 200)],
            'load_kg' => ['nullable', ...FieldRules::count(1, 200000)],
            'route' => ['nullable', ...FieldRules::shortText(120)],
            'stand' => ['nullable', ...FieldRules::shortText(120)],
            'ownership' => ['required', ...FieldRules::oneOf(['own', 'hired'])],
            'owner_party_id' => ['exclude_unless:ownership,hired', 'required', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())->where(fn ($q) => $q->where('status', Party::ACTIVE)->when($this->vehicle()?->owner_party_id, fn ($k, $id) => $k->orWhere('id', $id)))],
            'purchase_date' => ['exclude_unless:ownership,own', 'nullable', ...FieldRules::businessDate()],
            'purchase_cost' => ['exclude_unless:ownership,own', 'nullable', ...FieldRules::money()],
            'photo' => ['nullable', 'file', 'image', 'mimes:'.implode(',', (array) VehicleSettings::get('photo_mimes')), 'max:'.(int) VehicleSettings::get('photo_kb')],
            'notes' => ['nullable', ...FieldRules::longText(500)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $vehicle = $this->vehicle();
            $reg = $this->input('reg_no');

            if (! $validator->errors()->has('name') && AssetRegister::nameTaken(Vehicles::TYPE, (string) $this->input('name'), $vehicle?->getKey())) {
                $validator->errors()->add('name', __('vehicles.errors.name_taken', ['name' => $this->input('name')]));
            }

            if (is_string($reg) && ! $validator->errors()->has('reg_no') && RegNo::key($reg) !== $vehicle?->reg_key && ($other = Vehicles::withNumber((string) CurrentBusiness::id(), $reg, $vehicle?->getKey())) !== null) {
                $validator->errors()->add('reg_no', __('vehicles.errors.reg_taken', ['number' => Display::digits($reg), 'name' => $other->label()]));
            }
        }];
    }

    /** As Vehicles::save() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $data = collect($this->validated())->except(['photo', 'purchase_cost'])->map(fn ($v) => $v === '' ? null : $v)->all();
        $cost = $this->validated('purchase_cost');

        return $data + ['reg_no' => null, 'owner_party_id' => null, 'purchase_date' => null, 'purchase_cost_paisa' => filled($cost) ? Money::toPaisa((string) $cost) : null];
    }

    public function messages(): array
    {
        return ['name.required' => __('vehicles.errors.name_needed'), 'reg_no.regex' => __('vehicles.errors.reg_short'), 'owner_party_id.required' => __('vehicles.errors.owner')];
    }

    public function attributes(): array
    {
        return (array) __('vehicles.fields');
    }

    private function vehicle(): ?Asset
    {
        return $this->route('vehicle');
    }

    private function own(string $kind, ?string $reg, ?string $locale = null): string
    {
        return trim(Vehicles::kindLabel($kind, $locale).' '.RegNo::clean($reg));
    }
}
