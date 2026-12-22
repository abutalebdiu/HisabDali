<?php

namespace App\Modules\GatewayRecon\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GatewayRecon\Support\StatementColumns;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Support\FieldRules;

/** M18.06 A payment company's file with its days; the columns only when the headings are not known. Added by hand (batch 16). */
class StatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_map(fn ($c) => 'columns.'.$c, StatementColumns::ALL);
    }

    public function rules(): array
    {
        $today = now('Asia/Dhaka')->toDateString();

        return [
            'gateway' => ['required', ...FieldRules::oneOf(Gateways::keys())],
            'from_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'to_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_on', 'before_or_equal:'.$today],
            'file' => ['required', 'file', 'max:'.(int) config('hisabdali.gateway_recon.max_kb', 5120), 'extensions:csv,txt,xlsx'],
            'columns' => ['nullable', 'array:'.implode(',', StatementColumns::ALL)],
            'columns.*' => ['nullable', ...FieldRules::count(1, 100)],
        ];
    }

    /** @return array<string, int> */
    public function columns(): array
    {
        return array_map(intval(...), array_filter((array) $this->validated('columns'), filled(...)));
    }

    public function attributes(): array
    {
        return (array) __('gateway_statement.fields') + collect(StatementColumns::ALL)->mapWithKeys(fn ($c) => ['columns.'.$c => __('gateway_statement.columns.'.$c)])->all();
    }
}
