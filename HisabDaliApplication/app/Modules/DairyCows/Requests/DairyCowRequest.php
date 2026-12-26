<?php

namespace App\Modules\DairyCows\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M58.01 A cow, new or changed; with a price the purchase too. Generated with hisab:crud, changed by hand (batch 35). */
class DairyCowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function creating(): bool
    {
        return $this->isMethod('POST');
    }

    protected function numericFields(): array
    {
        return ['calvings_before', 'birth_kg', 'age_years', 'age_months', 'price', 'paid', 'transport'];
    }

    protected function textFields(): array
    {
        return ['name', 'tag', 'breed', 'colour', 'father', 'notes', 'party_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['born_on', 'got_on', 'in_milk_since', 'dry_since'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }
    }

    public function rules(): array
    {
        $mine = Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id());
        $rules = [
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'tag' => ['nullable', ...FieldRules::shortText(40)],
            'sex' => ['required', ...FieldRules::oneOf(['female', 'male'])],
            'stage' => ['nullable', ...FieldRules::oneOf(array_unique([...Cows::FEMALE, ...Cows::MALE]))],
            'in_milk_since' => ['nullable', ...FieldRules::businessDate()],
            'dry_since' => ['nullable', ...FieldRules::businessDate()],
            'calvings_before' => ['nullable', ...FieldRules::count(0, 20)],
            'breed' => ['nullable', ...FieldRules::shortText(80)],
            'colour' => ['nullable', ...FieldRules::shortText(60)],
            'born_on' => ['nullable', ...FieldRules::businessDate()],
            'age_years' => ['nullable', ...FieldRules::count(0, 40)],
            'age_months' => ['nullable', ...FieldRules::count(0, 480)],
            'mother_unit_id' => ['nullable', 'uuid'],
            'father' => ['nullable', ...FieldRules::shortText(120)],
            'birth_kg' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.1', 'max:200'],
            'notes' => ['nullable', ...FieldRules::longText(500)],
        ];

        if (! $this->creating()) {
            return $rules;
        }

        $buys = $this->input('got') === 'bought' && Access::allows('agri.livestock.money.create') && filled($this->input('price'));

        return $rules + [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf((array) DairySettings::get('kinds'))],
            'got' => ['required', ...FieldRules::oneOf(['had', 'bought', 'born'])],
            'got_on' => ['required', ...FieldRules::businessDate()],
            'plan_id' => ['nullable', 'string', 'max:40'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) LivestockSettings::get('photo_kb')],
            'price' => $buys ? ['required', ...FieldRules::money()] : ['exclude'],
            'pay' => $buys ? ['required', ...FieldRules::oneOf(['now', 'part', 'due'])] : ['exclude'],
            'paid' => $buys && $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => $buys ? ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'party_id' => $buys ? ['nullable', 'uuid', $mine] : ['exclude'],
            'party_name' => $buys && Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'transport' => $buys ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (blank($this->input('name')) && blank($this->input('tag'))) {
                $validator->errors()->add('name', __('dairy_cows.errors.name'));
            }
            // Carriage or money paid goes into the books with the price; alone it would be lost without a word.
            if ($this->creating() && $this->input('got') === 'bought' && Access::allows('agri.livestock.money.create') && blank($this->input('price')) && (filled($this->input('transport')) || ($this->input('pay') === 'part' && filled($this->input('paid'))))) {
                $validator->errors()->add('price', __('dairy_cows.errors.price'));
            }
            if (is_string($this->input('stage')) && $this->input('stage') !== '' && ! in_array($this->input('stage'), $this->input('sex') === 'male' ? Cows::MALE : Cows::FEMALE, true)) {
                $validator->errors()->add('stage', __('dairy_cows.errors.stage'));
            }
        }];
    }

    /** @return array<string, mixed> as Cows::add() and change() take it */
    public function details(?LivestockUnit $cow = null): array
    {
        $v = array_diff_key($this->validated(), array_flip(['photo', 'price', 'pay', 'paid', 'payment_account_id', 'party_id', 'party_name', 'transport']));
        $v['name'] = filled($v['name'] ?? null) ? $v['name'] : ($v['tag'] ?? null);
        $months = (int) ($v['age_years'] ?? 0) * 12 + (int) ($v['age_months'] ?? 0);
        $about = blank($v['born_on'] ?? null) && (filled($v['age_years'] ?? null) || filled($v['age_months'] ?? null));
        unset($v['age_years'], $v['age_months']);

        if ($about) {
            $v['born_on'] = CarbonImmutable::parse(LivestockSettings::today())->subMonthsNoOverflow($months)->toDateString();
        }

        // A guessed day stays a guess until another day is typed.
        $v['born_about'] = $about || ($cow !== null && $cow->born_about && $cow->born_on?->toDateString() === ($v['born_on'] ?? null));
        $v['stage'] = ($v['stage'] ?? null) ?: null;
        // No choice on the form, no plan.
        $this->has('plan_id') || $v['plan_id'] = CarePlans::NONE;
        $v['calvings_before'] = (int) ($v['calvings_before'] ?? 0);

        return $v;
    }

    /** @return array<string, mixed>|null as Trades::write() takes it, without a price nothing */
    public function buy(): ?array
    {
        $v = $this->validated();

        if (blank($v['price'] ?? null)) {
            return null;
        }

        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);

        return ['amount_paisa' => $paisa($v['price']), 'pay' => $v['pay'], 'paid_paisa' => $paisa($v['paid'] ?? null), 'payment_account_id' => ($v['payment_account_id'] ?? '') ?: null, 'party_id' => ($v['party_id'] ?? '') ?: null, 'party_name' => $v['party_name'] ?? null, 'transport_paisa' => $paisa($v['transport'] ?? null)];
    }

    public function attributes(): array
    {
        return (array) __('dairy_cows.fields');
    }
}
