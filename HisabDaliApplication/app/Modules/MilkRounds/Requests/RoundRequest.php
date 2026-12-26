<?php

namespace App\Modules\MilkRounds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\Ledger\Support\Money;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\MilkRounds\Models\MilkRoundDay;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M58.05 The litres of one round, a field for each customer. "was" is what the page showed. A price for this milk alone is read only from who may set prices. Added by hand (batch 36). */
class RoundRequest extends FormRequest
{
    private const LISTS = ['milk', 'was', 'price', 'price_was', 'price_note', 'price_note_was'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['milk.*', 'was.*', 'price.*', 'price_was.*'];
    }

    protected function textFields(): array
    {
        return ['wait_reason', 'price_note.*', 'price_note_was.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);

        // Only fields of customers: a key that is no id is not read.
        foreach (self::LISTS as $list) {
            is_array($this->input($list)) && $this->merge([$list => array_filter($this->input($list), fn ($k) => Str::isUuid((string) $k), ARRAY_FILTER_USE_KEY)]);
        }
    }

    public function rules(): array
    {
        $list = ['nullable', 'array', 'max:'.MilkSettings::get('customers_max')];
        $priced = Access::allows('agri.livestock.milk.manage');

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'time' => ['required', ...FieldRules::oneOf(MilkFigures::TIMES)],
            'milk' => $list,
            'milk.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.MilkSettings::get('litre_max')],
            'was' => $list,
            'was.*' => ['nullable', 'numeric'],
            'wait' => ['nullable', ...FieldRules::oneOf([MilkRoundDay::KEPT, MilkRoundDay::MIXED])],
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
        ] + ($priced ? [
            'price' => $list, 'price_was' => $list, 'price_note' => $list, 'price_note_was' => $list,
            'price.*' => ['nullable', ...FieldRules::money(), 'max:100000'], 'price_was.*' => ['nullable', ...FieldRules::money(), 'max:100000'],
            'price_note.*' => ['nullable', ...FieldRules::shortText(60)], 'price_note_was.*' => ['nullable', ...FieldRules::shortText(60)],
        ] : []);
    }

    /** @return array<string, ?float> */
    public function litres(string $list): array
    {
        return array_map(fn (mixed $v) => blank($v) ? null : (float) $v, (array) ($this->validated($list) ?? []));
    }

    /** @return array<string, array{paisa: ?int, note: ?string}>|null null when the page had no fields for a price */
    public function prices(string $suffix = ''): ?array
    {
        $v = $this->validated();

        if (! isset($v['price'.$suffix])) {
            return null;
        }

        $out = [];

        foreach ($v['price'.$suffix] as $id => $taka) {
            $paisa = blank($taka) ? null : Money::toPaisa((string) $taka);
            $out[$id] = ['paisa' => $paisa, 'note' => $paisa === null ? null : (($v['price_note'.$suffix][$id] ?? '') ?: null)];
        }

        return $out;
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('milk_rounds.fields'));

        return $f + ['milk.*' => $f['milk'], 'price.*' => $f['price'], 'price_note.*' => $f['price_note']];
    }
}
