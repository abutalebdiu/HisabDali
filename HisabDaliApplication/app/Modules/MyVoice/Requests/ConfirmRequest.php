<?php

namespace App\Modules\MyVoice\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MyTasks\Support\TaskInput;
use App\Modules\MyVoice\Support\Reader;
use App\Modules\MyVoice\Support\VoiceSave;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M56.05 What was checked on the page of a spoken sentence: up to five lines, each a task, a cost, an income or left out, with the fields of its kind. Added by hand (batch 34). */
class ConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['items.*.amount', 'items.*.every'];
    }

    protected function textFields(): array
    {
        return [...array_map(fn (string $f) => 'items.*.'.$f, TaskInput::TEXT), 'items.*.note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $items = array_slice(array_filter((array) $this->input('items', []), is_array(...)), 0, (int) config('hisabdali.my_voice.items_max', 5), true);

        foreach ($items as $n => $item) {
            array_key_exists('time', $item) && $items[$n]['time'] = TaskInput::time($item['time']);
        }

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::get();
        $rules = ['form_key' => ['required', 'uuid'], 'items' => ['required', 'array']];

        foreach (array_keys((array) $this->input('items')) as $n) {
            $at = 'items.'.$n.'.';
            $kind = $this->kind($n);
            // A kind that the person may not write is refused like any other wrong value.
            $rules[$at.'kind'] = ['required', 'string', Rule::in(['skip', ...VoiceSave::kinds()])];

            if ($kind === Reader::TASK) {
                $rules += TaskInput::rules($at);
            } elseif ($kind === Reader::EXPENSE || $kind === Reader::INCOME) {
                $rules += [
                    $at.'amount' => ['required', ...FieldRules::money()],
                    $at.'heading' => ['required', 'string', Rule::in(array_keys(VoiceSave::headings($business, $kind)))],
                    $at.'account_id' => ['required', 'string', Rule::in(array_keys(VoiceSave::places($business)))],
                    $at.'on' => ['required', 'string', ...FieldRules::businessDate()],
                    $at.'note' => ['nullable', ...FieldRules::shortText(200)],
                ];
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        $out = [];

        foreach (array_keys((array) $this->input('items')) as $n) {
            $at = 'items.'.$n.'.';
            $out += TaskInput::attributes($at);

            foreach ((array) __('my_voice.fields') as $f => $name) {
                $out[$at.$f] = $name;
            }
        }

        return $out;
    }

    public function messages(): array
    {
        $out = [];

        foreach (array_keys((array) $this->input('items')) as $n) {
            $at = 'items.'.$n.'.';
            $out += TaskInput::messages($at) + [$at.'amount.required' => __('my_voice.errors.amount'), $at.'heading.required' => __('my_voice.errors.heading'), $at.'on.before_or_equal' => __('my_voice.errors.future')];
        }

        return $out;
    }

    /** Back to the same page with the kinds as they were chosen. */
    protected function getRedirectUrl(): string
    {
        $as = [];

        foreach (array_keys((array) $this->input('items')) as $n) {
            in_array($this->kind($n), ['skip', ...Reader::KINDS], true) && $as[$n] = $this->kind($n);
        }

        return route('panel.my_voice.check', $as === [] ? [] : ['as' => $as]);
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return (array) $this->validated('items');
    }

    private function kind(int|string $n): ?string
    {
        $kind = $this->input('items.'.$n.'.kind');

        return is_string($kind) ? $kind : null;
    }
}
