<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Support\FieldRules;

/** M85.05 What came out of a round: spawn by weight, or fry by number. Added by hand (batch 47). */
class HatchLotRequest extends FormRequest
{
    use ReadsHatch;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'per_kg'];
    }

    protected function textFields(): array
    {
        return ['size', 'place', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['day']);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            // Grams and kilos are spawn, pieces and thousands are fry.
            'unit' => ['required', ...FieldRules::oneOf(['gram', 'kg', 'piece', 'thousand'])],
            'qty' => ['required', ...FieldRules::quantity(), 'max:'.(int) HatchSettings::get('gram_max')],
            'day' => ['required', ...FieldRules::businessDate()],
            'size' => ['nullable', ...FieldRules::shortText(60)],
            'per_kg' => ['nullable', ...FieldRules::count(1, (int) HatchSettings::get('per_kg_max'))],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ] + $this->placeRules();
    }

    /** @return array<string, mixed> as Lots::make() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => $this->key($v), 'stage' => in_array($v['unit'], ['gram', 'kg'], true) ? HatchLot::SPAWN : HatchLot::FRY, 'qty' => Lots::base((string) $v['qty'], in_array($v['unit'], ['kg', 'thousand'], true) ? 1000 : 1)] + $v;
    }
}
