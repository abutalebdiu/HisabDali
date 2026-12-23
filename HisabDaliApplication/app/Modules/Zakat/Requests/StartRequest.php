<?php

namespace App\Modules\Zakat\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Support\ZakatSettings;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M13.19 Whose sheet, and for which day. Added by hand (batch 26). */
class StartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf([ZakatSheet::BUSINESS, ZakatSheet::PERSONAL])],
            'on_day' => ['required', ...FieldRules::businessDate(), 'after_or_equal:'.Carbon::parse(ZakatSettings::today())->subDays((int) ZakatSettings::get('back_days'))->toDateString()],
        ];
    }

    public function attributes(): array
    {
        return (array) __('zakat.fields');
    }
}
