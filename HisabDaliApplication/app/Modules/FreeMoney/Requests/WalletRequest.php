<?php

namespace App\Modules\FreeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M47.03 A new wallet with what stands there, or another name and usual fee. Added by hand (batch 29). */
class WalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['usual_fee', 'opening', 'opening_rate'];
    }

    protected function textFields(): array
    {
        return ['name', 'note'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', ...FieldRules::shortText(60)], 'kind' => ['required', ...FieldRules::oneOf(FreeWallet::KINDS)], 'usual_fee' => ['nullable', ...FieldRules::percent()], 'note' => ['nullable', ...FieldRules::shortText(200)],
        ] + ($this->route('wallet') !== null ? [] : [
            'form_key' => ['required', 'uuid'], 'currency' => ['required', ...FieldRules::oneOf(array_keys(Fx::currencies()))],
            'opening' => ['nullable', ...FieldRules::moneyOrZero()], 'opening_rate' => ['nullable', ...Fx::rateRules()], 'opening_day' => ['nullable', ...FieldRules::businessDate()],
        ]);
    }

    public function attributes(): array
    {
        return collect(['name', 'kind', 'usual_fee', 'note', 'currency', 'opening', 'opening_rate', 'opening_day'])->mapWithKeys(fn (string $f) => [$f => __('free_money.fields.'.$f)])->all();
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        // "12.5" percent is 1250 hundredths of a percent.
        $data['usual_fee_bp'] = blank($data['usual_fee'] ?? null) ? null : Money::toPaisa((string) $data['usual_fee']);
        $data['opening'] = Fx::minor($data['opening'] ?? null);

        return $data;
    }
}
