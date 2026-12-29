<?php

namespace App\Modules\BrickDadons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\BrickDadons\Support\DadonSettings;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** M72.03 The forms of money given ahead, of what was agreed for a season and of settling; the route says which one it is. Added by hand (batch 42). */
class DadonRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'agreed_on', 'amount', 'rate', 'people', 'off', 'pay', 'back'];
    }

    protected function textFields(): array
    {
        return ['words', 'reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $account = ['uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))];
        $most = 'max:'.DadonSettings::get('max_sum');
        $day = ['required', ...FieldRules::businessDate(), 'after_or_equal:'.CarbonImmutable::now('Asia/Dhaka')->subDays((int) DadonSettings::get('back_days'))->toDateString()];
        $sum = ['nullable', ...FieldRules::moneyOrZero(), $most];

        return match ($this->form()) {
            'dadons.store' => ['form_key' => ['required', 'uuid'], 'operation_id' => ['required', 'uuid'], 'party_id' => ['required', 'uuid'], 'day' => $day, 'amount' => ['required', ...FieldRules::money(), $most], 'account_id' => ['required', ...$account], 'words' => ['nullable', ...FieldRules::shortText(200)]],
            'dadons.settle.store' => ['form_key' => ['required', 'uuid'], 'operation_id' => ['required', 'uuid'], 'seen' => ['required', 'string', 'regex:/^-?\d{1,18}:-?\d{1,18}$/'], 'day' => $day, 'off' => $sum, 'pay' => $sum, 'account_id' => ['nullable', ...$account],
                'rest' => ['nullable', ...FieldRules::oneOf(Settling::RESTS)], 'back' => $sum, 'back_account_id' => ['nullable', ...$account], 'sure' => ['nullable', 'boolean'], 'words' => ['nullable', ...FieldRules::shortText(200)]],
            'deals.store', 'deals.update' => ($this->isMethod('POST') ? ['operation_id' => ['required', 'uuid'], 'sardar_id' => ['required', 'uuid'], 'work' => ['required', ...FieldRules::oneOf(BrickSardar::WORKS)]] : [])
                + ['rate' => ['nullable', ...FieldRules::money(), 'max:'.DadonSettings::get('max_rate')], 'people' => ['nullable', ...FieldRules::count(1, (int) DadonSettings::get('people_max'))], 'agreed_on' => $day, 'words' => ['nullable', ...FieldRules::longText(1000)]],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.brick_dadons.settle.store is the form "dadons.settle.store". */
    public function form(): string
    {
        return str_replace('panel.brick_', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return (array) __('brick_dadons.fields');
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    private function paisa(string $field): int
    {
        $v = $this->validated($field);

        return blank($v) ? 0 : Money::toPaisa((string) $v);
    }

    /** @return array<string, mixed> as Dadons::give takes it */
    public function dadon(): array
    {
        $v = $this->validated();

        return ['form_key' => $this->key(), 'operation_id' => strtolower($v['operation_id']), 'party_id' => strtolower($v['party_id']), 'day' => $v['day'], 'paisa' => $this->paisa('amount'), 'account_id' => $v['account_id'], 'words' => $v['words'] ?? null];
    }

    /** @return array<string, mixed> as Settling::save takes it */
    public function settling(): array
    {
        $v = $this->validated();

        return ['form_key' => $this->key(), 'day' => $v['day'], 'seen' => $v['seen'], 'off_paisa' => $this->paisa('off'), 'pay_paisa' => $this->paisa('pay'), 'account_id' => $v['account_id'] ?? null, 'rest' => $v['rest'] ?? Settling::STAY, 'back_paisa' => $this->paisa('back'), 'back_account_id' => $v['back_account_id'] ?? null, 'sure' => $this->boolean('sure'), 'words' => $v['words'] ?? null];
    }

    /** @return array<string, mixed> as Deals::save takes it: the rate only from who may see and set wages */
    public function deal(): array
    {
        $v = $this->validated();

        return array_intersect_key($v, array_flip(['operation_id', 'sardar_id', 'work'])) + ['people' => filled($v['people'] ?? null) ? (int) $v['people'] : null, 'agreed_on' => $v['agreed_on'], 'words' => $v['words'] ?? null]
            + (self::setsRate() ? ['rate_paisa' => $this->paisa('rate') ?: null] : []);
    }

    public static function setsRate(): bool
    {
        return Access::allows('commerce.brick.wage.view') && Access::allows('commerce.brick.wage.manage');
    }
}
