<?php

namespace App\Modules\FishDaily\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FishPonds\Support\Ponds;
use App\Support\Access\CurrentBusiness;

/** M85.03 "এই খরচ কোন চক্রের?" on the page of a pond: what is ticked, and the cycle. Permission stands on the route. Added by hand (batch 48). */
class OfCycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The pond of somebody else is not there at all, whatever the form says: 404 before any word about the form.
        Ponds::find(CurrentBusiness::get(), (string) $this->route('pond'));

        return true;
    }

    public function rules(): array
    {
        return ['of_cycle' => ['required', 'uuid'], 'records' => ['nullable', 'array', 'max:300', 'required_without:costs'], 'records.*' => ['uuid'], 'costs' => ['nullable', 'array', 'max:300'], 'costs.*' => ['uuid']];
    }

    public function messages(): array
    {
        return ['records.required_without' => __('fish_daily.of_cycle.tick'), 'of_cycle.*' => __('fish_daily.errors.of_cycle')];
    }
}
