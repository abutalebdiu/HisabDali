<?php

namespace App\Modules\MessMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeMoney\Support\HomeMoneySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M54.03 A cost of the mess; whether heading, place and person are of this mess is asked by Support\MessCosts. Added by hand (batch 33). */
class MessCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'sum' => ['required', ...FieldRules::money(), 'max:'.\App\Modules\Mess\Support\MessSettings::get('money_max')],
            'head' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'from' => ['required', 'string', 'max:40'],
            'who' => ['nullable', 'uuid'],
            'words' => ['nullable', ...FieldRules::shortText(400)],
            'form_key' => ['required', 'uuid'],
            'photo' => ['nullable', 'file', 'mimes:'.implode(',', (array) HomeMoneySettings::get('photo_mimes')), 'max:'.(int) HomeMoneySettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'],
        ];
    }

    public function messages(): array
    {
        return ['head.required' => __('mess_money.errors.head'), 'from.required' => __('mess_money.errors.place'), 'photo.dimensions' => __('mess_money.errors.photo'), 'photo.mimes' => __('mess_money.errors.photo')];
    }

    /** @return array<string, mixed> for MessCosts::write() */
    public function values(): array
    {
        $data = $this->validated();

        return ['head' => strtolower($data['head']), 'paisa' => Money::toPaisa((string) $data['sum']), 'day' => $data['day'], 'from' => $data['from'], 'who' => $data['who'] ?? null, 'words' => $data['words'] ?? null, 'key' => $data['form_key']];
    }

    public function photo(): ?UploadedFile
    {
        return $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null;
    }

    public function attributes(): array
    {
        return (array) __('mess_money.fields');
    }
}
