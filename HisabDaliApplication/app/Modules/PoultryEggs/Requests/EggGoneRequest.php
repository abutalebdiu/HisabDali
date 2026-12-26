<?php

namespace App\Modules\PoultryEggs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M57.04 Eggs broken in the store, eaten, given or counted anew. Added by hand (batch 35). */
class EggGoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['trays', 'loose'];
    }

    protected function textFields(): array
    {
        return ['note', 'wait_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on')]);
    }

    public function rules(): array
    {
        $most = (int) EggSettings::get('trays_max');

        return [
            'form_key' => ['required', 'uuid'],
            'what' => ['required', ...FieldRules::oneOf(EggStore::GONE)],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'trays' => ['nullable', ...FieldRules::count(0, $most)],
            'loose' => ['nullable', ...FieldRules::count(0, $most * 30)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'wait_ok' => ['nullable', 'boolean'],
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // A count may find none; the rest needs at least one egg.
            if ($validator->errors()->isEmpty() && (blank($this->input('trays')) && blank($this->input('loose')) || ($this->input('what') !== 'count' && $this->pieces() < 1))) {
                $validator->errors()->add('pieces', __('poultry_eggs.errors.pieces'));
            }
        }];
    }

    /** @return array<string, mixed> as EggStore::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'what' => (string) $v['what'], 'done_on' => (string) $v['done_on'], 'pieces' => $this->pieces(), 'note' => ($v['note'] ?? '') ?: null, 'wait_ok' => (bool) ($v['wait_ok'] ?? false), 'wait_reason' => ($v['wait_reason'] ?? '') ?: null];
    }

    private function pieces(): int
    {
        return (int) $this->input('trays') * EggSettings::tray() + (int) $this->input('loose');
    }

    public function attributes(): array
    {
        return (array) __('poultry_eggs.fields');
    }
}
