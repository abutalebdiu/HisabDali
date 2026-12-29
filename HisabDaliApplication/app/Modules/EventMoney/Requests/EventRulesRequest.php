<?php

namespace App\Modules\EventMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\EventMoney\Support\EventRules;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M68.03 The rules of a business on advance, dues and calling off; every box may stay empty. Added by hand (batch 40). */
class EventRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['advance_value', 'rest_days', 'cancel.*.days', 'cancel.*.percent'];
    }

    protected function textFields(): array
    {
        return ['move', 'cancel.*.words'];
    }

    public function rules(): array
    {
        $percent = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'];

        return [
            'advance_type' => ['nullable', ...FieldRules::oneOf(['percent', 'amount'])],
            'advance_value' => $this->input('advance_type') === 'percent' ? $percent : ['nullable', ...FieldRules::moneyOrZero(), 'max:999999999'],
            'rest' => ['nullable', ...FieldRules::oneOf(['before', 'day', 'after'])],
            'rest_days' => ['nullable', ...FieldRules::count(0, 365)],
            'cancel' => ['nullable', 'array', 'max:'.EventSettings::get('rules_rows')],
            'cancel.*' => ['array'],
            'cancel.*.days' => ['nullable', ...FieldRules::count(0, 1000)],
            'cancel.*.percent' => $percent,
            'cancel.*.words' => ['nullable', ...FieldRules::shortText(150)],
            'move' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            filled($this->input('advance_type')) && blank($this->input('advance_value')) && $v->errors()->add('advance_value', __('event_money.errors.advance_value'));
            // A number without "percent or taka" would be dropped without a word (mended in batch 41); who takes the choice away on purpose had one before.
            blank($this->input('advance_type')) && filled($this->input('advance_value')) && EventRules::of(CurrentBusiness::get())['advance_type'] === null && $v->errors()->add('advance_type', __('validation.required', ['attribute' => __('event_money.fields.advance_type')]));
            in_array($this->input('rest'), ['before', 'after'], true) && blank($this->input('rest_days')) && $v->errors()->add('rest_days', __('event_money.errors.rest_days'));
            $seen = [];

            foreach ((array) $this->input('cancel', []) as $i => $row) {
                $has = [filled($row['days'] ?? null), filled($row['percent'] ?? null)];
                (in_array(true, $has, true) || filled($row['words'] ?? null)) && in_array(false, $has, true) && $v->errors()->add("cancel.$i.days", __('event_money.errors.cancel_row'));
                $has[0] && in_array((int) $row['days'], $seen, true) && $v->errors()->add("cancel.$i.days", __('event_money.errors.cancel_twice'));
                $has[0] && $seen[] = (int) $row['days'];
            }
        }];
    }

    /** As EventRules::save() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $type = $v['advance_type'] ?? null;
        $rest = $v['rest'] ?? null;

        return ['advance_type' => $type, 'advance_value' => $type === null ? null : (string) $v['advance_value'], 'rest' => $rest, 'rest_days' => in_array($rest, ['before', 'after'], true) ? (int) $v['rest_days'] : null, 'move' => $v['move'] ?? null,
            'cancel' => collect((array) ($v['cancel'] ?? []))->filter(fn ($r) => filled($r['days'] ?? null))->map(fn ($r) => ['days' => (int) $r['days'], 'percent' => (string) $r['percent'], 'words' => $r['words'] ?? null])->values()->all()];
    }

    public function attributes(): array
    {
        $words = (array) __('event_money.fields');

        return $words + ['cancel.*.days' => $words['days'], 'cancel.*.percent' => $words['percent'], 'cancel.*.words' => $words['words']];
    }
}
