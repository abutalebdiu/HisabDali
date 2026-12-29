<?php

namespace App\Modules\BrickGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BrickSeasons\Support\BrickSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M72.04 Ready bricks by class: classes[id of the class] => bricks, empty ones left out. Added by hand (batch 43). */
class BrickSortingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['classes.*'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['classes' => self::typedOnes($this->input('classes')), 'day' => is_string($v = $this->input('day')) ? trim((string) BanglaInput::digits($v)) : $v]);
    }

    /** Only classes somebody typed something for. @return array<string, mixed> */
    public static function typedOnes(mixed $classes): array
    {
        return array_filter(is_array($classes) ? $classes : [], fn ($n, $id) => Str::isUuid($id) && is_string($n) && $n !== '' && $n !== '0', ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, list<mixed>> */
    public static function classRules(): array
    {
        return ['classes' => ['nullable', 'array', 'max:100'], 'classes.*' => FieldRules::count(1, (int) BrickSettings::get('qty_max')), 'store' => ['nullable', 'string', 'uuid']];
    }

    public function rules(): array
    {
        return self::classRules() + ['form_key' => ['required', 'uuid'], 'season' => ['required', 'string', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'words' => ['nullable', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('brick_goods.fields')) + ['classes.*' => (string) __('brick_goods.fields.pieces')];
    }
}
