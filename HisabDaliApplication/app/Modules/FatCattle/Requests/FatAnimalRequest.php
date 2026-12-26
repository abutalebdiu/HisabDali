<?php

namespace App\Modules\FatCattle\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatCattle\Support\Tape;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M59.01 An animal that was there already, or the facts of any animal changed. Added by hand (batch 36). */
class FatAnimalRequest extends FormRequest
{
    use WeighFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['age_years', 'age_months', 'price', 'kg', 'girth', 'length'];
    }

    protected function textFields(): array
    {
        return ['name', 'tag', 'breed', 'colour', 'teeth', 'place_name', 'price_words', 'notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('got_on')) && $this->merge(['got_on' => trim((string) BanglaInput::digits($this->input('got_on')))]);
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');

        return [
            'name' => [$new ? 'nullable' : 'required', ...FieldRules::shortText(100)],
            'tag' => ['nullable', ...FieldRules::shortText(40)],
            'sort' => ['required', ...FieldRules::oneOf(FatCattle::SORTS)],
            'lot_id' => ['nullable', 'uuid', Rule::exists('fat_lots', 'id')->where('business_id', CurrentBusiness::id())],
            'breed' => ['nullable', ...FieldRules::shortText(80)],
            'colour' => ['nullable', ...FieldRules::shortText(60)],
            'teeth' => ['nullable', ...FieldRules::shortText(80)],
            'age_years' => ['nullable', ...FieldRules::count(0, 40)],
            'age_months' => ['nullable', ...FieldRules::count(0, 480)],
            'place' => ['nullable', ...FieldRules::oneOf(FatCattle::PLACES)],
            'place_name' => ['nullable', ...FieldRules::shortText(100)],
            'price_words' => $this->money() ? ['nullable', ...FieldRules::shortText(80)] : ['exclude'],
            'unit' => ['nullable', ...FieldRules::oneOf(self::UNITS)],
            'notes' => ['nullable', ...FieldRules::longText(500)],
        ] + $this->weighRules() + ($new ? [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf((array) FatSettings::get('kinds'))],
            'got_on' => ['required', ...FieldRules::businessDate()],
            'price' => $this->money() ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) LivestockSettings::get('photo_kb')],
        ] : []);
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $wrong = $validator->errors()->isEmpty() ? $this->tapeWrong($this->all(), $this->isMethod('POST') ? (string) $this->input('kind') : FatCattle::find(CurrentBusiness::get(), (string) $this->route('animal'))->kind) : null;
            $wrong === null || $validator->errors()->add(...$wrong);
        }];
    }

    /** @return array<string, mixed> as FatCattle::add() and change() take it */
    public function details(?LivestockUnit $unit = null): array
    {
        $v = $this->validated();
        $months = filled($v['age_years'] ?? null) || filled($v['age_months'] ?? null) ? (int) ($v['age_years'] ?? 0) * 12 + (int) ($v['age_months'] ?? 0) : null;
        $out = array_diff_key($v, array_flip(['photo', 'price', 'age_years', 'age_months', 'unit', 'kg', 'how', 'girth', 'length'])) + Tape::read($v, $this->unit());
        // An empty age leaves what is known.
        $out['born_on'] = $months === null ? $unit?->born_on?->toDateString() : CarbonImmutable::parse(LivestockSettings::today())->subMonthsNoOverflow($months)->toDateString();
        $out['born_about'] = $months !== null || (bool) $unit?->born_about;

        return $unit === null ? ['got' => 'had', 'price_paisa' => blank($v['price'] ?? null) ? 0 : Money::toPaisa((string) $v['price'])] + $out : $out + $unit->only(['mother_unit_id']);
    }

    /** Prices only for who may write or see money. */
    private function money(): bool
    {
        return Access::allows('agri.livestock.money.create');
    }

    public function attributes(): array
    {
        return (array) __('fat_cattle.fields');
    }
}
