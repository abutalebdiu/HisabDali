<?php

namespace App\Modules\GearHires\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M68.05 The steps of a hire: given out, come back, charges, money, bill, calling off. Added by hand (batch 41). */
class HireStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['counts.*', 'came.*.whole', 'came.*.broken', 'came.*.missing', 'damages.*', 'late', 'paid', 'deposit', 'keep', 'back'];
    }

    protected function textFields(): array
    {
        return ['words', 'reason', 'override_reason'];
    }

    public function rules(): array
    {
        $most = 'max:'.GearSettings::get('gears_max');
        $count = ['nullable', ...FieldRules::count(0, (int) GearSettings::get('qty_max'))];
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999999'];
        $words = ['nullable', GearHireRequest::NUMBER, ...FieldRules::shortText(200)];

        return [
            'form_key' => ['required', 'uuid'], 'gone_on' => ['nullable', 'date_format:Y-m-d'], 'day' => ['nullable', 'date_format:Y-m-d'], 'counts' => ['nullable', 'array', $most], 'counts.*' => $count,
            'came' => ['nullable', 'array', $most], 'came.*' => ['array'], 'came.*.whole' => $count, 'came.*.broken' => $count, 'came.*.missing' => $count, 'rest' => ['nullable', 'boolean'], 'words' => $words,
            'late' => $money, 'damages' => ['nullable', 'array', $most], 'damages.*' => $money, 'paid' => $money, 'deposit' => $money, 'keep' => $money, 'back' => $money, 'stay' => ['nullable', 'boolean'], 'billed_on' => ['nullable', 'date_format:Y-m-d'],
            'seen' => ['nullable', 'string', 'max:60'], 'reason' => $words, 'override_reason' => $words,
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
        ];
    }

    /** @return array<string, mixed> with amount, keep_paisa, back_paisa, late_paisa, damages_paisa */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka): ?int => filled($taka) ? Money::toPaisa((string) $taka) : null;

        return $v + ['amount' => $v['paid'] ?? null, 'keep_paisa' => (int) $paisa($v['keep'] ?? null), 'back_paisa' => (int) $paisa($v['back'] ?? null), 'late_paisa' => (int) $paisa($v['late'] ?? null), 'damages_paisa' => array_map($paisa, (array) ($v['damages'] ?? []))];
    }

    public function messages(): array
    {
        return array_fill_keys(['words.not_regex', 'reason.not_regex', 'override_reason.not_regex'], __('event_bookings.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $words = (array) __('gear_hires.fields');

        return $words + ['counts.*' => $words['qty'], 'came.*.whole' => $words['whole'], 'came.*.broken' => $words['broken'], 'came.*.missing' => $words['missing'], 'damages.*' => $words['damage']];
    }
}
