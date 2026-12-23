<?php

namespace App\Modules\PressJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M46.01 A job as the page sends it. Days, steps and where it comes from are checked again by Jobs. Added by hand (batch 28). */
class JobRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['quantity', 'price'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'customer_name', 'size', 'paper', 'colours', 'finishing', 'file_place', 'notes', 'proof_by'];
    }

    public function rules(): array
    {
        return [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'estimate_id' => ['nullable', 'uuid'],
            'estimate_option' => ['nullable', 'integer', 'min:0', 'max:9'],
            'quotation_id' => ['nullable', 'uuid'],
            'quotation_line' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'party_id' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'name' => ['required', ...FieldRules::shortText(120)],
            'kind' => ['required', ...FieldRules::oneOf(PressEstimate::KINDS)],
            'quantity' => ['required', ...FieldRules::count(1, (int) PressSettings::get('quantity_max'))],
            'size' => ['nullable', ...FieldRules::shortText(120)],
            'paper' => ['nullable', ...FieldRules::shortText(200)],
            'colours' => ['nullable', ...FieldRules::shortText(80)],
            'finishing' => ['nullable', ...FieldRules::shortText(300)],
            'file_place' => ['nullable', ...FieldRules::shortText(200)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'urgent' => ['nullable', 'boolean'],
            'proof_on' => ['nullable', 'date_format:Y-m-d'],
            'proof_by' => ['nullable', ...FieldRules::shortText(100)],
            'price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:99999999.99'],
        ];
    }

    /** As Jobs takes it; the price only from who may see prices. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $price = Access::allows('service.press.estimate.view') ? ['price_paisa' => filled($v['price'] ?? null) ? Money::toPaisa((string) $v['price']) : null] : [];

        return array_diff_key($v, ['price' => 1]) + $price;
    }

    public function attributes(): array
    {
        return (array) __('press_jobs.fields');
    }
}
