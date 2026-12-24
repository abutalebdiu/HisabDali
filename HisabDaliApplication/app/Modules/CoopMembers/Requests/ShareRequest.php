<?php

namespace App\Modules\CoopMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M49.01 The forms of the admission fee and the shares, and of taking one back; the route says which one it is. Added by hand (batch 30). */
class ShareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['fee', 'count', 'paid', 'old_count', 'old_paid'];
    }

    protected function textFields(): array
    {
        return ['note', 'approved_words', 'reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.CoopSettings::get('money_max') * 100];
        $count = FieldRules::count(1, (int) CoopSettings::get('shares_max'));
        $both = ['day' => ['required', ...FieldRules::businessDate()], 'note' => ['nullable', ...FieldRules::shortText(200)], 'form_key' => ['required', 'uuid']];
        $account = ['account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))]];

        return match ($this->form()) {
            'take.store' => $both + $account + ['fee' => $sum, 'count' => ['nullable', ...FieldRules::count(0, (int) CoopSettings::get('shares_max'))], 'paid' => $sum],
            // Fields of their own: the form stands under the other one on the same page.
            'old.store' => ['old_day' => $both['day'], 'old_key' => ['required', 'uuid'], 'old_count' => ['required', ...$count], 'old_paid' => ['required', ...FieldRules::money(), 'max:'.CoopSettings::get('money_max') * 100]],
            'hand.store' => $both + ['count' => ['required', ...$count], 'to' => ['required', 'uuid'], 'approved_on' => ['required', ...FieldRules::businessDate()], 'approved_words' => ['required', ...FieldRules::shortText(200)]],
            'back.store' => $both + $account + ['count' => ['required', ...$count], 'yes' => ['nullable', 'boolean']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.coop_members.take.store is the form "take.store". */
    private function form(): string
    {
        return str_replace('panel.coop_members.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return ['old_count' => __('coop_members.fields.count'), 'old_day' => __('coop_members.fields.day'), 'old_key' => __('coop_members.fields.form_key')] + (array) __('coop_members.fields');
    }

    /** A sum of the form in paisa; null when it is empty. */
    public function paisa(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }
}
