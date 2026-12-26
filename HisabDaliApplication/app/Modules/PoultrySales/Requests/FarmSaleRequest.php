<?php

namespace App\Modules\PoultrySales\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultrySales\Support\FarmSales;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M57.04 One sale of eggs, birds, litter, bags or something else. A new name is only for those who may add parties. Added by hand (batch 35). */
class FarmSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['count', 'loose', 'heads', 'kg', 'rate', 'cut_kg', 'cut', 'paid', 'commission', 'transport'];
    }

    protected function textFields(): array
    {
        return ['name', 'party_name', 'note', 'cut_note', 'wait_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['done_on', 'shared_from'] as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }
    }

    public function rules(): array
    {
        $what = $this->input('what');
        $what = is_string($what) && in_array($what, FarmSales::WHATS, true) ? $what : null;
        $eggs = $what === 'eggs';
        $birds = $what === 'birds';
        $only = fn (bool $here, array $rules) => $here ? $rules : ['exclude'];

        return [
            'form_key' => ['required', 'uuid'],
            'what' => ['required', ...FieldRules::oneOf(FarmSales::WHATS)],
            'of' => [$birds ? 'required' : 'nullable', 'string', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'count' => $only(! $birds, [$eggs ? 'nullable' : 'required', ...FieldRules::quantity(), 'max:9999999']),
            'count_unit' => $only(! $birds, ['required', ...FieldRules::oneOf($eggs ? array_keys((array) EggSettings::get('units')) : (FarmSales::UNITS[$what] ?? []))]),
            'loose' => $only($eggs, ['nullable', ...FieldRules::count(0, 9999999)]),
            'name' => $only($what === 'other', ['required', ...FieldRules::shortText(80)]),
            'heads' => $only($birds, ['required', ...FieldRules::count(1, (int) LivestockBooksSettings::get('heads_max'))]),
            'kg' => $only($birds, ['nullable', ...FieldRules::quantity(), 'max:9999999']),
            'cut_kg' => $only($birds, ['nullable', ...FieldRules::quantity(), 'max:999999']),
            'rate' => ['required', ...FieldRules::money()],
            'price_by' => ['required', ...FieldRules::oneOf(self::priceBy($what))],
            'cut' => ['nullable', ...FieldRules::moneyOrZero()],
            'cut_note' => ['nullable', ...FieldRules::shortText(120)],
            'shared_from' => $only($eggs, ['nullable', ...FieldRules::businessDate(), 'before_or_equal:done_on']),
            'more_ok' => ['nullable', 'boolean'],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'party_name' => Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'part', 'due'])],
            'paid' => $only($this->input('pay') === 'part', ['required', ...FieldRules::money()]),
            'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'commission' => ['nullable', ...FieldRules::moneyOrZero()],
            'transport' => ['nullable', ...FieldRules::moneyOrZero()],
            'wait_ok' => ['nullable', 'boolean'],
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    /** What a price may be for. @return list<string> */
    public static function priceBy(?string $what): array
    {
        return match ($what) {
            'eggs' => [...array_keys((array) EggSettings::get('units')), 'all'], 'birds' => ['kg', 'piece', 'all'], default => ['unit', 'all']
        };
    }

    /** @return array<string, mixed> as FarmSales::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => blank($v[$key] ?? null) ? 0 : Money::toPaisa((string) $v[$key]);
        $or = fn (string $key) => ($v[$key] ?? '') === '' ? null : $v[$key];

        return [
            'form_key' => strtolower((string) $v['form_key']), 'what' => (string) $v['what'], 'done_on' => (string) $v['done_on'], 'batch_id' => $or('of'), 'count' => $or('count'), 'count_unit' => $or('count_unit'), 'loose' => (int) $or('loose'), 'name' => $or('name'),
            'heads' => (int) $or('heads'), 'kg' => $or('kg'), 'cut_kg' => $or('cut_kg'), 'rate_paisa' => $paisa('rate'), 'price_by' => (string) $v['price_by'], 'cut_paisa' => $paisa('cut'), 'cut_note' => $or('cut_note'), 'shared_from' => $or('shared_from'), 'more_ok' => (bool) $or('more_ok'),
            'party_id' => $or('party_id'), 'party_name' => $or('party_name'), 'pay' => (string) $v['pay'], 'paid_paisa' => $paisa('paid'), 'payment_account_id' => $or('payment_account_id'), 'commission_paisa' => $paisa('commission'), 'transport_paisa' => $paisa('transport'),
            'wait_ok' => (bool) $or('wait_ok'), 'wait_reason' => $or('wait_reason'), 'note' => $or('note'),
        ];
    }

    public function attributes(): array
    {
        return (array) __('poultry_sales.fields');
    }
}
