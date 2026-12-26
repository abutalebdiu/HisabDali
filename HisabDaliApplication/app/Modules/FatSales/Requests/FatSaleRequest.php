<?php

namespace App\Modules\FatSales\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FatSales\Support\FatSaleSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M59.04 One sale of one or several animals. Rows come as rows[animal id][price|kg]; an animal without a price was not sold. Added by hand (batch 36). */
class FatSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.price', 'rows.*.kg', 'paid', 'toll', 'broker', 'transport'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'place_words', 'keep_words', 'wait_reason', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['done_on', 'keep_until'] as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }

        $rows = is_array($this->input('rows')) ? $this->input('rows') : [];
        $this->merge(['rows' => array_filter($rows, fn ($r, $id) => Str::isUuid($id) && is_array($r) && (filled($r['price'] ?? null) || filled($r['kg'] ?? null)), ARRAY_FILTER_USE_BOTH)]);
    }

    public function rules(): array
    {
        $last = CarbonImmutable::parse(FatSaleSettings::today())->addDays((int) FatSaleSettings::get('ahead_days'))->toDateString();

        return [
            'form_key' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'rows' => ['required', 'array', 'max:'.(int) FatSaleSettings::get('animals_max')],
            'rows.*.price' => ['required', ...FieldRules::money()],
            'rows.*.kg' => ['nullable', ...FieldRules::quantity(), 'gt:0', 'max:3000'],
            'place' => ['required', ...FieldRules::oneOf(FatSaleSettings::PLACES)],
            'place_words' => ['nullable', ...FieldRules::shortText(100)],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'party_name' => Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'part', 'due'])],
            'paid' => $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'toll' => ['nullable', ...FieldRules::moneyOrZero()],
            'broker' => ['nullable', ...FieldRules::moneyOrZero()],
            'transport' => ['nullable', ...FieldRules::moneyOrZero()],
            'keep_until' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:done_on', 'before_or_equal:'.$last],
            'keep_words' => ['nullable', ...FieldRules::shortText(200)],
            'booked_ok' => ['nullable', 'boolean'],
            'wait_ok' => ['nullable', 'boolean'],
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('fat_sales.errors.rows'), 'rows.*.price.required' => __('fat_sales.errors.price')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('fat_sales.fields'));

        return $f + ['rows.*.price' => $f['price'], 'rows.*.kg' => $f['kg']];
    }

    /** @return array<string, mixed> as FatSales::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => blank($v[$key] ?? null) ? 0 : Money::toPaisa((string) $v[$key]);
        $or = fn (string $key) => ($v[$key] ?? '') === '' ? null : $v[$key];
        $rows = [];

        foreach ($v['rows'] as $id => $r) {
            $rows[] = ['unit_id' => (string) $id, 'price_paisa' => Money::toPaisa((string) $r['price']), 'kg' => ($r['kg'] ?? null) ?: null];
        }

        return [
            'form_key' => strtolower((string) $v['form_key']), 'done_on' => (string) $v['done_on'], 'rows' => $rows, 'place' => (string) $v['place'], 'place_words' => $or('place_words'), 'party_id' => $or('party_id'), 'party_name' => $or('party_name'), 'pay' => (string) $v['pay'], 'paid_paisa' => $paisa('paid'),
            'payment_account_id' => $or('payment_account_id'), 'toll_paisa' => $paisa('toll'), 'broker_paisa' => $paisa('broker'), 'transport_paisa' => $paisa('transport'), 'keep_until' => $or('keep_until'), 'keep_words' => $or('keep_words'),
            'booked_ok' => (bool) $or('booked_ok'), 'wait_ok' => (bool) $or('wait_ok'), 'wait_reason' => $or('wait_reason'), 'note' => $or('note'),
        ];
    }
}
