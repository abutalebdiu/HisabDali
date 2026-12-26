<?php

namespace App\Modules\PoultryDaily\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\PoultryDaily\Support\DaySheet;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M57.02 The evening sheet of all flocks. Buying feed on the spot is for those who may write money. Added by hand (batch 35). */
class DaySheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_map(fn (string $f) => 'rows.*.'.$f, ['feed', 'cost', 'water', 'dead', 'lost', 'weight', 'sample']);
    }

    protected function textFields(): array
    {
        return ['rows.*.cause', 'rows.*.note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : null, 'rows' => array_filter((array) $this->input('rows', []), fn ($r, $id) => is_array($r) && Str::isUuid($id), ARRAY_FILTER_USE_BOTH)]);
    }

    public function rules(): array
    {
        $amount = ['nullable', ...FieldRules::quantity(), 'max:9999999'];
        $count = ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('heads_max'))];
        $buys = Access::allows('agri.livestock.money.create');

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'stock_location_id' => ['nullable', 'uuid'],
            'rows' => ['required', 'array', 'max:'.(int) PoultrySettings::get('sheet_max')],
            'rows.*.feed' => $amount,
            'rows.*.unit' => ['nullable', ...FieldRules::oneOf(DaySheet::UNITS)],
            'rows.*.from' => ['nullable', 'string', 'regex:/^('.($buys ? 'bought|' : '').'[0-9a-f-]{36})$/i'],
            'rows.*.cost' => $buys ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'rows.*.pay' => $buys ? ['nullable', ...FieldRules::oneOf(['now', 'due'])] : ['exclude'],
            'rows.*.payment_account_id' => $buys ? ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'rows.*.party_id' => $buys ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            'rows.*.water' => $amount,
            'rows.*.dead' => $count,
            'rows.*.lost' => $count,
            'rows.*.cause' => ['nullable', ...FieldRules::shortText(200)],
            'rows.*.weight' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:100'],
            'rows.*.sample' => ['nullable', ...FieldRules::count(0, 100000)],
            'rows.*.note' => ['nullable', ...FieldRules::longText(300)],
            'rows.*.was' => ['nullable', 'array:'.implode(',', array_keys(DaySheet::FIELDS))],
            'rows.*.was.*' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, array<string, mixed>> as DaySheet::save() takes it */
    public function flockRows(): array
    {
        return array_map(function (array $r) {
            $r['cost_paisa'] = blank($r['cost'] ?? null) ? 0 : Money::toPaisa((string) $r['cost']);
            unset($r['cost']);

            return $r;
        }, (array) $this->validated('rows'));
    }

    public function attributes(): array
    {
        $words = (array) __('poultry_daily.fields');
        $out = $words;

        foreach ($words as $key => $word) {
            $out['rows.*.'.$key] = $word;
        }

        return $out;
    }
}
