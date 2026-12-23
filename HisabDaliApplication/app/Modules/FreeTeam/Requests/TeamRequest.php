<?php

namespace App\Modules\FreeTeam\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTeam\Support\TeamSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M47.04 The forms of the team; the route says which one it is. Added by hand (batch 29). */
class TeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['hour', 'percent', 'total', 'amount', 'base', 'day', 'due', 'pay.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'skill', 'note', 'what', 'reason', 'over', 'reference'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.TeamSettings::get('max_sum')];
        $hour = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.TeamSettings::get('max_hour')];
        $day = ['required', ...FieldRules::businessDate()];
        $key = ['required', 'uuid'];
        $person = ['name' => ['required', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'kind' => ['required', Rule::in(FreeTeamPerson::KINDS)], 'membership_id' => ['nullable', 'uuid'], 'skill' => ['nullable', ...FieldRules::shortText(80)],
            'hour' => $hour, 'percent' => ['nullable', ...FieldRules::percent()], 'note' => ['nullable', ...FieldRules::shortText(200)]];

        return match ($this->form()) {
            'person.store' => $person + ['same' => ['nullable', 'boolean']],
            'person.update' => $person,
            'person.away' => ['away' => ['required', 'boolean']],
            'work.store' => ['project_id' => ['required', 'uuid'], 'basis' => ['required', Rule::in(FreeTeamWork::BASES)], 'what' => ['required', ...FieldRules::shortText(120)], 'total' => $sum, 'percent' => ['nullable', ...FieldRules::percent()],
                'day' => $day, 'due' => ['nullable', ...FieldRules::planDate()], 'note' => ['nullable', ...FieldRules::shortText(250)], 'form_key' => $key],
            'work.state' => ['to' => ['required', Rule::in(FreeTeamWork::STATES)], 'reason' => ['nullable', ...FieldRules::shortText(250)]],
            'earn.store' => ['project_id' => ['required', 'uuid'], 'work_id' => ['nullable', 'uuid'], 'basis' => ['required', Rule::in(FreeTeamEarning::BASES)], 'day' => $day, 'hour' => $hour, 'amount' => $sum, 'base' => $sum,
                'what' => ['nullable', ...FieldRules::shortText(120)], 'finished' => ['nullable', 'boolean'], 'yes' => ['nullable', 'boolean'], 'over' => ['nullable', ...FieldRules::shortText(250)], 'form_key' => $key],
            'pay.store' => ['pay' => ['required', 'array', 'max:'.TeamSettings::get('pay_max')], 'pay.*.on' => ['nullable', 'boolean'], 'pay.*.amount' => ['nullable', ...FieldRules::moneyOrZero()],
                'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))], 'day' => $day, 'reference' => ['nullable', ...FieldRules::shortText(60)], 'note' => ['nullable', ...FieldRules::shortText(120)], 'form_key' => $key],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.free_team.earn.store is the form "earn.store". */
    public function form(): string
    {
        return str_replace('panel.free_team.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return (array) __('free_team.fields') + ['pay.*.amount' => __('free_team.fields.amount')];
    }

    /** A sum of the form in paisa; null when it is empty. */
    public function paisa(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }

    /** "12.5" percent to 1250; null when it is empty. */
    public function basisPoints(): ?int
    {
        return blank($this->validated('percent')) ? null : Money::toPaisa((string) $this->validated('percent'));
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    /** Ticked people with a sum. @return array<string, int> person id => paisa */
    public function sums(): array
    {
        return collect((array) $this->validated('pay', []))->filter(fn ($p, $id) => Str::isUuid((string) $id) && ! empty($p['on']) && filled($p['amount'] ?? null))
            ->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => Money::toPaisa((string) $p['amount'])])->all();
    }
}
