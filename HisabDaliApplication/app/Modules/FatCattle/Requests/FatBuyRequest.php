<?php

namespace App\Modules\FatCattle\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatCattle\Support\Tape;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M59.01 One or several animals bought on one day at one place. A row without a price, a name and a weight is an empty one. Added by hand (batch 36). */
class FatBuyRequest extends FormRequest
{
    use WeighFields;

    /** What makes a row more than an empty one; kind and sort have starting values. */
    private const SAYS = ['name', 'tag', 'colour', 'teeth', 'breed', 'age_months', 'price', 'kg', 'girth', 'length'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.price', 'rows.*.kg', 'rows.*.girth', 'rows.*.length', 'rows.*.age_months', 'paid', 'toll', 'broker', 'transport'];
    }

    protected function textFields(): array
    {
        return ['place_name', 'lot_name', 'party_name', 'note', 'rows.*.name', 'rows.*.tag', 'rows.*.colour', 'rows.*.teeth', 'rows.*.breed'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on'),
            // The number of the row stays, so that a message stands at its own row.
            'rows' => array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && array_filter(self::SAYS, fn (string $k) => filled($r[$k] ?? null)) !== []),
        ]);
    }

    public function rules(): array
    {
        $b = CurrentBusiness::id();
        $spent = array_filter(['toll', 'broker', 'transport'], fn (string $c) => is_numeric($this->input($c)) && (float) $this->input($c) > 0) !== [];

        return [
            'form_key' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'place' => ['required', ...FieldRules::oneOf(FatCattle::PLACES)],
            'place_name' => ['nullable', ...FieldRules::shortText(100)],
            'lot_id' => ['nullable', 'uuid', Rule::exists('fat_lots', 'id')->where('business_id', $b)],
            'lot_name' => ['nullable', ...FieldRules::shortText(100)],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $b)],
            'party_name' => Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'part', 'due'])],
            'paid' => $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => [$this->input('pay') === 'due' && ! $spent ? 'nullable' : 'required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'toll' => ['nullable', ...FieldRules::moneyOrZero()],
            'broker' => ['nullable', ...FieldRules::moneyOrZero()],
            'transport' => ['nullable', ...FieldRules::moneyOrZero()],
            'shared' => ['nullable', ...FieldRules::oneOf(FatBuys::SHARED)],
            'unit' => ['nullable', ...FieldRules::oneOf(self::UNITS)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'rows' => ['required', 'array', 'min:1', 'max:'.(int) FatSettings::get('rows_max')],
            'rows.*.name' => ['nullable', ...FieldRules::shortText(100)],
            'rows.*.tag' => ['nullable', ...FieldRules::shortText(40)],
            'rows.*.kind' => ['required', ...FieldRules::oneOf((array) FatSettings::get('kinds'))],
            'rows.*.sort' => ['required', ...FieldRules::oneOf(FatCattle::SORTS)],
            'rows.*.breed' => ['nullable', ...FieldRules::shortText(80)],
            'rows.*.colour' => ['nullable', ...FieldRules::shortText(60)],
            'rows.*.teeth' => ['nullable', ...FieldRules::shortText(80)],
            'rows.*.age_months' => ['nullable', ...FieldRules::count(0, 480)],
            'rows.*.price' => ['required', ...FieldRules::money()],
        ] + $this->weighRules('rows.*.');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $names = [];

            foreach ((array) $this->input('rows') as $i => $row) {
                $wrong = $this->tapeWrong($row, (string) $row['kind']);
                $wrong === null || $validator->errors()->add('rows.'.$i.'.'.$wrong[0], $wrong[1]);
                $name = mb_strtolower(trim((string) (($row['name'] ?? '') ?: ($row['tag'] ?? ''))));

                if ($name !== '' && in_array($name, $names, true)) {
                    $validator->errors()->add('rows.'.$i.'.name', (string) __('fat_buys.errors.same_name'));
                }

                $names[] = $name;
            }
        }];
    }

    /** @return array<string, mixed> as FatBuys::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);

        return [
            'form_key' => strtolower((string) $v['form_key']), 'done_on' => $v['done_on'], 'place' => $v['place'], 'place_name' => $v['place_name'] ?? null, 'lot_id' => ($v['lot_id'] ?? '') ?: null, 'lot_name' => $v['lot_name'] ?? null,
            'party_id' => ($v['party_id'] ?? '') ?: null, 'party_name' => $v['party_name'] ?? null, 'pay' => $v['pay'], 'paid_paisa' => $paisa($v['paid'] ?? null), 'payment_account_id' => ($v['payment_account_id'] ?? '') ?: null,
            'toll_paisa' => $paisa($v['toll'] ?? null), 'broker_paisa' => $paisa($v['broker'] ?? null), 'transport_paisa' => $paisa($v['transport'] ?? null), 'shared' => ($v['shared'] ?? '') ?: 'price', 'note' => $v['note'] ?? null,
            'rows' => array_map(fn (array $r) => [
                'name' => $r['name'] ?? null, 'tag' => $r['tag'] ?? null, 'kind' => $r['kind'], 'sort' => $r['sort'], 'breed' => $r['breed'] ?? null, 'colour' => $r['colour'] ?? null, 'teeth' => $r['teeth'] ?? null,
                'born_on' => blank($r['age_months'] ?? null) ? null : CarbonImmutable::parse($v['done_on'])->subMonthsNoOverflow((int) $r['age_months'])->toDateString(), 'price_paisa' => $paisa($r['price']),
            ] + Tape::read($r, $this->unit()), $v['rows']),
        ];
    }

    public function attributes(): array
    {
        $f = (array) __('fat_buys.fields');
        $row = (array) __('fat_cattle.fields');

        return $f + collect(['name', 'tag', 'kind', 'sort', 'breed', 'colour', 'teeth', 'age_months', 'price', 'kg', 'how', 'girth', 'length'])->mapWithKeys(fn (string $k) => ['rows.*.'.$k => $f[$k] ?? $row[$k]])->all();
    }
}
