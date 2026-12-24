<?php

namespace App\Modules\Depreciation\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Support\BookLedger;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M33.05 The cost of an asset for the books, with the rule of its depreciation. Added by hand (batch 25). */
class BookRequest extends FormRequest
{
    use Confirms;
    use RuleFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['cost', 'paid', 'rate', 'years', 'residual', 'opening', 'bought_on', 'used_from'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $asset = $this->route('asset');
        // With its name in the books already there is only one way, whatever was sent.
        $there = BookLedger::of((string) $asset->business_id, [(string) $asset->getKey()])[(string) $asset->getKey()]['cost'] > 0;
        $this->merge(['not_price' => $this->boolean('not_price'), 'confirmed' => $this->boolean('confirmed'), 'used_from' => $this->input('used_from') ?: $this->input('bought_on')] + ($there ? ['way' => AssetBook::TAGGED] : []));
    }

    public function rules(): array
    {
        $way = $this->input('way');
        $business = CurrentBusiness::id();

        return [
            'form_key' => ['required', 'uuid'],
            'way' => ['required', ...FieldRules::oneOf(AssetBook::WAYS)],
            'account_id' => $way === AssetBook::TAGGED ? ['exclude'] : ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('subtype', 'fixed_asset')->whereNot('code', '1490')],
            'cost' => $way === AssetBook::TAGGED ? ['exclude'] : ['required', ...FieldRules::money()],
            'bought_on' => ['required', ...FieldRules::businessDate()],
            // Batch 30 (M48.05): kept over the page that asks for a yes; read by Funds.
            'fund_id' => ['nullable', 'uuid'], 'fund_sure' => ['nullable', 'boolean'],
            'used_from' => ['required', ...FieldRules::businessDate(), 'after_or_equal:bought_on'],
            'paid' => $way === AssetBook::NOW ? ['nullable', ...FieldRules::moneyOrZero(), 'lte:cost'] : ['exclude'],
            'payment_account_id' => $way === AssetBook::NOW ? ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('is_payment_account', true)] : ['exclude'],
            'party_id' => $way === AssetBook::NOW ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)] : ['exclude'],
            'not_price' => ['boolean'],
            'confirmed' => ['boolean'],
        ] + $this->ruleRules();
    }

    /** @return array<string, mixed> as Books::plan() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $cost = self::paisa($v['cost'] ?? null) ?? 0;

        return ['form_key' => (string) $v['form_key'], 'way' => (string) $v['way'], 'account_id' => $v['account_id'] ?? null, 'cost_paisa' => $cost, 'bought_on' => (string) $v['bought_on'], 'used_from' => (string) $v['used_from'],
            // An empty box is all of it.
            'paid_paisa' => self::paisa($v['paid'] ?? null) ?? $cost, 'payment_account_id' => $v['payment_account_id'] ?? null, 'party_id' => $v['party_id'] ?? null, 'not_price' => (bool) $v['not_price']] + $this->rule();
    }

    public function attributes(): array
    {
        return (array) __('depreciation.fields');
    }
}
