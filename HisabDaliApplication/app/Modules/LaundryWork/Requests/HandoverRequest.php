<?php

namespace App\Modules\LaundryWork\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M43.03 Clothes are handed over at the counter: which pieces, who took them, and the money. Added by hand (batch 27). */
class HandoverRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['payments.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    protected function textFields(): array
    {
        return ['person', 'override_reason', 'new_name'];
    }

    public function rules(): array
    {
        return [
            'pieces' => ['required', 'array', 'min:1', 'max:300'], 'pieces.*' => ['uuid'], 'person' => ['nullable', ...FieldRules::personName()], 'form_key' => ['required', 'uuid'],
            'new_name' => ['nullable', ...FieldRules::personName()], 'new_mobile' => ['nullable', ...FieldRules::mobile()],
        ] + $this->payRules();
    }

    /** What Bills::take() wants, or null when this person takes no money. @return array{payments: list<array{account_id: string, amount: ?string}>, more: array<string, mixed>}|null */
    public function money(): ?array
    {
        if (! Access::allows('service.laundry.bill.create')) {
            return null;
        }

        $pay = $this->pay();

        return ['payments' => $pay['payments'], 'more' => array_filter(['new_name' => $this->validated('new_name'), 'new_mobile' => $this->validated('new_mobile'), 'override_reason' => $pay['override_reason']], filled(...)) + ['auto_pay' => $pay['auto_pay'], 'form_key' => $this->validated('form_key')]];
    }

    public function attributes(): array
    {
        return (array) __('laundry_work.fields') + $this->payNames();
    }

    public function messages(): array
    {
        return ['pieces.required' => __('laundry_work.errors.none')];
    }
}
