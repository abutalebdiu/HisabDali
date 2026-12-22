<?php

namespace App\Modules\YearClose\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\YearClose\Support\YearCloseSettings;

/** M13.20 Why a closed year is opened again. Added by hand (batch 21). */
class YearReopenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = YearCloseSettings::pair('reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['reason' => __('year_close.fields.reason')];
    }
}
