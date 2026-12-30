<?php

namespace App\Modules\FishDaily\Requests;

use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishDaily\Support\DaySheet;
use App\Modules\FishDaily\Support\Feed;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M85.03 The evening sheet of all ponds with fish. Buying feed on the spot is for those who may write money. Added by hand (batch 47). */
class DaySheetRequest extends PondForm
{
    protected function numericFields(): array
    {
        return ['bag_kg', ...array_map(fn (string $f) => 'rows.*.'.$f, ['feed', 'morning', 'cost', 'dead'])];
    }

    protected function textFields(): array
    {
        return ['rows.*.name', 'rows.*.cause', 'rows.*.note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : null, 'rows' => array_filter((array) $this->input('rows', []), fn ($r, $id) => is_array($r) && Str::isUuid($id), ARRAY_FILTER_USE_BOTH)]);
    }

    public function rules(): array
    {
        $amount = ['nullable', ...FieldRules::quantity(), 'max:9999999'];
        $buys = Access::allows('agri.livestock.money.create');

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'bag_kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000'],
            'stock_location_id' => ['nullable', 'uuid'],
            'rows' => ['required', 'array', 'max:'.(int) FishDailySettings::get('sheet_max')],
            'rows.*.feed' => $amount,
            'rows.*.morning' => $amount,
            'rows.*.unit' => ['nullable', ...FieldRules::oneOf(Feed::UNITS)],
            'rows.*.from' => ['nullable', 'string', 'regex:/^('.($buys ? 'bought|' : '').'[0-9a-f-]{36})$/i'],
            'rows.*.name' => ['nullable', ...FieldRules::shortText(100)],
            'rows.*.cost' => $buys ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'rows.*.pay' => $buys ? ['nullable', ...FieldRules::oneOf(['now', 'due'])] : ['exclude'],
            'rows.*.payment_account_id' => $buys ? ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'rows.*.party_id' => $buys ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            'rows.*.dead' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('heads_max'))],
            'rows.*.kind_id' => ['nullable', 'uuid'],
            'rows.*.cause' => ['nullable', ...FieldRules::shortText(200)],
            'rows.*.look' => ['nullable', ...FieldRules::oneOf(self::looks())],
            'rows.*.note' => ['nullable', ...FieldRules::longText(300)],
            'rows.*.was' => ['nullable', 'array:'.implode(',', array_keys(DaySheet::FIELDS))],
            'rows.*.was.*' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, array<string, mixed>> as DaySheet::save() takes it */
    public function pondRows(): array
    {
        return array_map(function (array $r) {
            $r['cost_paisa'] = blank($r['cost'] ?? null) ? 0 : Money::toPaisa((string) $r['cost']);
            unset($r['cost']);

            return $r;
        }, (array) $this->validated('rows'));
    }

    public function attributes(): array
    {
        $words = parent::attributes();
        $out = $words;

        foreach ($words as $key => $word) {
            $out['rows.*.'.$key] = $word;
        }

        return $out;
    }
}
