<?php

namespace App\Modules\EduPay\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Support\PaySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M74.04 A month written, money given, something taken back; the route says which one it is. Added by hand (batch 44). */
class PayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['month', 'until', 'day', 'pay.*.amount', 'rows.*.more', 'rows.*.less'];
    }

    protected function textFields(): array
    {
        return ['reason', 'reference'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.PaySettings::get('max_more')];
        $day = ['required', ...FieldRules::businessDate()];
        $many = ['required', 'array', 'max:'.PaySettings::get('pay_max')];

        return match (str_replace('panel.coaching_pay.', '', (string) $this->route()?->getName())) {
            'month.store' => ['month' => ['required', 'date_format:Y-m'], 'until' => ['nullable', ...FieldRules::planDate()], 'teacher' => ['nullable', 'string', 'uuid'], 'day' => $day, 'form_key' => ['required', 'uuid'], 'rows' => $many, 'rows.*' => ['array'],
                'rows.*.on' => ['nullable', 'boolean'], 'rows.*.seen' => ['nullable', 'string', 'max:40'], 'rows.*.more' => $sum, 'rows.*.more_why' => ['nullable', 'string', Rule::in(EduPaySlip::MORE)], 'rows.*.less' => $sum, 'rows.*.less_why' => ['nullable', 'string', Rule::in(EduPaySlip::LESS)]],
            'give.store' => ['pay' => $many, 'pay.*' => ['array'], 'pay.*.on' => ['nullable', 'boolean'], 'pay.*.amount' => ['nullable', ...FieldRules::moneyOrZero()], 'account_id' => ['required', 'string', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
                'day' => $day, 'reference' => ['nullable', ...FieldRules::shortText(60)], 'form_key' => ['required', 'uuid']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    public function attributes(): array
    {
        $f = (array) __('edu_pay.fields');

        return $f + ['pay.*.amount' => $f['amount'], 'rows.*.more' => $f['more'], 'rows.*.more_why' => $f['more_why'], 'rows.*.less' => $f['less'], 'rows.*.less_why' => $f['less_why']];
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    /** Ticked teachers with a sum. @return array<string, int> teacher id => paisa */
    public function sums(): array
    {
        return collect((array) $this->validated('pay', []))->filter(fn ($p, $id) => Str::isUuid((string) $id) && ! empty($p['on']) && filled($p['amount'] ?? null))
            ->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => Money::toPaisa((string) $p['amount'])])->all();
    }

    /** Ticked rows of a month. @return array<string, array{seen: string, more: int, more_why: ?string, less: int, less_why: ?string}> */
    public function rows(): array
    {
        $paisa = fn (mixed $v) => blank($v) ? 0 : Money::toPaisa((string) $v);

        return collect((array) $this->validated('rows', []))->filter(fn ($r, $id) => Str::isUuid((string) $id) && ! empty($r['on']))
            ->mapWithKeys(fn (array $r, string $id) => [strtolower($id) => ['seen' => (string) ($r['seen'] ?? ''), 'more' => $paisa($r['more'] ?? null), 'more_why' => $r['more_why'] ?? null, 'less' => $paisa($r['less'] ?? null), 'less_why' => $r['less_why'] ?? null]])->all();
    }
}
