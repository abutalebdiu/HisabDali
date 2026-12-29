<?php

namespace App\Modules\BrickSeasons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BrickGoods\Requests\BrickSortingRequest;
use App\Modules\BrickSeasons\Models\BrickRaw;
use App\Modules\BrickSeasons\Support\BrickSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M72.01 The forms of the three steps: raw bricks, a round, taking out, the days of the fire. Whether there are so many bricks is asked by Support\KilnWork. Added by hand (batch 42). */
class KilnWorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['qty', 'counted', 'number', 'good', 'broken', 'classes.*'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['day', 'fire_on', 'out_on'] as $k) {
            is_string($v = $this->input($k)) && $this->merge([$k => trim((string) BanglaInput::digits($v)) ?: null]);
        }

        $this->routeIs('panel.brick_seasons.out.store') && $this->merge(['good' => blank($this->input('good')) ? '0' : $this->input('good'), 'broken' => blank($this->input('broken')) ? '0' : $this->input('broken'), 'classes' => BrickSortingRequest::typedOnes($this->input('classes'))]);
    }

    public function rules(): array
    {
        $most = (int) BrickSettings::get('qty_max');
        $fire = ['fire_on' => ['nullable', ...FieldRules::businessDate()], 'out_on' => ['nullable', ...FieldRules::businessDate()]];

        if ($this->routeIs('panel.brick_seasons.lot.fire')) {
            return $fire;
        }

        $all = ['form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'party_id' => ['nullable', 'string', 'uuid'], 'words' => ['nullable', ...FieldRules::shortText(200)], 'more' => ['nullable', 'in:1']];

        return $all + match (true) {
            $this->routeIs('panel.brick_seasons.load.store') => ['number' => ['nullable', ...FieldRules::count(1, 9999)], 'qty' => ['required', ...FieldRules::count(1, $most)]] + $fire,
            $this->routeIs('panel.brick_seasons.out.store') => ['lot' => ['required', 'string', 'uuid'], 'good' => ['required', ...FieldRules::count(0, $most)], 'broken' => ['required', ...FieldRules::count(0, $most)]] + BrickSortingRequest::classRules(), // batch 43 (M72.04): classes in the same press
            default => [
                'kind' => ['required', ...FieldRules::oneOf([BrickRaw::MADE, BrickRaw::LOST, BrickRaw::COUNT])],
                'qty' => ['nullable', 'required_unless:kind,count', ...FieldRules::count(1, $most)],
                'counted' => ['nullable', 'required_if:kind,count', ...FieldRules::count(0, $most)],
                'why' => ['nullable', 'required_if:kind,lost', ...FieldRules::oneOf(BrickRaw::WHY)],
            ],
        };
    }

    public function messages(): array
    {
        return ['qty.required_unless' => __('brick_seasons.errors.qty'), 'counted.required_if' => __('brick_seasons.errors.counted'), 'why.required_if' => __('brick_seasons.errors.why_lost'), 'lot.required' => __('brick_seasons.errors.which_round')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('brick_seasons.fields')) + ['classes.*' => (string) __('brick_goods.fields.pieces'), 'store' => (string) __('brick_goods.fields.store')];
    }
}
