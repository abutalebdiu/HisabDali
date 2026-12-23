<?php

namespace App\Modules\ConLabour\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConLabour\Support\ConLabourSettings;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * M45.03 The attendance of a site and day: people[<party id>][mark] = absent,
 * full or half with a rate and overtime, and gangs[i] with a leader, a trade
 * and a number of people. Added by hand (batch 28).
 */
class SheetRequest extends FormRequest
{
    public const MARKS = ['absent', 'full', 'half'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['worked_on', 'people.*.rate', 'people.*.overtime', 'people.*.overtime_rate', 'gangs.*.headcount', 'gangs.*.rate'];
    }

    protected function textFields(): array
    {
        return ['work'];
    }

    public function rules(): array
    {
        $rate = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.LabourSettings::get('max_daily_rate')];

        return [
            'project_id' => ['required', 'uuid'], 'worked_on' => ['required', ...FieldRules::businessDate()], 'work' => ['nullable', ...FieldRules::shortText(80)],
            'form_key' => ['required', 'uuid'], 'yes' => ['nullable', 'boolean'],
            'people' => ['nullable', 'array', 'max:'.LabourSettings::get('sheet_max_rows')],
            'people.*.mark' => ['nullable', ...FieldRules::oneOf(self::MARKS)],
            'people.*.rate' => $rate, 'people.*.overtime_rate' => $rate,
            'people.*.overtime' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.ConLabourSettings::get('max_overtime_hours')],
            'gangs' => ['nullable', 'array', 'max:'.ConLabourSettings::get('max_gang_lines')],
            'gangs.*.party_id' => ['nullable', 'uuid', 'required_with:gangs.*.headcount'],
            'gangs.*.trade' => ['nullable', ...FieldRules::oneOf(ConLabourSettings::trades())],
            'gangs.*.headcount' => ['nullable', ...FieldRules::count(1, (int) ConLabourSettings::get('max_headcount'))],
            'gangs.*.mark' => ['nullable', ...FieldRules::oneOf(['full', 'half'])], 'gangs.*.rate' => $rate,
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_keys((array) $this->input('people', [])) as $id) {
                Str::isUuid((string) $id) || $validator->errors()->add('people', (string) __('con_labour.errors.not_worker'));
            }

            foreach ((array) $this->input('gangs', []) as $i => $g) {
                if (is_array($g) && filled($g['headcount'] ?? null) && blank($g['trade'] ?? null)) {
                    $validator->errors()->add("gangs.{$i}.trade", (string) __('con_labour.errors.trade_missing'));
                }
            }
        }];
    }

    public function attributes(): array
    {
        $names = (array) __('con_labour.fields');

        return ['project_id' => $names['project_id'], 'worked_on' => $names['day'], 'work' => $names['work'], 'people.*.rate' => $names['rate'], 'people.*.overtime' => $names['overtime'], 'people.*.overtime_rate' => $names['overtime_rate'],
            'gangs.*.party_id' => $names['leader'], 'gangs.*.trade' => $names['trade'], 'gangs.*.headcount' => $names['headcount'], 'gangs.*.rate' => $names['gang_rate']];
    }

    /** Those who were there. @return array<string, array{mark: string, rate: ?int, overtime: ?string, overtime_rate: ?int}> */
    public function people(): array
    {
        return collect((array) $this->validated('people', []))->filter(fn ($p) => in_array($p['mark'] ?? 'absent', ['full', 'half'], true))
            ->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => ['mark' => $p['mark'], 'rate' => self::paisa($p['rate'] ?? null), 'overtime' => $p['overtime'] ?? null, 'overtime_rate' => self::paisa($p['overtime_rate'] ?? null)]])->all();
    }

    /** Lines with people in them. @return array<int, array{party_id: string, trade: string, headcount: int, mark: string, rate: ?int}> */
    public function gangs(): array
    {
        return collect((array) $this->validated('gangs', []))->filter(fn ($g) => filled($g['party_id'] ?? null) && filled($g['headcount'] ?? null))
            ->map(fn (array $g) => ['party_id' => strtolower($g['party_id']), 'trade' => $g['trade'], 'headcount' => (int) $g['headcount'], 'mark' => $g['mark'] ?? 'full', 'rate' => self::paisa($g['rate'] ?? null)])->all();
    }

    /** @return array{work: ?string, key: string, yes: bool, rates: bool} */
    public function form(): array
    {
        return ['work' => $this->validated('work'), 'key' => strtolower((string) $this->validated('form_key')), 'yes' => $this->boolean('yes'), 'rates' => Access::allows('service.contractor.labour.manage')];
    }

    private static function paisa(mixed $taka): ?int
    {
        return blank($taka) ? null : Money::toPaisa((string) $taka);
    }
}
