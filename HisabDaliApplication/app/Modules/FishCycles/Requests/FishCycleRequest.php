<?php

namespace App\Modules\FishCycles\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Support\CycleSettings;
use App\Modules\FishPonds\Support\PondSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M85.02 A new cycle (pond, day, fish, price in one form), or its changed name and plan. Added by hand (batch 47). */
class FishCycleRequest extends FormRequest
{
    use ReadsFish;

    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    private function creating(): bool
    {
        return $this->isMethod('POST');
    }

    protected function numericFields(): array
    {
        return ['target_g', 'before', 'pond_size', ...$this->fishNumbers()];
    }

    protected function textFields(): array
    {
        return ['title', 'pond', 'note', ...$this->fishWords()];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->creating() && $this->tidyFish('starts_on');
        is_string($this->input('planned_end_on')) && $this->merge(['planned_end_on' => trim((string) BanglaInput::digits($this->input('planned_end_on')))]);
    }

    public function rules(): array
    {
        $there = $this->creating() ? $this->input('origin') === FishStocking::HAD : true;
        $rules = [
            'title' => [$this->creating() ? 'nullable' : 'required', ...FieldRules::shortText(100)],
            'target_g' => ['nullable', ...FieldRules::count(1, (int) CycleSettings::get('target_max'))],
            'planned_end_on' => ['nullable', ...FieldRules::planDate()],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'before' => $there && Access::allows('agri.livestock.profit.view') ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
        ];

        if (! $this->creating()) {
            return $rules + ['source' => ['nullable', ...FieldRules::shortText(120)]];
        }

        return $rules + [
            'form_key' => ['required', 'uuid'],
            'unit_id' => ['nullable', 'uuid'],
            'pond' => ['nullable', 'required_without:unit_id', ...FieldRules::shortText(100)],
            'pond_size' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:'.(int) PondSettings::get('area_max')],
            'starts_on' => ['required', ...FieldRules::businessDate()],
        ] + $this->fishRules();
    }

    /** @return array<string, mixed> as Cycles::start() and update() take it */
    public function details(): array
    {
        $v = $this->validated();
        $before = array_key_exists('before', $v) ? ['before_paisa' => blank($v['before']) ? 0 : Money::toPaisa((string) $v['before'])] : [];
        $v = array_diff_key($v, ['before' => 1]);

        return $before + ($this->creating() ? ['size' => $v['pond_size'] ?? null] + $this->fish(array_diff_key($v, ['pond_size' => 1])) : $v);
    }

    public function attributes(): array
    {
        return $this->fishNames();
    }
}
