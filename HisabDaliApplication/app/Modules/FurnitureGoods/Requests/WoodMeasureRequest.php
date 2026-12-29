<?php

namespace App\Modules\FurnitureGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FurnitureGoods\Models\FurnitureTally;
use App\Modules\FurnitureGoods\Support\FurnitureSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M71.02 A paper of measured wood; the measures themselves are read by WoodMeasure ("৮ ফুট ৬ ইঞ্চি"). Added by hand (batch 42). */
class WoodMeasureRequest extends FormRequest
{
    /** No mobile number where words are asked. */
    public const NUMBER = 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u';

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['from_words', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);
    }

    public function rules(): array
    {
        $size = ['nullable', 'string', 'max:30'];

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf([FurnitureTally::LOG, FurnitureTally::PLANK])],
            'day' => ['required', ...FieldRules::businessDate()],
            'party_id' => ['nullable', 'string', 'uuid'],
            'from_words' => ['nullable', self::NUMBER, ...FieldRules::shortText(120)],
            'item_id' => ['nullable', 'string', 'uuid'],
            'note' => ['nullable', self::NUMBER, ...FieldRules::shortText(200)],
            'rows' => ['required', 'array', 'max:'.FurnitureSettings::get('tally_max')],
            'rows.*' => ['array'],
            'rows.*.length' => $size, 'rows.*.girth' => $size, 'rows.*.width' => $size, 'rows.*.thick' => $size,
            'rows.*.pieces' => ['nullable', 'string', 'max:10'],
            'look' => ['nullable', 'in:1'],
        ];
    }

    public function messages(): array
    {
        return array_fill_keys(['from_words.not_regex', 'note.not_regex'], __('furniture_goods.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('furniture_goods.fields'));

        return $f + ['rows.*.length' => __('furniture_goods.measure.length'), 'rows.*.girth' => __('furniture_goods.measure.girth'), 'rows.*.width' => __('furniture_goods.measure.width'), 'rows.*.thick' => __('furniture_goods.measure.thick'), 'rows.*.pieces' => __('furniture_goods.measure.pieces')];
    }
}
