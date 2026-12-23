<?php

namespace App\Modules\VehicleCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\VehicleCosts\Support\VehicleCostSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M37.05 One repair of a vehicle. Empty rows are dropped before the rules.
 * Parts out of the own stock are only for those who may see items, a planned
 * service for those who may write services down, a new workshop for those who
 * may add parties, the picture for those who may add papers. Added by hand
 * (batch 24).
 */
class VehicleJobRequest extends FormRequest
{
    public const PARTY_KEY = 'core.party.party.create';

    public const PAPER_KEY = 'core.document.document.create';

    public const SERVICE_KEY = 'core.asset.service.record';

    public static function takesStock(): bool
    {
        return Access::allows('core.inventory.item.view') && ModuleSwitch::on(CurrentBusiness::get(), 'M09');
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['value', 'labour', 'paid', 'bought.*.qty', 'bought.*.amount', 'stock.*.qty'];
    }

    protected function textFields(): array
    {
        return ['title', 'note', 'party_name', 'bought.*.name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on'),
            // The number of the row stays, so that a message stands at its own row.
            'bought' => $this->filledRows('bought', ['name', 'amount']),
            'stock' => $this->filledRows('stock', ['item_id', 'qty']),
        ]);
    }

    public function rules(): array
    {
        $money = $this->money();
        $pay = $this->input('pay');
        $stock = self::takesStock();

        return [
            'form_key' => ['required', 'uuid'],
            'asset_id' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'title' => ['required', 'min:2', ...FieldRules::shortText(150)],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'value' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('value_max')],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'party_name' => Access::allows(self::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'service_id' => Access::allows(self::SERVICE_KEY) ? ['nullable', 'uuid'] : ['exclude'],
            'labour' => ['nullable', ...FieldRules::moneyOrZero()],
            'bought' => ['nullable', 'array', 'max:'.(int) VehicleCostSettings::get('part_rows')],
            'bought.*.name' => ['required', ...FieldRules::shortText(120)],
            'bought.*.qty' => ['nullable', ...FieldRules::quantity(), 'gt:0', 'max:99999'],
            'bought.*.amount' => ['required', ...FieldRules::moneyOrZero()],
            'stock' => $stock ? ['nullable', 'array', 'max:'.(int) VehicleCostSettings::get('stock_rows')] : ['exclude'],
            'stock.*.item_id' => $stock ? ['required', 'uuid'] : ['exclude'],
            'stock.*.qty' => $stock ? ['required', ...FieldRules::quantity(), 'gt:0', 'max:9999999'] : ['exclude'],
            'stock.*.stock_location_id' => $stock ? ['required', 'uuid'] : ['exclude'],
            'pay' => $money ? ['required', ...FieldRules::oneOf(['now', 'part', 'due'])] : ['exclude'],
            'paid' => $money && $pay === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => $money && $pay !== 'due' ? ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'paper' => Access::allows(self::PAPER_KEY) ? ['nullable', 'file', 'mimes:'.implode(',', (array) config('hisabdali.documents.mimes')), 'max:'.(int) config('hisabdali.documents.max_kb')] : ['exclude'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // Several rows on one item would each look at the whole stock; one row says it better.
            $items = array_column((array) $this->input('stock', []), 'item_id');

            if (count($items) !== count(array_unique(array_map(fn ($id) => is_scalar($id) ? (string) $id : '', $items)))) {
                $validator->errors()->add('stock', __('vehicle_costs.errors.same_item'));
            }
        }];
    }

    /** @return array<string, mixed> as VehicleJobs::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);

        return [
            'form_key' => strtolower((string) $v['form_key']), 'done_on' => (string) $v['done_on'], 'title' => (string) $v['title'], 'note' => ($v['note'] ?? '') ?: null, 'value' => blank($v['value'] ?? null) ? null : (float) $v['value'],
            'party_id' => ($v['party_id'] ?? '') ?: null, 'party_name' => $v['party_name'] ?? null, 'service_id' => ($v['service_id'] ?? '') ?: null, 'labour_paisa' => $paisa($v['labour'] ?? null),
            'bought' => array_values(array_map(fn (array $r) => ['name' => (string) $r['name'], 'qty' => blank($r['qty'] ?? null) ? null : (string) $r['qty'], 'amount_paisa' => $paisa($r['amount'] ?? null)], (array) ($v['bought'] ?? []))),
            'stock' => array_values((array) ($v['stock'] ?? [])), 'pay' => $v['pay'] ?? 'now', 'paid_paisa' => $paisa($v['paid'] ?? null), 'payment_account_id' => $v['payment_account_id'] ?? null,
        ];
    }

    public function attributes(): array
    {
        $rows = fn (string $part, array $keys) => array_combine(array_map(fn (string $k) => $part.'.*.'.$k, $keys), array_map(fn (string $k) => (string) __('vehicle_costs.fields.'.$part.'_'.$k), $keys));

        return (array) __('vehicle_costs.fields') + $rows('bought', ['name', 'qty', 'amount']) + $rows('stock', ['item_id', 'qty', 'stock_location_id']);
    }

    /** Is there anything to pay for? */
    private function money(): bool
    {
        $sums = [$this->input('labour'), ...array_map(fn ($r) => $r['amount'] ?? null, (array) $this->input('bought', []))];

        return array_filter($sums, fn ($s) => is_numeric($s) && (float) $s > 0) !== [];
    }

    /** @param list<string> $any a row counts when one of these is filled @return array<int|string, mixed> */
    private function filledRows(string $field, array $any): array
    {
        return array_filter((array) $this->input($field, []), fn ($row) => is_array($row) && array_filter($any, fn (string $k) => filled($row[$k] ?? null)) !== []);
    }
}
