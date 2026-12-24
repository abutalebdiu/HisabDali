<?php

namespace App\Modules\MosqueAssets\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Asset;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Farm\Support\PaperChecklist;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\MosqueAssets\Support\AssetsSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M48.07 The forms of the assets of a mosque; the route says which one it is. Added by hand (batch 30). */
class AssetsRequest extends FormRequest
{
    /** Numbers of papers, kept with English digits so that a search finds them. */
    private const NUMBERS = ['dag', 'khatian', 'deed_no', 'waqf_no'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['area_value', 'cost', 'rent', 'pieces', 'amount', 'came_on', 'deed_on', 'rent_from', 'looked_on', 'day', 'rows.*.pieces'];
    }

    protected function textFields(): array
    {
        return ['name', 'address', 'notes', 'came_by', 'mouza', 'mutawalli', 'used_by', 'rent_words', 'dispute', 'kept_at', 'reason', 'words', 'rows.*.kept_at', ...self::NUMBERS];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (self::NUMBERS as $field) {
            is_string($this->input($field)) && $this->merge([$field => BanglaInput::digits($this->input($field))]);
        }
    }

    public function rules(): array
    {
        $sum = [...FieldRules::money(), 'max:'.AssetsSettings::get('max_sum')];
        $old = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1700-01-01', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()];
        $words = fn (int $max) => ['nullable', ...FieldRules::shortText($max)];
        $pieces = ['nullable', ...FieldRules::count(0, 1000000)];
        $common = ['name' => ['required', 'min:2', ...FieldRules::shortText(100)], 'address' => $words(250), 'notes' => ['nullable', ...FieldRules::longText(500)], 'came' => ['nullable', Rule::in(MosqueAsset::CAME)], 'came_by' => $words(120), 'came_on' => $old, 'cost' => ['nullable', ...$sum]];
        $place = ['area_value' => ['nullable', 'numeric', 'decimal:0,4', 'min:0.0001', 'max:100000'], 'area_unit' => ['nullable', 'required_with:area_value', Rule::in(array_keys(AreaUnits::options(CurrentBusiness::get())))],
            'mouza' => $words(80), 'dag' => $words(120), 'khatian' => $words(120), 'deed_no' => $words(60), 'deed_on' => $old, 'waqf_no' => $words(60), 'mutawalli' => $words(120), 'used_for' => ['nullable', Rule::in(MosqueAsset::USES)], 'used_by' => $words(120),
            'rent' => ['nullable', ...$sum], 'rent_per' => ['nullable', 'required_with:rent', Rule::in(['month', 'year'])], 'rent_from' => ['nullable', ...FieldRules::planDate()], 'rent_words' => $words(200), 'dispute' => ['nullable', ...FieldRules::longText(500)]];
        $thing = ['pieces' => $pieces, 'kept_at' => $words(120), 'condition' => ['nullable', Rule::in(MosqueAsset::CONDITIONS)], 'looked_on' => $old];

        return match ($this->form()) {
            'store' => ['type' => ['required', Rule::in(MosqueAsset::TYPES)], 'form_key' => ['required', 'uuid']] + $common + ($this->isPlace() ? $place : $thing),
            'update' => $common + ($this->isPlace() ? $place : $thing),
            'look.store' => ['day' => ['required', ...FieldRules::businessDate()], 'rows' => ['required', 'array', 'max:'.AssetsSettings::get('look_max')], 'rows.*.on' => ['nullable', 'boolean'], 'rows.*.pieces' => $pieces, 'rows.*.kept_at' => $words(120), 'rows.*.condition' => ['nullable', Rule::in(MosqueAsset::CONDITIONS)]],
            'income' => ['amount' => ['required', ...$sum], 'day' => ['required', ...FieldRules::businessDate()], 'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))], 'fund_id' => ['nullable', 'uuid'], 'words' => $words(200), 'form_key' => ['required', 'uuid']],
            'paper' => ['kind' => ['required', Rule::in(array_merge(...(PaperChecklist::expected('own') ?: [[]])))], 'absent' => ['required', 'boolean']],
            // Only to put it away; bringing it back needs no words.
            default => ['reason' => $this->asset()?->isActive() ? ['required', 'string', 'min:3', 'max:250'] : ['nullable']],
        };
    }

    public function after(): array
    {
        return ! in_array($this->form(), ['store', 'update'], true) ? [] : [
            function (Validator $validator) {
                $name = $this->input('name');

                if (is_string($name) && ! $validator->errors()->has('name') && AssetRegister::nameTaken($this->type(), $name, $this->asset()?->getKey())) {
                    $validator->errors()->add('name', __('assets.name_exists', ['name' => $name, 'type' => AssetTypes::label($this->type())]));
                }

                $unit = $this->input('area_unit');

                if (filled($this->input('area_value')) && is_string($unit) && ! $validator->errors()->has('area_unit') && AreaUnits::factor($unit, CurrentBusiness::get()) === null) {
                    $validator->errors()->add('area_unit', __('mosque_assets.errors.unit'));
                }
            },
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_assets.fields') + ['rows.*.pieces' => __('mosque_assets.fields.pieces'), 'rows.*.kept_at' => __('mosque_assets.fields.kept_at')];
    }

    /** panel.mosque_assets.store is the form "store". */
    public function form(): string
    {
        return str_replace('panel.mosque_assets.', '', (string) $this->route()?->getName());
    }

    public function asset(): ?Asset
    {
        $asset = $this->route('asset');

        return $asset instanceof Asset ? $asset : null;
    }

    public function type(): string
    {
        return (string) ($this->asset()?->asset_type ?? (is_string($this->input('type')) ? $this->input('type') : 'land'));
    }

    private function isPlace(): bool
    {
        return MosqueAsset::isPlace($this->type());
    }

    /** What goes to the asset of M33. @return array<string, mixed> */
    public function core(): array
    {
        $v = $this->validated();
        $core = ['name' => trim((string) $v['name']), 'address' => $v['address'] ?? null, 'notes' => $v['notes'] ?? null];

        if ($this->isPlace()) {
            $core += ['area_value' => filled($v['area_value'] ?? null) ? $v['area_value'] : null, 'area_unit' => filled($v['area_value'] ?? null) ? $v['area_unit'] : null];
        }

        // What was paid stands with the asset for information; nothing is posted (BR-M33.01-04).
        if (($v['came'] ?? null) === 'bought') {
            $core += ['purchase_date' => $v['came_on'] ?? null, 'purchase_cost_paisa' => $this->paisa('cost')];
        }

        return $core;
    }

    /** What stands beside it. @return array<string, mixed> */
    public function own(): array
    {
        $v = $this->validated();
        $rent = $this->isPlace() ? $this->paisa('rent') : null;
        $keys = array_flip(['came', 'came_by', 'came_on', 'mouza', 'dag', 'khatian', 'deed_no', 'deed_on', 'waqf_no', 'mutawalli', 'used_for', 'used_by', 'rent_words', 'dispute', 'pieces', 'kept_at', 'condition', 'looked_on']);

        return array_map(fn ($x) => blank($x) ? null : $x, array_intersect_key($v, $keys)) + ($this->isPlace() ? ['rent_paisa' => $rent, 'rent_per' => $rent === null ? null : $v['rent_per'], 'rent_from' => $rent === null ? null : ($v['rent_from'] ?? null)] : []);
    }

    /** Ticked things of the look-over. @return array<string, array{pieces: ?int, kept_at: ?string, condition: ?string}> */
    public function looked(): array
    {
        return collect((array) $this->validated('rows', []))->filter(fn ($r, $id) => Str::isUuid((string) $id) && ! empty($r['on']))
            ->mapWithKeys(fn (array $r, string $id) => [strtolower($id) => ['pieces' => blank($r['pieces'] ?? null) ? null : (int) $r['pieces'], 'kept_at' => $r['kept_at'] ?? null, 'condition' => $r['condition'] ?? null]])->all();
    }

    public function paisa(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }
}
