<?php

namespace App\Modules\PressStock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;

/** M46.04 What a job used: reams and sheets, or the unit of the item, of which spoilt. Digits in Bangla or English; a row without a quantity is left out. Added by hand (batch 29). */
class UseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.packs', 'rows.*.qty', 'rows.*.spoilt'];
    }

    protected function textFields(): array
    {
        return ['own_words', 'note', 'rows.*.spoilt_words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // The number of the row stays, so that a message stands at its own row.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && (filled($r['packs'] ?? null) || filled($r['qty'] ?? null) || filled($r['spoilt'] ?? null)))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'job_id' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'store_id' => ['nullable', 'uuid'],
            'own_words' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'rows' => ['nullable', 'array', 'max:'.(int) PressSettings::get('use_rows_max')],
            'rows.*.item_id' => ['required', 'uuid'],
            'rows.*.packs' => ['nullable', ...FieldRules::count(0, 100000)],
            'rows.*.qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
            'rows.*.spoilt' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
            'rows.*.spoilt_words' => ['nullable', ...FieldRules::shortText(120)],
        ];
    }

    public function attributes(): array
    {
        $f = (array) __('press_stock.fields');

        return $f + ['rows.*.item_id' => $f['item'], 'rows.*.packs' => $f['packs'], 'rows.*.qty' => $f['qty'], 'rows.*.spoilt' => $f['spoilt'], 'rows.*.spoilt_words' => $f['spoilt_words']];
    }

    /** @return array<string, mixed> as Support\PaperUse::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'rows' => $v['rows'] ?? []] + $v;
    }
}
