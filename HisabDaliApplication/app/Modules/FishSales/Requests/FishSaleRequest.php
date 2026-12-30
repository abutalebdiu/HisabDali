<?php

namespace App\Modules\FishSales\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Support\FishSaleSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M85.04 A harvest of one day. Empty rows are dropped before the rules. Kilos
 * come as maund and kilos together (1 maund = 40 kg), pieces as a number or as
 * so many in a kilo. Added by hand (batch 47).
 */
class FishSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.maund', 'rows.*.kg', 'rows.*.pieces', 'rows.*.per_kg', 'rows.*.rate', 'total', 'crates', 'paid', 'costs.*'];
    }

    protected function textFields(): array
    {
        return ['rows.*.grade', 'rows.*.other_name', 'party_name', 'carried_by', 'wait_reason', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on'),
            // The number of the row stays, so that a message stands at its own row.
            'rows' => array_filter((array) $this->input('rows', []), fn ($row) => is_array($row) && array_filter(['maund', 'kg', 'pieces', 'per_kg', 'rate', 'other_name'], fn (string $k) => filled($row[$k] ?? null)) !== []),
            'costs' => is_array($this->input('costs')) ? $this->input('costs') : [],
        ]);
    }

    public function rules(): array
    {
        $kind = $this->input('kind');
        $priced = in_array($kind, [FishSale::WHOLESALE, FishSale::RETAIL, FishSale::HOME], true);
        $buyer = in_array($kind, [FishSale::AROT, FishSale::WHOLESALE], true);
        $accounts = FieldRules::oneOf(array_keys(MoneyAccounts::options()));

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(FishSale::KINDS)],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'rows' => ['required', 'array', 'max:'.(int) FishSaleSettings::get('rows_max')],
            'rows.*.of' => ['required', 'string', 'regex:/^[0-9a-f-]{36}\|([0-9a-f-]{36}|mixed|other)$/'],
            'rows.*.other_name' => ['nullable', ...FieldRules::shortText(60)],
            'rows.*.grade' => ['nullable', ...FieldRules::shortText(40)],
            'rows.*.maund' => ['nullable', ...FieldRules::quantity(), 'max:99999'],
            'rows.*.kg' => ['nullable', ...FieldRules::quantity(), 'max:9999999'],
            'rows.*.pieces' => ['nullable', ...FieldRules::count(1, (int) LivestockBooksSettings::get('heads_max'))],
            'rows.*.per_kg' => ['nullable', ...FieldRules::quantity(), 'max:100000'],
            'rows.*.rate' => $priced ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'rows.*.rate_by' => $priced ? ['nullable', ...FieldRules::oneOf(['kg', 'maund', 'all'])] : ['exclude'],
            'total' => $priced ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'party_id' => $buyer ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            'party_name' => $buyer && Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'crates' => ['nullable', ...FieldRules::count(1, (int) FishSaleSettings::get('crates_max'))],
            'carried_by' => ['nullable', ...FieldRules::shortText(120)],
            'pay' => $kind === FishSale::WHOLESALE ? ['required', ...FieldRules::oneOf(['now', 'part', 'due'])] : ['exclude'],
            'paid' => $kind === FishSale::WHOLESALE && $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => in_array($kind, [FishSale::WHOLESALE, FishSale::RETAIL], true) ? ['nullable', ...$accounts] : ['exclude'],
            'costs' => ['nullable', 'array:'.implode(',', array_keys(FishSaleSettings::COSTS))],
            'costs.*' => ['nullable', ...FieldRules::moneyOrZero()],
            'cost_account_id' => ['nullable', ...$accounts],
            'more_ok' => ['nullable', 'boolean'],
            'wait_ok' => ['nullable', 'boolean'],
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('rows') as $i => $row) {
                if (self::kilos($row) <= 0) {
                    $validator->errors()->add('rows.'.$i.'.kg', __('fish_sales.errors.kg'));
                }
                if (str_ends_with((string) $row['of'], '|other') && blank($row['other_name'] ?? null)) {
                    $validator->errors()->add('rows.'.$i.'.other_name', __('fish_sales.errors.other_name'));
                }
            }
        }];
    }

    /** Maund and kilos together, in thousandths of a kilo. @param array<string, mixed> $row */
    public static function kilos(array $row): int
    {
        return Num::parse((string) (($row['maund'] ?? null) ?: '0'), Num::QTY) * (int) FishSaleSettings::get('maund_kg') + Num::parse((string) (($row['kg'] ?? null) ?: '0'), Num::QTY);
    }

    /** @return array<string, mixed> as FishSales::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? null : Money::toPaisa((string) $taka);
        $rows = [];

        foreach ($v['rows'] as $row) {
            [$batch, $kind] = explode('|', (string) $row['of']);
            $kilos = self::kilos($row);
            $all = ($row['rate_by'] ?? 'kg') === 'all';
            $rows[] = [
                'batch_id' => $batch, 'kind_id' => in_array($kind, ['mixed', 'other'], true) ? null : $kind, 'other_name' => $kind === 'other' ? $row['other_name'] : null, 'grade' => $row['grade'] ?? null, 'kg' => Num::format($kilos, Num::QTY),
                'pieces' => filled($row['pieces'] ?? null) ? (int) $row['pieces'] : (filled($row['per_kg'] ?? null) ? max(1, (int) round($kilos / 1000 * (float) $row['per_kg'])) : null),
                'rate_paisa' => $all ? null : $paisa($row['rate'] ?? null), 'rate_by' => $row['rate_by'] ?? 'kg', 'amount_paisa' => $all ? $paisa($row['rate'] ?? null) : null,
            ];
        }

        return [
            'form_key' => strtolower((string) $v['form_key']), 'kind' => (string) $v['kind'], 'done_on' => (string) $v['done_on'], 'rows' => $rows, 'total_paisa' => $paisa($v['total'] ?? null), 'pay' => $v['pay'] ?? 'now', 'paid_paisa' => (int) $paisa($v['paid'] ?? null),
            'costs' => array_map(fn ($taka) => (int) $paisa($taka), (array) ($v['costs'] ?? [])),
        ] + array_intersect_key($v, array_flip(['party_id', 'party_name', 'crates', 'carried_by', 'payment_account_id', 'cost_account_id', 'more_ok', 'wait_ok', 'wait_reason', 'note']));
    }

    public function attributes(): array
    {
        $f = (array) __('fish_sales.fields');

        return $f + collect(['of', 'other_name', 'grade', 'maund', 'kg', 'pieces', 'per_kg', 'rate', 'rate_by'])->mapWithKeys(fn (string $k) => ['rows.*.'.$k => $f[$k]])->all() + collect((array) __('fish_sales.costs'))->mapWithKeys(fn (string $name, string $k) => ['costs.'.$k => $name])->all();
    }
}
