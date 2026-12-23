<?php

namespace App\Modules\FreeRenewals\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Document;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\FreeRenewals\Support\RenewalSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M47.05 The forms of renewals; the route says which one it is. Nothing here takes a password, a code or a key. Added by hand (batch 29). */
class RenewalRequest extends FormRequest
{
    /** "password: …", "পাসওয়ার্ড …", "auth code: …" in free words. */
    private const SECRET = '/(?:pass\s?word|pass\s?code|\bpwd\b|পাসওয়ার্ড|পাসওয়ার্ড|(?:auth|epp|recovery|backup)[\s\-]?codes?|(?:api|secret|private|licen[cs]e)[\s\-]?keys?|\bpin\b|পিন)\s*(?:is|হলো|হল)?\s*[:=\-]\s*\S/iu';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['months', 'cost', 'price', 'ends_on', 'until', 'day'];
    }

    protected function textFields(): array
    {
        // "30, 7, 1" is a list: as a number the commas would go and leave 3071.
        return ['name', 'provider', 'notes', 'note', 'reason', 'days'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero()];
        $currency = Rule::in(array_keys(Fx::currencies()));
        $key = ['required', 'uuid'];
        $file = ['nullable', 'file', 'mimes:'.implode(',', (array) config('hisabdali.documents.mimes')), 'max:'.(int) config('hisabdali.documents.max_kb')];

        return match ($this->form()) {
            'store', 'update' => ['party_id' => ['required', 'uuid'], 'project_id' => ['nullable', 'uuid'], 'kind' => ['required', Rule::in(RenewalSettings::kinds())], 'name' => ['required', ...FieldRules::shortText(120)], 'provider' => ['nullable', ...FieldRules::shortText(80)],
                'payer' => ['required', Rule::in(FreeRenewal::PAYERS)], 'ends_on' => ['required', ...FieldRules::planDate(), 'before:2100-01-01'], 'months' => ['required', ...FieldRules::count(1, (int) RenewalSettings::get('max_months'))], 'auto_renew' => ['nullable', 'boolean'],
                'cost' => $sum, 'cost_currency' => ['nullable', 'required_with:cost', $currency], 'price' => $sum, 'price_currency' => ['nullable', 'required_with:price', $currency], 'notes' => ['nullable', ...FieldRules::shortText(300)]] + ($this->form() === 'store' ? ['form_key' => $key, 'paper' => $file] : []),
            'renew' => ['until' => ['required', ...FieldRules::planDate(), 'before:2100-01-01'], 'day' => ['required', ...FieldRules::businessDate()], 'cost' => $sum, 'account_id' => ['nullable', 'uuid', 'required_with:cost', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
                'draft' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::shortText(200)], 'paper' => $file, 'form_key' => $key],
            'end' => ['end' => ['required', 'boolean'], 'reason' => ['nullable', ...FieldRules::shortText(250)]],
            'settings' => ['renewal_notice' => ['nullable', 'boolean'], 'days' => ['nullable', 'string', 'max:60']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (['name', 'provider', 'notes', 'note', 'reason'] as $field) {
                is_string($this->input($field)) && preg_match(self::SECRET, $this->input($field)) === 1 && $validator->errors()->add($field, __('free_renewals.errors.secret'));
            }

            if ($this->form() === 'settings') {
                $days = ExpiryMath::parseDays($this->input('days'), (int) RenewalSettings::get('max_days'));
                ($days === null || $days === [] || count($days) > (int) RenewalSettings::get('max_steps')) && $validator->errors()->add('days', __('free_renewals.errors.days', ['max' => Display::number((int) RenewalSettings::get('max_steps'))]));
            }

            $paper = $this->file('paper');

            if ($paper instanceof UploadedFile && ! $validator->errors()->has('paper')) {
                $business = CurrentBusiness::get();
                $owner = $this->route('renewal') instanceof FreeRenewal ? (string) $this->route('renewal')->party_id : (string) $this->input('party_id');
                DocumentStore::wouldOverflow($business, (int) $paper->getSize()) && $validator->errors()->add('paper', __('documents.storage_full'));
                // M25.03: the same file once for each owner.
                Document::query()->active()->where('documentable_type', 'party')->where('documentable_id', $owner)->where('sha256', hash_file('sha256', $paper->getRealPath()))->exists() && $validator->errors()->add('paper', __('documents.same_file'));
            }
        }];
    }

    /** panel.free_renewals.renew is the form "renew". */
    public function form(): string
    {
        return str_replace('panel.free_renewals.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return (array) __('free_renewals.fields');
    }

    /** A sum in hundredths of its currency; null when it is empty. */
    public function minor(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }

    /** @return list<int> */
    public function reminderDays(): array
    {
        return ExpiryMath::parseDays($this->input('days'), (int) RenewalSettings::get('max_days')) ?? [];
    }
}
