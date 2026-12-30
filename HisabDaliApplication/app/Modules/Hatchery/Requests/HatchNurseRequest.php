<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Support\HatchException;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M85.05 Spawn into a nursery, and fry counted: a number, or kilos with so many in a kilo. Added by hand (batch 47). */
class HatchNurseRequest extends FormRequest
{
    use ReadsHatch;

    protected $errorBag = 'nurse';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'pieces', 'kg', 'per_kg'];
    }

    protected function textFields(): array
    {
        return ['size', 'place', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['day', 'counted_on']);
    }

    /** Fry are counted on their own lot; spawn is put away with its weight. */
    private function counting(): bool
    {
        return $this->routeIs('panel.hatchery.lots.counted');
    }

    public function rules(): array
    {
        $first = fn (array $rules) => $this->counting() ? ['exclude'] : $rules;

        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'qty' => $first(['required', ...FieldRules::quantity(), 'max:'.(int) HatchSettings::get('gram_max')]),
            'unit' => $first(['required', ...FieldRules::oneOf(['gram', 'kg'])]),
            'counted_on' => $first(['nullable', ...FieldRules::businessDate(), 'after_or_equal:day']),
            'pieces' => ['nullable', ...FieldRules::count(1, (int) HatchSettings::get('piece_max'))],
            'kg' => ['nullable', ...FieldRules::quantity(), 'max:9999999', 'required_without_all:pieces,qty'],
            'per_kg' => ['nullable', ...FieldRules::count(1, (int) HatchSettings::get('per_kg_max')), 'required_with:kg'],
            'size' => ['nullable', ...FieldRules::shortText(60)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ] + ($this->counting() ? [] : $this->placeRules());
    }

    /** @return array<string, mixed> as Lots::nurse() and Lots::counted() take it @throws HatchException whole */
    public function details(): array
    {
        $v = $this->validated();
        // "২ কেজি, কেজিতে ৮০০টা": a whole number of fry, the nearest one.
        $pieces = filled($v['pieces'] ?? null) ? (int) $v['pieces'] : (filled($v['kg'] ?? null) ? Num::mulDiv(Num::parse((string) $v['kg'], Num::QTY), (int) $v['per_kg'], 1000) : 0);

        return ['form_key' => $this->key($v), 'pieces' => $pieces] + ($this->counting() ? [] : ['qty' => Lots::base((string) $v['qty'], $v['unit'] === 'kg' ? 1000 : 1)]) + $v;
    }
}
