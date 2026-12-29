<?php

namespace App\Modules\HotelBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelBills\Support\BillSettings;
use App\Modules\HotelBills\Support\StayRules;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M69.04 The rules of a hotel on hours, advance and calling off; every box may stay empty (pattern EventRulesRequest). Added by hand (batch 41). */
class StayRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['advance_value', 'no_show', 'cancel.*.days', 'cancel.*.percent'];
    }

    protected function textFields(): array
    {
        return ['check_in', 'check_out', 'words', 'cancel.*.words'];
    }

    public function rules(): array
    {
        $percent = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'];

        return [
            'check_in' => ['nullable', ...FieldRules::shortText(60)],
            'check_out' => ['nullable', ...FieldRules::shortText(60)],
            'advance_type' => ['nullable', ...FieldRules::oneOf(['percent', 'amount'])],
            'advance_value' => $this->input('advance_type') === 'percent' ? $percent : ['nullable', ...FieldRules::moneyOrZero(), 'max:999999999'],
            'cancel' => ['nullable', 'array', 'max:'.BillSettings::get('rules_rows')],
            'cancel.*' => ['array'],
            'cancel.*.days' => ['nullable', ...FieldRules::count(0, 1000)],
            'cancel.*.percent' => $percent,
            'cancel.*.words' => ['nullable', ...FieldRules::shortText(150)],
            'no_show' => $percent,
            'words' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            filled($this->input('advance_type')) && blank($this->input('advance_value')) && $v->errors()->add('advance_value', __('hotel_bills.errors.advance_value'));
            // A number without "percent or taka" would be dropped without a word; who takes the choice away on purpose had one before.
            blank($this->input('advance_type')) && filled($this->input('advance_value')) && StayRules::of(CurrentBusiness::get())['advance_type'] === null && $v->errors()->add('advance_type', __('validation.required', ['attribute' => __('hotel_bills.fields.advance_type')]));
            $seen = [];

            foreach ((array) $this->input('cancel', []) as $i => $row) {
                $has = [filled($row['days'] ?? null), filled($row['percent'] ?? null)];
                (in_array(true, $has, true) || filled($row['words'] ?? null)) && in_array(false, $has, true) && $v->errors()->add("cancel.$i.days", __('hotel_bills.errors.cancel_row'));
                $has[0] && in_array((int) $row['days'], $seen, true) && $v->errors()->add("cancel.$i.days", __('hotel_bills.errors.cancel_twice'));
                $has[0] && $seen[] = (int) $row['days'];
            }
        }];
    }

    /** As StayRules::save() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $type = $v['advance_type'] ?? null;

        return ['check_in' => $v['check_in'] ?? null, 'check_out' => $v['check_out'] ?? null, 'advance_type' => $type, 'advance_value' => $type === null ? null : (string) $v['advance_value'], 'no_show' => filled($v['no_show'] ?? null) ? (string) $v['no_show'] : null, 'words' => $v['words'] ?? null,
            'cancel' => collect((array) ($v['cancel'] ?? []))->filter(fn ($r) => filled($r['days'] ?? null))->map(fn ($r) => ['days' => (int) $r['days'], 'percent' => (string) $r['percent'], 'words' => $r['words'] ?? null])->values()->all()];
    }

    public function attributes(): array
    {
        $words = (array) __('hotel_bills.fields');

        return ['words' => $words['rule_words']] + $words + ['cancel.*.days' => $words['days'], 'cancel.*.percent' => $words['percent'], 'cancel.*.words' => $words['words']];
    }
}
