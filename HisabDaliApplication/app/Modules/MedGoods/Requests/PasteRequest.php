<?php

namespace App\Modules\MedGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\MedGoods\Support\MedSettings;
use App\Modules\MedGoods\Support\PastedLines;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M83.01 Lines pasted from a sheet, many medicines in one go. Tabs between cells are kept. Added by hand (batch 46). */
class PasteRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        return ['lines' => ['required', 'string', 'max:300000'], 'per' => ['required', ...FieldRules::oneOf(MedDetail::UNITS)], 'save' => ['nullable', 'boolean']];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $most = (int) MedSettings::get('paste_max');
            is_string($this->input('lines')) && count(PastedLines::lines($this->text())) > $most + 1 && $v->errors()->add('lines', __('med_goods.many.wrong.rows', ['n' => Display::number($most)]));
        }];
    }

    public function attributes(): array
    {
        return ['lines' => __('med_goods.many.lines'), 'per' => __('med_goods.many.per')];
    }

    public function text(): string
    {
        return (string) $this->input('lines');
    }

    public function per(): string
    {
        return (string) $this->validated('per');
    }
}
