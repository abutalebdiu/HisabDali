<?php

namespace App\Modules\BankRecon\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BankRecon\Support\StatementReader;
use Illuminate\Validation\Validator;

/** M13.16 Which row has the headings and which column is what. Added by hand (batch 15). */
class ReconColumnsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['header' => ['required', 'integer', 'min:1'], 'map' => ['required', 'array']]
            + array_fill_keys(array_map(fn ($c) => 'map.'.$c, StatementReader::COLUMNS), ['nullable', 'integer', 'min:0', 'max:60']);
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $map = $this->map();

            if (! isset($map['date'])) {
                $validator->errors()->add('map.date', __('bank_recons.errors.need_date'));
            }

            if (! isset($map['in']) && ! isset($map['out']) && ! isset($map['amount'])) {
                $validator->errors()->add('map', __('bank_recons.errors.need_amount'));
            }

            if (count($map) !== count(array_unique($map))) {
                $validator->errors()->add('map', __('bank_recons.errors.column_twice'));
            }
        }];
    }

    /** @return array<string, int> */
    public function map(): array
    {
        return array_map('intval', array_filter(array_intersect_key((array) $this->input('map', []), array_flip(StatementReader::COLUMNS)), fn ($v) => is_numeric($v)));
    }

    public function attributes(): array
    {
        return ['map' => __('bank_recons.columns.title'), 'header' => __('bank_recons.columns.header')]
            + collect(StatementReader::COLUMNS)->mapWithKeys(fn ($c) => ['map.'.$c => __('bank_recons.columns.names.'.$c)])->all();
    }
}
