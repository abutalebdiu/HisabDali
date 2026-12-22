<?php

namespace App\Modules\Instalments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Modules\Loans\Requests\LoanRequest;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M13.10 Money paid on a plan: an instalment, or (fields that begin with settle_) all of it early. Added by hand (batch 21). */
class InstalmentPayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** "settle_" on the form that pays everything, so that the two forms of the page do not fill each other. */
    public function prefix(): string
    {
        return $this->routeIs('panel.instalments.settle') ? 'settle_' : '';
    }

    protected function numericFields(): array
    {
        return ['amount', 'settle_amount'];
    }

    protected function textFields(): array
    {
        return ['notes', 'settle_notes'];
    }

    public function rules(): array
    {
        $p = $this->prefix();

        return [
            $p.'amount' => ['required', ...FieldRules::money()],
            $p.'voucher_date' => ['required', ...FieldRules::businessDate()],
            $p.'account_id' => ['required', 'uuid', LoanRequest::paymentAccountRule(CurrentBusiness::id())],
            $p.'notes' => ['nullable', ...FieldRules::longText((int) InstalmentSettings::get('notes_max'))],
            $p.'key' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        $names = (array) __('instalments.fields');

        return ['account_id' => $names['pay_account_id']] + $names + collect(['voucher_date', 'account_id', 'notes'])->mapWithKeys(fn (string $k) => ['settle_'.$k => $names[$k === 'account_id' ? 'pay_account_id' : $k]])->all() + ['settle_amount' => $names['settle_amount']];
    }

    /** @return array<string, mixed> */
    public function serviceData(): array
    {
        $v = $this->validated();
        $p = $this->prefix();

        return [
            'amount_paisa' => Num::parse(ltrim((string) $v[$p.'amount'], '+'), 2), 'voucher_date' => $v[$p.'voucher_date'], 'account_id' => $v[$p.'account_id'],
            'notes' => $v[$p.'notes'] ?? null, 'client_uuid' => isset($v[$p.'key']) ? strtolower((string) $v[$p.'key']) : null,
        ];
    }
}
