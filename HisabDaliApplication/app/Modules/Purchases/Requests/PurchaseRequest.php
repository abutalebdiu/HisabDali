<?php

namespace App\Modules\Purchases\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Account;
use App\Models\Voucher;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\AssetAccounts;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M11.01 Purchase form (PG-A43, PG-W14), also used by "ঠিক করুন" (with a
 * reason). Only what people type is taken: item, quantity, unit, rate,
 * store, batch and expiry per line; fixed-asset lines; charges; discount;
 * how much was paid and from where. Amounts, shares and totals are worked
 * out on the server (FR-M11.01-02). Blank rows are dropped. Bangla digits
 * are accepted everywhere (BR-TXT-03).
 */
class PurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['discount', 'lines.*.qty', 'lines.*.rate', 'assets.*.amount', 'charges.*.amount', 'payments.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['new_party_mobile'];
    }

    protected function textFields(): array
    {
        return ['notes', 'supplier_memo_no', 'new_party_name', 'reason', 'lines.*.batch_no', 'charges.*.description', 'assets.*.description'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $keep = fn (string $key, callable $filled) => collect((array) $this->input($key, []))
            ->filter(fn ($r) => is_array($r) && $filled($r))->values()->all();

        $lines = collect($keep('lines', fn ($r) => filled($r['item_id'] ?? null) || filled($r['qty'] ?? null)))
            ->map(function ($r) {
                if (filled($r['batch_no'] ?? null)) {
                    $r['batch_no'] = strtoupper((string) BanglaInput::digits(trim((string) $r['batch_no'])));
                }

                return $r;
            })->all();

        $mode = in_array($this->input('pay_mode'), ['full', 'none', 'part'], true) ? $this->input('pay_mode') : 'full';
        $payments = $keep('payments', fn ($r) => filled($r['amount'] ?? null) || ($mode === 'full' && filled($r['account_id'] ?? null)));

        $this->merge([
            'lines' => $lines,
            'assets' => $keep('assets', fn ($r) => filled($r['amount'] ?? null) || filled($r['account_id'] ?? null) && filled($r['asset_id'] ?? null)),
            'charges' => collect($keep('charges', fn ($r) => filled($r['amount'] ?? null)))
                ->map(fn ($r) => ['add_to_cost' => filter_var($r['add_to_cost'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    // An empty description takes the usual one ("ভ্যান ভাড়া").
                    'description' => filled($r['description'] ?? null) ? $r['description'] : (string) PurchaseSettings::get('charge_description_default')] + $r)->all(),
            'payments' => $mode === 'full' ? array_slice($payments, 0, 1) : ($mode === 'none' ? [] : $payments),
            'pay_mode' => $mode,
            'supplier_memo_no' => filled($this->input('supplier_memo_no')) ? BanglaInput::digits((string) $this->input('supplier_memo_no')) : null,
            'confirm_warnings' => $this->boolean('confirm_warnings'),
        ]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        $payment = Rule::exists('accounts', 'id')->where('business_id', $business)->where('is_payment_account', true)->where('status', Account::ACTIVE);
        [$descMin, $descMax] = PurchaseSettings::range('charge_description');
        [$reasonMin, $reasonMax] = PurchaseSettings::range('reverse_reason');
        // The purchase that is corrected keeps the accounts it already stands on.
        $old = $this->route('purchase');
        // Batch 29 (M45.01): with "own sites only" no other site, but for those the purchase stands on.
        $was = $old instanceof Voucher ? $old->lines()->get(['stock_location_id', 'operation_id']) : collect();
        [$ownStore, $ownSite] = [OwnSites::storeRule($was->pluck('stock_location_id')), OwnSites::operationRule($was->pluck('operation_id'))];

        $rules = [
            'voucher_date' => ['required', ...FieldRules::businessDate()],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)->where('status', 'active')],
            'new_party_name' => ['nullable', ...FieldRules::personName()],
            'new_party_mobile' => ['nullable', ...FieldRules::mobile()],
            'store_id' => ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $business)->where('status', StockLocation::ACTIVE), $ownStore],
            'supplier_memo_no' => ['nullable', ...FieldRules::shortText((int) PurchaseSettings::get('memo_no_max'))],
            'discount' => ['nullable', ...FieldRules::moneyOrZero()],
            'notes' => ['nullable', ...FieldRules::longText((int) PurchaseSettings::get('notes_max'))],

            'lines' => ['array', 'max:'.PurchaseSettings::get('max_lines')],
            'lines.*.item_id' => ['required', 'uuid', Rule::exists('items', 'id')->where('business_id', $business)->where('status', Item::ACTIVE)],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.unit_id' => ['required', 'uuid'],
            'lines.*.rate' => ['required', ...FieldRules::rate()],
            'lines.*.store_id' => ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $business)->where('status', StockLocation::ACTIVE), $ownStore],
            'lines.*.batch_no' => ['nullable', 'string', 'max:'.PurchaseSettings::get('batch_max'), 'regex:/^[A-Z0-9\/\-]+$/'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:voucher_date'],
            'lines.*.operation_id' => ['nullable', 'uuid', Rule::exists('operations', 'id')->where('business_id', $business), $ownSite],
            'lines.*.asset_id' => ['nullable', 'uuid', Rule::exists('assets', 'id')->where('business_id', $business)],

            'assets' => ['array'],
            'assets.*.account_id' => ['required', 'uuid', AssetAccounts::rule((string) $business, $old instanceof Voucher ? AssetAccounts::ofVoucher((string) $old->getKey()) : [])],
            'assets.*.asset_id' => ['nullable', 'uuid', Rule::exists('assets', 'id')->where('business_id', $business)],
            'assets.*.amount' => ['required', ...FieldRules::money()],
            'assets.*.description' => ['nullable', ...FieldRules::shortText(80)],

            'charges' => ['array'],
            'charges.*.description' => ['required', 'string', "min:{$descMin}", "max:{$descMax}"],
            'charges.*.amount' => ['required', ...FieldRules::money(), 'max:9999999.99'],
            'charges.*.paid_from_account_id' => ['required', 'uuid', $payment],
            'charges.*.add_to_cost' => ['boolean'],
            'charges.*.account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('account_type', 'expense')->where('status', Account::ACTIVE)],

            'pay_mode' => ['required', Rule::in(['full', 'none', 'part'])],
            'payments' => ['array'],
            'payments.*.account_id' => ['required', 'uuid', $payment],
            'payments.*.amount' => [$this->input('pay_mode') === 'part' ? 'required' : 'nullable', ...FieldRules::money()],
            'confirm_warnings' => ['boolean'],
        ];

        if ($this->routeIs('panel.purchases.correct_store')) {
            $rules['reason'] = ['required', 'string', "min:{$reasonMin}", "max:{$reasonMax}"];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $business = CurrentBusiness::get();

            if ($this->input('lines', []) === [] && $this->input('assets', []) === []) {
                $validator->errors()->add('lines', __('purchases.messages.no_lines'));
            }

            if (filled($this->input('party_id')) && filled($this->input('new_party_name'))) {
                $validator->errors()->add('new_party_name', __('purchases.messages.party_twice'));
            }

            if ($this->input('pay_mode') === 'part' && $this->input('payments', []) === []) {
                $validator->errors()->add('payments', __('purchases.messages.part_needs_amount'));
            }

            // FR-M11.01-07: a fixed-asset line needs the asset update key (Owner and Manager), never Data entry.
            if ($this->input('assets', []) !== [] && ! Access::allows('core.asset.asset.update')) {
                $validator->errors()->add('assets', __('purchases.messages.asset_not_allowed'));
            }

            foreach ((array) $this->input('lines', []) as $i => $line) {
                $item = Item::query()->find($line['item_id'] ?? null);

                if ($item && $business && ItemUnits::factor($item, $business, $line['unit_id'] ?? null, $this->input('voucher_date')) === null) {
                    $validator->errors()->add("lines.{$i}.unit_id", __('purchases.messages.unit_not_allowed', ['item' => $item->name]));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'lines.max' => __('purchases.messages.max_lines', ['max' => PurchaseSettings::get('max_lines')]),
            'lines.*.expiry_date.after_or_equal' => __('purchases.messages.expiry_before_purchase'),
            'lines.*.batch_no.regex' => __('purchases.messages.batch_format'),
        ];
    }

    public function attributes(): array
    {
        return [
            'voucher_date' => __('purchases.fields.voucher_date'),
            'party_id' => __('purchases.fields.party_id'),
            'new_party_name' => __('purchases.fields.new_party_name'),
            'new_party_mobile' => __('purchases.fields.new_party_mobile'),
            'store_id' => __('purchases.fields.store_id'),
            'supplier_memo_no' => __('purchases.fields.supplier_memo_no'),
            'discount' => __('purchases.fields.discount_total'),
            'notes' => __('purchases.fields.notes'),
            'reason' => __('purchases.fields.reason'),
            'lines.*.item_id' => __('purchases.fields.item_id'),
            'lines.*.qty' => __('purchases.fields.qty'),
            'lines.*.unit_id' => __('purchases.fields.unit_id'),
            'lines.*.rate' => __('purchases.fields.rate'),
            'lines.*.store_id' => __('purchases.fields.line_store'),
            'lines.*.batch_no' => __('purchases.fields.batch_no'),
            'lines.*.expiry_date' => __('purchases.fields.expiry_date'),
            'assets.*.account_id' => __('purchases.fields.asset_account'),
            'assets.*.asset_id' => __('purchases.fields.asset_id'),
            'assets.*.amount' => __('purchases.fields.amount'),
            'charges.*.description' => __('purchases.fields.charge_description'),
            'charges.*.amount' => __('purchases.fields.amount'),
            'charges.*.paid_from_account_id' => __('purchases.fields.paid_from'),
            'charges.*.account_id' => __('purchases.fields.charge_account'),
            'pay_mode' => __('purchases.fields.pay_mode'),
            'payments.*.account_id' => __('purchases.fields.paid_from'),
            'payments.*.amount' => __('purchases.fields.amount'),
        ];
    }
}
