<?php

namespace App\Modules\GarageMechanics\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageMechanics\Support\MechanicSettings;
use Illuminate\Support\Str;

/** M84.04 Who does the whole job (mechanic_id), or who did a line: ticked people, each with a share; without shares everybody has the same. Added by hand (batch 47). */
class GarageHandsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['shares.*'];
    }

    public function rules(): array
    {
        return $this->route()?->getName() === 'panel.garage_hands.lead'
            ? ['mechanic_id' => ['nullable', 'string', 'uuid']]
            : ['who' => ['nullable', 'array', 'max:200'], 'who.*' => ['string', 'uuid'], 'shares' => ['nullable', 'array', 'max:200'], 'shares.*' => ['nullable', 'integer', 'min:1', 'max:'.MechanicSettings::get('share_max')]];
    }

    public function attributes(): array
    {
        return ['mechanic_id' => __('garage_commission.fields.mechanic_id'), 'who' => __('garage_commission.fields.who'), 'who.*' => __('garage_commission.fields.who'), 'shares.*' => __('garage_commission.fields.share')];
    }

    /** @return array<string, int> mechanic id => share */
    public function shares(): array
    {
        $shares = array_change_key_case((array) $this->validated('shares', []));
        $out = [];

        foreach (array_unique(array_map(strtolower(...), array_filter((array) $this->validated('who', []), Str::isUuid(...)))) as $id) {
            $out[$id] = (int) ($shares[$id] ?? 1) ?: 1;
        }

        return $out;
    }
}
