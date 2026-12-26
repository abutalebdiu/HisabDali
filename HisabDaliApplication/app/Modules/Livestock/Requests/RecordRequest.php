<?php

namespace App\Modules\Livestock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\StockPick;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * M30.02 One record. Only the fields of its kind are read. Out of the stock
 * is for those who may see items, a purchase for those who may write
 * expenses; everybody else writes the amount. Added by hand (batch 25).
 */
class RecordRequest extends FormRequest
{
    public const BUY_KEY = 'core.ledger.expense.create';

    /** Where feed or medicine may come from for this person. @return list<string> */
    public static function sources(): array
    {
        $stock = StockPick::on(CurrentBusiness::get());

        return ['none', ...($stock ? ['stock'] : []), ...(Access::allows(self::BUY_KEY) ? ['bought'] : [])];
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'cost', 'morning', 'evening', 'broken', 'sample', 'heads', 'dead_born', 'remind_days', 'wait.*'];
    }

    protected function textFields(): array
    {
        return ['name', 'seen', 'dose', 'by_whom', 'cause', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Batch 35: breeding may cost something, but mostly nothing is said of it.
        $this->input('kind') === 'breeding' && ! $this->filled('source') && $this->merge(['source' => 'none']);

        foreach (['done_on', 'next_on'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }
    }

    public function rules(): array
    {
        $kind = (string) $this->input('kind');
        $words = fn (int $most) => ['nullable', ...FieldRules::shortText($most)];
        $qty = ['nullable', ...FieldRules::quantity(), 'gt:0', 'max:9999999'];
        $rules = [
            'form_key' => ['required', 'uuid'],
            'of' => ['required', 'string', 'max:40'],
            'kind' => ['required', ...FieldRules::oneOf(LivestockRecord::WRITTEN)],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'kind_id' => ['nullable', 'uuid'],
            'note' => [$kind === 'note' ? 'required' : 'nullable', ...FieldRules::longText(500)],
        ];

        if (in_array($kind, Records::COSTS, true)) {
            $source = $this->input('source');
            $bought = $source === 'bought';
            $rules += [
                'source' => ['required', ...FieldRules::oneOf(self::sources())],
                'item_id' => $source === 'stock' ? ['required', 'uuid'] : ['exclude'],
                'stock_location_id' => $source === 'stock' ? ['required', 'uuid'] : ['exclude'],
                'qty' => $source === 'stock' || ($kind === 'feed' && $source === 'none') ? ['required', ...array_slice($qty, 1)] : $qty,
                'unit' => $source === 'stock' ? ['exclude'] : ['nullable', ...FieldRules::oneOf(array_keys((array) __('livestock.units')))],
                'cost' => $bought ? ['required', ...FieldRules::money()] : ['exclude'],
                'pay' => $bought ? ['required', ...FieldRules::oneOf(['now', 'due'])] : ['exclude'],
                'payment_account_id' => $bought && $this->input('pay') !== 'due' ? ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
                'party_id' => $bought ? ['nullable', 'required_if:pay,due', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            ];
        }

        $medicine = [
            'name' => ['required', ...FieldRules::shortText(120)], 'seen' => $words(300), 'dose' => $words(120), 'by_whom' => $words(100), 'entry_id' => ['nullable', 'uuid'], 'wait' => ['nullable', 'array:'.implode(',', Records::WAIT)],
            'wait.*' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('wait_max_days'))],
        ];

        $rules += match ($kind) {
            'feed' => ['name' => $words(100)],
            'treatment', 'vaccine', 'worming' => $medicine,
            'weight' => ['qty' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:5000'], 'sample' => ['nullable', ...FieldRules::count(1, 100000)]],
            'death' => ['heads' => ['required', ...FieldRules::count(1, (int) LivestockSettings::get('heads_max'))], 'cause' => $words(200), 'lost' => ['nullable', 'boolean']],
            'birth' => ['heads' => ['required', ...FieldRules::count(0, 100000)], 'dead_born' => ['nullable', ...FieldRules::count(0, 100000)]],
            'breeding' => ['name' => $words(100), 'by_whom' => $words(100)],
            'milk' => ['morning' => ['nullable', 'required_without:evening', ...FieldRules::quantity(), 'max:10000'], 'evening' => ['nullable', ...FieldRules::quantity(), 'max:10000']],
            'eggs' => ['qty' => ['required', ...FieldRules::count(0, 1000000)], 'broken' => ['nullable', ...FieldRules::count(0, 1000000)]],
            'drink' => ['qty' => ['required', ...array_slice($qty, 1)]],
            'water' => ['work' => ['required', ...FieldRules::oneOf(array_keys((array) __('livestock.works')))], 'name' => $words(100)],
            default => [],
        };

        if (in_array($kind, Care::KINDS, true)) {
            $rules += [
                'next_on' => ['nullable', 'date_format:Y-m-d', 'after:done_on', 'before_or_equal:'.CarbonImmutable::parse(LivestockSettings::today())->addDays((int) LivestockSettings::get('next_max_days'))->toDateString()],
                'remind_days' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('remind_days_max'))],
            ];
        }
        if (in_array($kind, ['vaccine', 'worming', 'birth'], true)) {
            $rules['answers'] = ['nullable', 'uuid'];
        }

        return $rules;
    }

    /** @return array<string, mixed> as Records::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $v['cost_paisa'] = blank($v['cost'] ?? null) ? 0 : Money::toPaisa((string) $v['cost']);
        unset($v['cost'], $v['of'], $v['kind']);

        return $v;
    }

    public function attributes(): array
    {
        $words = (array) __('livestock.fields');
        $kind = (string) $this->input('kind');
        $words['name'] = match ($kind) {
            'feed' => $words['feed_name'], 'treatment', 'worming' => $words['medicine'], 'vaccine' => $words['vaccine_name'], 'water' => $words['material'], 'breeding' => $words['bull'], default => $words['name'],
        };
        $words['qty'] = ['weight' => $words['weight'], 'eggs' => $words['good'], 'drink' => $words['drunk']][$kind] ?? $words['qty'];
        $words['heads'] = ['death' => $words['dead'], 'birth' => $words['born_alive']][$kind] ?? $words['heads'];
        $words['next_on'] = $kind === 'breeding' ? $words['expected_on'] : $words['next_on'];

        return $words + ['wait.*' => $words['wait']];
    }
}
