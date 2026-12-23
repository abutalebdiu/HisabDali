<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M40.04 The list of a night: one button of one vehicle, or one button for all that are ticked. Added by hand (batch 26). */
class SheetRequest extends FormRequest
{
    public const DO = ['now', 'credit', 'absent'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['night', 'rows.*.before', 'rows.*.after'];
    }

    public function rules(): array
    {
        return [
            'night' => ['required', ...FieldRules::businessDate()], 'account_id' => ['nullable', 'uuid'],
            'do' => ['nullable', 'string', 'max:60'], 'all' => ['nullable', ...FieldRules::oneOf(self::DO)],
            'picked' => ['nullable', 'array', 'max:'.(int) ChargingSettings::get('rows_max')], 'picked.*' => ['string', 'max:36'],
            'rows' => ['nullable', 'array', 'max:'.(int) ChargingSettings::get('rows_max')], 'rows.*' => ['array'], 'rows.*.before' => ['nullable', 'string', 'max:20'], 'rows.*.after' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** What was pressed: the vehicles and what happened to them. @return array{0: list<string>, 1: ?string} */
    public function pressed(): array
    {
        if (preg_match('/^([0-9a-f-]{36}):([a-z]+)$/', (string) $this->validated('do'), $m) === 1 && in_array($m[2], self::DO, true)) {
            return [[$m[1]], $m[2]];
        }

        $all = $this->validated('all');

        return [$all === null ? [] : array_values(array_unique(array_filter((array) $this->validated('picked'), fn ($id) => Str::isUuid($id)))), $all];
    }

    /** @return array{state: string, paid_by: string} */
    public static function meaning(string $do): array
    {
        return ['state' => $do === 'absent' ? ChargingLog::ABSENT : ChargingLog::CHARGED, 'paid_by' => $do === 'credit' ? 'credit' : 'now'];
    }

    public function attributes(): array
    {
        return (array) __('charging.fields');
    }
}
