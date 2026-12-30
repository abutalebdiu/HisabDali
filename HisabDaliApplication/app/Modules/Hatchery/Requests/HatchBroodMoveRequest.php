<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;

/** M85.05 More brood fish, or fewer; sold for money only by who may sell and touch the cash box. Added by hand (batch 47). */
class HatchBroodMoveRequest extends FormRequest
{
    use ReadsHatch;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['females', 'males', 'amount', 'paid'];
    }

    protected function textFields(): array
    {
        return ['note', 'party_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['day']);
    }

    public function rules(): array
    {
        $heads = ['nullable', ...FieldRules::count(0, (int) HatchSettings::get('brood_max'))];
        $sells = $this->input('kind') === 'sold' && Access::allows('agri.fishery.hatchery.sell') && Access::allows('agri.livestock.money.create');

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(['more', 'dead', 'sold', 'gone', 'count'])],
            'day' => ['required', ...FieldRules::businessDate()],
            'females' => $heads,
            'males' => $heads,
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'amount' => $sells ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
        ] + ($sells ? $this->moneyRules(['now', 'part', 'due'], 'nullable') : []);
    }

    /** @return array<string, mixed> as Broods::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => $this->key($v), 'kind' => $v['kind'], 'day' => $v['day'], 'females' => (int) ($v['females'] ?? 0), 'males' => (int) ($v['males'] ?? 0), 'note' => $v['note'] ?? null, 'amount_paisa' => $this->paisa($v['amount'] ?? null)] + $this->paying($v);
    }
}
