<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Models\HatchCost;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.05 What was used: out of the store, bought (only by who may touch the cash box), or only in words. Added by hand (batch 47). */
class HatchCostRequest extends FormRequest
{
    use ReadsHatch;

    /** Ways this person may write a cost. @return list<string> */
    public static function sources(): array
    {
        return [...(Access::allows('core.inventory.item.view') ? [HatchCost::STOCK] : []), ...(Access::allows('agri.livestock.money.create') ? [HatchCost::BOUGHT] : []), HatchCost::WORDS];
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'cost'];
    }

    protected function textFields(): array
    {
        return ['name', 'unit', 'from_whom', 'party_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['day']);
    }

    public function rules(): array
    {
        $source = $this->input('source');
        $b = CurrentBusiness::id();
        $only = fn (string $of, array $rules) => $source === $of ? $rules : ['exclude'];

        return [
            'form_key' => ['required', 'uuid'],
            'source' => ['required', ...FieldRules::oneOf(self::sources())],
            'kind' => ['required', ...FieldRules::oneOf($source === HatchCost::BOUGHT ? HatchCost::KINDS : HatchCost::GOODS)],
            'name' => [$source === HatchCost::WORDS ? 'required' : 'nullable', ...FieldRules::shortText(120)],
            'day' => ['required', ...FieldRules::businessDate()],
            'item_id' => $only(HatchCost::STOCK, ['required', 'uuid', Rule::exists('items', 'id')->where('business_id', $b)]),
            'store_id' => $only(HatchCost::STOCK, ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $b)]),
            'qty' => [$source === HatchCost::STOCK ? 'required' : 'nullable', ...FieldRules::quantity(), 'max:9999999'],
            'unit' => $source === HatchCost::STOCK ? ['exclude'] : ['nullable', ...FieldRules::shortText(20)],
            'from_whom' => ['nullable', ...FieldRules::shortText(120)],
            'cost' => $only(HatchCost::BOUGHT, ['required', ...FieldRules::money()]),
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ] + ($source === HatchCost::BOUGHT ? $this->moneyRules(['now', 'due']) : []);
    }

    /** @return array<string, mixed> as HatchCosts::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => $this->key($v), 'cost_paisa' => $this->paisa($v['cost'] ?? null)] + $this->paying($v) + $v;
    }
}
