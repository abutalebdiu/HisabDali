<?php

namespace App\Modules\OrderMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\OrderMessages\Support\OrderMessageSettings;
use App\Modules\OrderMessages\Support\OrderTexts;
use Illuminate\Validation\Validator;

/** M22.04 The words of one notice; only places this notice knows may stand in {}. Added by hand (batch 15). */
class OrderMessageWordsRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_if(OrderEvents::eventOf($this->side(), $this->notice()) === null, 404);

        return true;
    }

    protected function textFields(): array
    {
        return array_keys($this->rules());
    }

    public function rules(): array
    {
        $rules = [];

        foreach (OrderEvents::parts($this->side(), (string) OrderEvents::eventOf($this->side(), $this->notice())) as $part) {
            foreach (['bn', 'en'] as $locale) {
                $rules[$part.'_'.$locale] = ['required', 'string', 'max:'.(int) OrderMessageSettings::get($part.'_max')];
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $known = OrderTexts::places($this->side(), $this->notice());

            foreach (array_keys($this->rules()) as $field) {
                $text = (string) $this->input($field);
                preg_match_all('/\{([a-z_]+)\}/', $text, $m);
                $wrong = array_diff($m[1], $known);

                if ($wrong !== []) {
                    $validator->errors()->add($field, __('order_messages.errors.place', ['places' => implode(', ', array_map(fn ($p) => '{'.$p.'}', $wrong))]));
                } elseif (preg_match('/[{}]/', (string) preg_replace('/\{[a-z_]+\}/', '', $text)) === 1) {
                    $validator->errors()->add($field, __('order_messages.errors.braces'));
                }
            }
        }];
    }

    /** @return array<string, array<string, string>> */
    public function words(): array
    {
        $out = [];

        foreach ($this->validated() as $field => $text) {
            [$part, $locale] = explode('_', $field);
            $out[$part][$locale] = $text;
        }

        return $out;
    }

    public function attributes(): array
    {
        return (array) __('order_messages.fields');
    }

    private function side(): string
    {
        return (string) $this->route('side');
    }

    private function notice(): string
    {
        return (string) $this->route('notice');
    }
}
