<?php

namespace App\Modules\Instalments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Modules\Loans\Requests\LoanRequest;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M13.10 A new thing bought in instalments: the thing (one of the register or
 * a new one), the seller, the price, what was paid down, the interest (or the
 * instalment, from which the interest follows) and the days. "is_opening" is a
 * plan from before HisabDali: then the price is what is still owed. Added by
 * hand (batch 21).
 */
class InstalmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'down', 'charge', 'instalment', 'every', 'count', 'remind_before_days'];
    }

    protected function textFields(): array
    {
        return ['asset_name', 'notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['is_opening' => $this->boolean('is_opening'), 'asset_mode' => $this->input('asset_mode') === 'new' ? 'new' : 'have']);
    }

    /** Types this person may add here. @return array<string, string> */
    public static function newTypes(): array
    {
        $may = (array) InstalmentSettings::get('new_asset_types');

        return array_filter(AssetTypes::forBusiness(CurrentBusiness::get()),
            fn (string $label, string $key) => in_array($key, $may, true) && in_array('own', AssetTypes::ownerships($key), true) && Access::allows(AssetTypes::permission($key, 'create')), ARRAY_FILTER_USE_BOTH);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        $opening = $this->boolean('is_opening');
        $new = $this->input('asset_mode') === 'new';
        $down = ! $opening && (float) $this->input('down') > 0;

        return [
            'party_id' => ['required', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)->where('status', 'active')],
            'asset_mode' => ['required', 'in:have,new'],
            'asset_id' => $new ? ['exclude'] : ['required', 'uuid', Rule::exists('assets', 'id')->where('business_id', $business)->where('status', 'active')->where('ownership', 'own')],
            'asset_type' => $new ? ['required', Rule::in(array_keys(self::newTypes()))] : ['exclude'],
            'asset_name' => $new ? ['required', 'min:'.InstalmentSettings::range('name')[0], ...FieldRules::shortText(InstalmentSettings::range('name')[1])] : ['exclude'],
            'account_id' => $opening ? ['exclude'] : ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)->where('status', 'active')->where('subtype', 'fixed_asset')->whereNot('code', '1490')],
            'bought_on' => ['required', ...FieldRules::businessDate()],
            'is_opening' => ['boolean'],
            'opening_on' => $opening ? ['required', ...FieldRules::businessDate(), 'after_or_equal:bought_on'] : ['exclude'],
            'price' => ['required', ...FieldRules::money()],
            'down' => $opening ? ['exclude'] : ['nullable', ...FieldRules::moneyOrZero()],
            'pay_account_id' => $down ? ['required', 'uuid', LoanRequest::paymentAccountRule($business)] : ['exclude'],
            'charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'instalment' => ['nullable', ...FieldRules::money()],
            ...self::termRules(),
            'count' => ['required', ...FieldRules::count(1, (int) InstalmentSettings::get('max_count'))],
            'notes' => ['nullable', ...FieldRules::longText((int) InstalmentSettings::get('notes_max'))],
            'key' => ['nullable', 'uuid'],
            'step' => ['nullable', 'in:look,save'],
            'seen' => ['nullable', 'string', 'max:80'],
        ];
    }

    /** How often, from when, and how many days before to tell. @return array<string, list<mixed>> */
    public static function termRules(): array
    {
        return [
            'freq' => ['required', Rule::in(array_keys((array) InstalmentSettings::get('freqs')))],
            'every' => ['nullable', ...FieldRules::count(1, 12)],
            'first_due_on' => ['required', ...FieldRules::planDate()],
            'remind_before_days' => ['nullable', ...FieldRules::count(0, (int) InstalmentSettings::get('remind_before_max'))],
        ];
    }

    /** Not more often apart than the setting says ("every 4 weeks" at most). */
    public static function checkEvery(Validator $v, FormRequest $request): void
    {
        $max = (int) (((array) InstalmentSettings::get('freqs'))[$request->input('freq')] ?? 1);

        if (! $v->errors()->has('every') && (int) ($request->input('every') ?: 1) > $max) {
            $v->errors()->add('every', __('instalments.errors.every', ['max' => Display::number($max)]));
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            self::checkEvery($v, $this);

            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if (! $this->boolean('is_opening') && $this->input('first_due_on') < $this->input('bought_on')) {
                $v->errors()->add('first_due_on', __('instalments.errors.first_before_buying'));
            }
            if ($this->boolean('is_opening') && (! InstalmentSettings::get('opening_enabled') || ! Access::allows('core.ledger.opening.create'))) {
                $v->errors()->add('is_opening', __('instalments.errors.opening_not_allowed'));
            }
        });
    }

    public function attributes(): array
    {
        return (array) __('instalments.fields');
    }

    /** @return array<string, mixed> what Instalments::create and ::quote take */
    public function serviceData(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => ($v[$key] ?? '') === '' || ($v[$key] ?? null) === null ? null : Num::parse(ltrim((string) $v[$key], '+'), 2);

        return [
            'party_id' => $v['party_id'],
            'asset_id' => $v['asset_id'] ?? null,
            'new_asset' => $v['asset_mode'] === 'new' ? ['type' => $v['asset_type'], 'name' => $v['asset_name']] : null,
            'account_id' => $v['account_id'] ?? null,
            'bought_on' => $v['bought_on'],
            'is_opening' => (bool) $v['is_opening'],
            'opening_on' => $v['opening_on'] ?? null,
            'price_paisa' => $paisa('price'),
            'down_paisa' => $paisa('down') ?? 0,
            'pay_account_id' => $v['pay_account_id'] ?? null,
            'charge_paisa' => $paisa('charge'),
            'instalment_paisa' => $paisa('instalment'),
            'freq' => $v['freq'], 'every' => (int) (($v['every'] ?? null) ?: 1), 'count' => (int) $v['count'], 'first_due_on' => $v['first_due_on'],
            'remind_before_days' => ($v['remind_before_days'] ?? null) === null || $v['remind_before_days'] === '' ? (int) InstalmentSettings::get('default_remind_before_days') : (int) $v['remind_before_days'],
            'notes' => $v['notes'] ?? null,
            'client_uuid' => isset($v['key']) ? strtolower((string) $v['key']) : null,
        ];
    }
}
