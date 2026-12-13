<?php

namespace App\Modules\Stock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Stock\Support\StockSettings;
use App\Support\FieldRules;

/** Reason for reversing a stock paper: 10–250 characters (FR-M09.02-04, BR-POST-03). */
class ReverseRequest extends FormRequest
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
        [$min, $max] = StockSettings::range('reverse_reason');

        return ['reason' => ['required', ...FieldRules::shortText($max), "min:{$min}"]];
    }

    public function attributes(): array
    {
        return ['reason' => __('stock.voucher.reverse_reason')];
    }
}
