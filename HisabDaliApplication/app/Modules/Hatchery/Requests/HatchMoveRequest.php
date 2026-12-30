<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Models\HatchMove;
use App\Modules\Hatchery\Support\HatchException;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Support\FieldRules;

/** M85.05 Died, given away, or measured again. Added by hand (batch 47). */
class HatchMoveRequest extends FormRequest
{
    use ReadsHatch;

    protected $errorBag = 'move';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty'];
    }

    protected function textFields(): array
    {
        return ['note'];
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
            'kind' => ['required', ...FieldRules::oneOf(HatchMove::BY_HAND)],
            'qty' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:'.(int) HatchSettings::get('piece_max')],
            'unit' => ['required', ...FieldRules::oneOf(['gram', 'kg', 'piece', 'thousand'])],
            'day' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, mixed> as Lots::write() takes it @throws HatchException whole */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => $this->key($v), 'qty' => Lots::base((string) $v['qty'], in_array($v['unit'], ['kg', 'thousand'], true) ? 1000 : 1)] + $v;
    }
}
