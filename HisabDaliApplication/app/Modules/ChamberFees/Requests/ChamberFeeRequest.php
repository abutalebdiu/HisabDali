<?php

namespace App\Modules\ChamberFees\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberFees\Support\VisitFeeSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M76.02 Taking the fee of a visit, and taking a receipt back. No field for a name or a word about the patient. Added by hand (batch 44). */
class ChamberFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open which form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['taken', 'day'];
    }

    public function rules(): array
    {
        if ($this->routeIs('panel.chamber_fees.receipt.undo')) {
            return ['reason' => ['required', ...FieldRules::oneOf(VisitFees::UNDO)]];
        }

        return [
            'serial' => ['nullable', 'string', 'uuid'],
            // Without a serial: the sitting of today it is given in, and the yes the serials ask for (it is full, or over).
            'sitting' => ['nullable', 'string', 'uuid'],
            'place' => ['nullable', 'uuid'], // which of several chambers (M76.04)
            'sure' => ['nullable', 'boolean'],
            'kind' => ['required', ...FieldRules::oneOf(ChamberFeeRate::KINDS)],
            // Empty = the whole fee of the list.
            'taken' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.VisitFeeSettings::get('money_max')],
            'why' => ['nullable', ...FieldRules::oneOf(ChamberFee::WHY)],
            'account_id' => ['nullable', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'day' => ['nullable', ...FieldRules::businessDate()],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** What was taken in paisa; null = the whole fee. */
    public function taken(): ?int
    {
        return blank($this->validated('taken')) ? null : Money::toPaisa((string) $this->validated('taken'));
    }

    public function attributes(): array
    {
        return (array) __('chamber_fees.fields');
    }
}
