<?php

namespace App\Modules\Depreciation\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M33.05 An asset sold, given up or lost. Added by hand (batch 25). */
class DisposalRequest extends FormRequest
{
    use Confirms;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'received', 'gone_on'];
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        $sold = $this->input('kind') === AssetDisposal::SOLD;
        $business = CurrentBusiness::id();

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(AssetDisposal::KINDS)],
            'gone_on' => ['required', ...FieldRules::businessDate()],
            'price' => $sold ? ['required', ...FieldRules::money()] : ['exclude'],
            'received' => $sold ? ['nullable', ...FieldRules::moneyOrZero(), 'lte:price'] : ['exclude'],
            'payment_account_id' => $sold ? ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('is_payment_account', true)] : ['exclude'],
            'party_id' => $sold ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)] : ['exclude'],
            // Why it was given up or how it was lost: the register keeps a reason.
            'why' => [$sold ? 'nullable' : 'required', 'min:3', ...FieldRules::shortText((int) DepreciationSettings::get('note'))],
            'confirmed' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> as Disposals::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $price = blank($v['price'] ?? null) ? 0 : Money::toPaisa((string) $v['price']);

        return ['form_key' => (string) $v['form_key'], 'kind' => (string) $v['kind'], 'gone_on' => (string) $v['gone_on'], 'price_paisa' => $price, 'received_paisa' => blank($v['received'] ?? null) ? $price : Money::toPaisa((string) $v['received']),
            'payment_account_id' => $v['payment_account_id'] ?? null, 'party_id' => $v['party_id'] ?? null, 'reason' => $v['why'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('depreciation.fields');
    }
}
