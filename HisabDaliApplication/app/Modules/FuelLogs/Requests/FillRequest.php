<?php

namespace App\Modules\FuelLogs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\FuelSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * M40.02 One fill of a vehicle. Fuel out of the own stock is only for those
 * who may see items, a new pump that is owed something for those who may add
 * parties, the picture for those who may add papers. Added by hand (batch
 * 25).
 */
class FillRequest extends FormRequest
{
    public const PARTY_KEY = 'core.party.party.create';

    public const PAPER_KEY = 'core.document.document.create';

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
        return ['qty', 'rate', 'amount', 'value'];
    }

    protected function textFields(): array
    {
        return ['pump_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['filled_on', 'filled_time'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim((string) BanglaInput::digits($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $paid = $this->input('paid_by');
        $broken = $this->boolean('meter_broken');
        $stock = $paid === FuelFill::STOCK;
        $id = '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}';

        return [
            'form_key' => ['required', 'uuid'],
            'asset_id' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(FuelSettings::KINDS))],
            'qty' => [$stock ? 'required' : 'nullable', ...FieldRules::quantity(), 'gt:0', 'max:'.(int) FuelSettings::get('qty_max')],
            'rate' => $stock ? ['exclude'] : ['nullable', ...FieldRules::money()],
            'amount' => $stock ? ['exclude'] : ['nullable', ...FieldRules::money()],
            'full' => ['required', ...FieldRules::oneOf(['1', '0'])],
            'missed_before' => ['nullable', 'boolean'],
            'meter_broken' => ['nullable', 'boolean'],
            'value' => $broken ? ['exclude'] : ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('value_max')],
            'filled_on' => ['required', ...FieldRules::businessDate()],
            'filled_time' => ['nullable', 'date_format:H:i'],
            'paid_by' => ['required', ...FieldRules::oneOf(self::takesStock() ? FuelFill::PAID : array_values(array_diff(FuelFill::PAID, [FuelFill::STOCK])))],
            'payment_account_id' => $paid === FuelFill::NOW ? ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))] : ['exclude'],
            'voucher_line_id' => $paid === FuelFill::WRITTEN ? ['required', 'uuid'] : ['exclude'],
            'item_id' => $stock ? ['required', 'uuid'] : ['exclude'],
            'stock_location_id' => $stock ? ['required', 'uuid'] : ['exclude'],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'pump_name' => $paid === FuelFill::CREDIT && ! Access::allows(self::PARTY_KEY) ? ['exclude'] : ['nullable', 'min:2', ...FieldRules::shortText(100)],
            'driver_id' => ['nullable', 'string', 'regex:/^(auto|none|'.$id.')$/'],
            'operation_id' => ['nullable', 'string', 'regex:/^(auto|none|'.$id.')$/'],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'confirm' => ['nullable', 'boolean'],
            'paper' => Access::allows(self::PAPER_KEY) ? ['nullable', 'file', 'mimes:'.implode(',', (array) config('hisabdali.documents.mimes')), 'max:'.(int) config('hisabdali.documents.max_kb')] : ['exclude'],
        ];
    }

    /** @return array<string, mixed> as Fills::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => blank($v[$key] ?? null) ? null : Money::toPaisa((string) $v[$key]);
        $now = CarbonImmutable::now('Asia/Dhaka');
        // Without a time it is now, or the middle of a day that is over.
        $time = ($v['filled_time'] ?? '') ?: ($v['filled_on'] === $now->toDateString() ? $now->format('H:i') : '12:00');

        return [
            'form_key' => strtolower((string) $v['form_key']), 'at' => CarbonImmutable::parse($v['filled_on'].' '.$time, 'Asia/Dhaka'), 'kind' => (string) $v['kind'], 'qty' => blank($v['qty'] ?? null) ? null : Num::parse((string) $v['qty'], Num::QTY), 'rate' => $paisa('rate'), 'amount' => $paisa('amount'),
            'is_full' => $v['full'] === '1', 'missed_before' => (bool) ($v['missed_before'] ?? false), 'meter_broken' => (bool) ($v['meter_broken'] ?? false), 'value' => blank($v['value'] ?? null) ? null : (float) $v['value'],
            'driver_id' => ($v['driver_id'] ?? '') ?: 'auto', 'operation_id' => ($v['operation_id'] ?? '') ?: 'auto', 'paid_by' => (string) $v['paid_by'], 'payment_account_id' => $v['payment_account_id'] ?? null, 'party_id' => ($v['party_id'] ?? '') ?: null,
            'pump_name' => ($v['pump_name'] ?? '') ?: null, 'item_id' => $v['item_id'] ?? null, 'stock_location_id' => $v['stock_location_id'] ?? null, 'voucher_line_id' => $v['voucher_line_id'] ?? null, 'note' => ($v['note'] ?? '') ?: null, 'confirm' => (bool) ($v['confirm'] ?? false),
        ];
    }

    public function messages(): array
    {
        return ['value.required' => __('fuel_logs.errors.value')];
    }

    public function attributes(): array
    {
        return (array) __('fuel_logs.fields');
    }
}
