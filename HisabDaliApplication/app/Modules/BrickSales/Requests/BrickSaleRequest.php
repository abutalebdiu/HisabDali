<?php

namespace App\Modules\BrickSales\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSeasons\Support\BrickSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M72.04 One truck of bricks: rows[id of the class][qty|rate], qty in bricks or in thousands as the form says; classes without a number were not sold. Added by hand (batch 43). */
class BrickSaleRequest extends FormRequest
{
    /** Who may add a buyer on the form. */
    public const PARTY_KEY = 'core.party.party.create';

    public const UNITS = ['piece', 'thousand'];

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['rows.*.qty', 'rows.*.rate', 'hire', 'discount', 'paid'];
    }

    protected function mobileFields(): array
    {
        return ['new_party_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_party_name', 'truck', 'driver', 'place', 'words', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $rows = is_array($this->input('rows')) ? $this->input('rows') : [];
        $this->merge([
            'rows' => array_filter($rows, fn ($r, $id) => Str::isUuid($id) && is_array($r) && filled($r['qty'] ?? null) && $r['qty'] !== '0', ARRAY_FILTER_USE_BOTH),
            'day' => is_string($v = $this->input('day')) ? trim((string) BanglaInput::digits($v)) : $v, 'use_advance' => $this->boolean('use_advance'),
        ]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'unit' => ['required', ...FieldRules::oneOf(self::UNITS)],
            'rows' => ['required', 'array', 'max:100'],
            'rows.*.qty' => $this->input('unit') === 'thousand' ? ['required', ...FieldRules::quantity(), 'max:'.intdiv((int) BrickSettings::get('qty_max'), 1000)] : ['required', ...FieldRules::count(1, (int) BrickSettings::get('qty_max'))],
            'rows.*.rate' => ['required', ...FieldRules::money()],
            'store' => ['nullable', 'string', 'uuid'],
            'party_id' => ['nullable', 'string', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())->where('status', 'active')],
            'new_party_name' => Access::allows(self::PARTY_KEY) ? ['nullable', ...FieldRules::personName()] : ['exclude'],
            'new_party_mobile' => Access::allows(self::PARTY_KEY) ? ['nullable', ...FieldRules::mobile()] : ['exclude'],
            'truck' => ['nullable', ...FieldRules::shortText(40)],
            'driver' => ['nullable', ...FieldRules::shortText(80)],
            'place' => ['nullable', ...FieldRules::shortText(200)],
            'hire' => ['nullable', ...FieldRules::moneyOrZero()],
            'discount' => ['nullable', ...FieldRules::moneyOrZero()],
            'pay' => ['required', ...FieldRules::oneOf(BrickSales::PAY)],
            'paid' => $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'account_id' => ['nullable', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'use_advance' => ['boolean'],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** Beside a driver there is a name and no number. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => preg_match('/(\d[\s-]*){9,}/', (string) BanglaInput::digits((string) (is_string($this->input('driver')) ? $this->input('driver') : ''))) === 1 && $v->errors()->add('driver', __('brick_sales.errors.driver')));
    }

    public function messages(): array
    {
        return ['rows.required' => __('brick_sales.errors.nothing')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('brick_sales.fields'));

        return $f + ['rows.*.qty' => $f['qty'], 'rows.*.rate' => $f['rate']];
    }

    /** @return array<string, mixed> as BrickSales::write() takes it */
    public function sale(): array
    {
        $v = $this->validated();
        $pieces = fn (string $qty) => $v['unit'] === 'thousand' ? Num::parse($qty, Num::QTY) : (int) $qty;

        return ['rows' => array_map(fn (array $r) => ['pieces' => $pieces((string) $r['qty']), 'rate' => (string) $r['rate']], $v['rows'])] + $v;
    }
}
