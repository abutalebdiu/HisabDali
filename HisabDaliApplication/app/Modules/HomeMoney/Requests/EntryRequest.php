<?php

namespace App\Modules\HomeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Voucher;
use App\Modules\HomeMoney\Support\Entries;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\HomeMoneySettings;
use App\Modules\HomeMoney\Support\Tiles;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * M52.01 An expense or an income of a home: a sum, a heading (a tile, one of
 * the list, or a new name), from or into which account, which day, and more
 * rows for a shopping list. The same form writes and puts right. Added by
 * hand (batch 32).
 */
class EntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function kind(): string
    {
        return $this->input('kind') === Entries::INCOME ? Entries::INCOME : Entries::EXPENSE;
    }

    protected function numericFields(): array
    {
        return ['amount', 'more.*.amount'];
    }

    protected function textFields(): array
    {
        return ['new_heading', 'words', 'more.*.words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // Rows without a sum were not used.
        $this->merge(['more' => array_values(array_filter((array) $this->input('more', []), fn ($r) => is_array($r) && (is_array($r['amount'] ?? null) || trim((string) ($r['amount'] ?? '')) !== '')))]);
    }

    public function rules(): array
    {
        $business = CurrentBusiness::get();
        $headings = Rule::in(Tiles::headings($business, $this->kind())->keys()->all());

        return [
            'kind' => ['required', Rule::in(Entries::KINDS)],
            'amount' => ['required', ...FieldRules::money()],
            'heading' => ['nullable', 'required_without:new_heading', 'uuid', $headings],
            'new_heading' => ['nullable', ...FieldRules::shortText((int) HomeMoneySettings::get('heading_max')), 'min:2'],
            'more' => ['nullable', 'array', 'max:'.(int) HomeMoneySettings::get('more_lines')],
            'more.*.amount' => ['required', ...FieldRules::money()],
            'more.*.heading' => ['nullable', 'uuid', $headings],
            'more.*.words' => ['nullable', ...FieldRules::shortText(200)],
            'account_id' => ['required', 'uuid', Rule::in(array_map(fn (array $a) => (string) $a['account']->getKey(), HomeBook::accounts($business)))],
            'day' => ['required', Rule::in(['today', 'yesterday', 'other'])],
            'other_day' => ['nullable', 'required_if:day,other', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::longText((int) HomeMoneySettings::get('words_max'))],
            'photo' => ['nullable', 'file', 'mimes:'.implode(',', (array) HomeMoneySettings::get('photo_mimes')), 'max:'.(int) HomeMoneySettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'],
            'form_key' => ['required', 'uuid'],
            'family_for' => ['nullable', function (string $attribute, mixed $value, Closure $fail) {
                is_string($value) || $fail(__('home_money.errors.gone'));
            }],
        ];
    }

    /** What Entries::record and Entries::change take. */
    public function wanted(): array
    {
        $paisa = fn (mixed $taka) => Money::toPaisa(number_format((float) $taka, 2, '.', ''));
        $own = trim((string) $this->validated('new_heading'));
        $first = ['heading' => $this->validated('heading'), 'new_heading' => $own, 'paisa' => $paisa($this->validated('amount'))];
        // A further row without a heading belongs to the first one's.
        $more = array_map(fn (array $r) => ($r['heading'] ?? null ? ['heading' => $r['heading']] : ['heading' => $first['heading'], 'new_heading' => $own]) + ['paisa' => $paisa($r['amount']), 'words' => $r['words'] ?? null], (array) ($this->validated('more') ?? []));

        return [
            'lines' => [$first, ...$more], 'account_id' => (string) $this->validated('account_id'), 'day' => $this->day(), 'words' => $this->validated('words'), 'form_key' => strtolower((string) $this->validated('form_key')),
            ...$this->family(),
        ];
    }

    public function day(): string
    {
        return match ($this->validated('day')) {
            'other' => (string) $this->validated('other_day'),
            'yesterday' => CarbonImmutable::parse(LedgerReport::today())->subDay()->toDateString(),
            default => LedgerReport::today(),
        };
    }

    public function photo(): ?UploadedFile
    {
        return $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null;
    }

    public function attributes(): array
    {
        return (array) __('home_money.fields') + ['more.*.amount' => __('home_money.fields.amount'), 'more.*.heading' => __('home_money.fields.heading'), 'more.*.words' => __('home_money.fields.words')];
    }

    public function messages(): array
    {
        return ['heading.required_without' => __('home_money.errors.heading'), 'amount.required' => __('home_money.errors.amount'), 'photo.dimensions' => __('home_money.errors.photo'), 'photo.mimes' => __('home_money.errors.photo')];
    }

    /** The choice "whose cost" of the family's page; read by its own class, which also checks that the member is of this family. */
    private function family(): array
    {
        $costs = 'App\\Modules\\Family\\Support\\FamilyCosts';

        return $this->has('family_for') && class_exists($costs) ? ['family_for' => $costs::readFor($this, Entries::memberOf($this->route('entry') ? Voucher::query()->find($this->route('entry')) : null))] : [];
    }
}
