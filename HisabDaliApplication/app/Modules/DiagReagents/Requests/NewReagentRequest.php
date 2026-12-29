<?php

namespace App\Modules\DiagReagents\Requests;

use App\Models\Unit;
use App\Modules\DiagReagents\Support\Reagents;
use App\Modules\FeedGoods\Requests\NewFeedGoodRequest;
use App\Modules\Items\Requests\ItemRequest;
use Illuminate\Validation\Validator;

/** M77.04 A new reagent or kit with its item and its first lot in one form: the form of a feed shop (M60.01) with other fields and units. Added by hand (batch 45). */
class NewReagentRequest extends NewFeedGoodRequest
{
    use AboutReagent;

    protected function numericFields(): array
    {
        return [...parent::numericFields(), 'tests_each'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['category_id' => Reagents::categoryId()]);
    }

    /** The checks of an item, and those of the form of a feed shop in words of a centre. */
    public function after(): array
    {
        return [...ItemRequest::after(), function (Validator $v) {
            $this->input('per') === 'pack' && ! $this->filled('pack_factor') && ! $v->errors()->has('pack_factor') && $v->errors()->add('pack_factor', __('diag_reagents.errors.pack'));
            (float) $this->input('opening_qty') > 0 && ! $v->errors()->hasAny(['opening_qty', 'buy_price']) && (float) $this->input('buy_price') <= 0 && $v->errors()->add('buy_price', __('diag_reagents.errors.buy_price'));
        }];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('diag_reagents.fields')) + parent::attributes();
    }

    /** Units offered: what it is counted in, and what a full box is called. @return array{base: array<string, string>, pack: array<string, string>, start: array<string, ?string>} */
    public static function units(): array
    {
        $units = Unit::query()->whereIn('key', ['piece', 'ml', 'litre', 'box', 'packet'])->get()->keyBy('key');
        $words = fn (array $keys) => collect($keys)->filter(fn (string $k) => $units->has($k))->mapWithKeys(fn (string $k) => [(string) $units[$k]->id => (string) __('diag_reagents.units.'.$k)])->all();

        return ['base' => $words(['piece', 'ml', 'litre']), 'pack' => $words(['box', 'packet']), 'start' => ['base' => $units->get('piece')?->id, 'pack' => $units->get('box')?->id]];
    }
}
