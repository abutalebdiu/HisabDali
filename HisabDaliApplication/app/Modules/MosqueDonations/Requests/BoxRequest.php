<?php

namespace App\Modules\MosqueDonations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M48.02 What a box held. The sum, or how many notes of each: then the notes
 * make the sum, and a sum that was typed too must be the same. Added by hand
 * (batch 30).
 */
class BoxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'notes.*'];
    }

    protected function textFields(): array
    {
        return ['box', 'words', 'counted_by.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $names = array_map(fn ($n) => People::cleanName($n), array_filter((array) $this->input('counted_by'), fn ($n) => is_string($n) && trim($n) !== ''));
        $notes = array_filter((array) $this->input('notes'), fn ($n) => is_string($n) && trim($n) !== '');
        $this->merge(['counted_by' => array_values(array_unique($names)), 'notes' => $notes]);

        // Nothing typed as the sum: the notes make it, when they are numbers.
        if (blank($this->input('amount')) && ($sum = self::sumOf($notes)) > 0) {
            $this->merge(['amount' => (string) $sum]);
        }
    }

    public function rules(): array
    {
        return [
            'box' => ['required', ...FieldRules::shortText(60)],
            'amount' => ['required', ...FieldRules::money()],
            'counted_by' => ['required', 'array', 'max:'.DonationSettings::get('counters_max')],
            'counted_by.*' => FieldRules::personName(),
            'notes' => ['array'],
            'notes.*' => FieldRules::count(0, 1000000),
            'account_id' => ['required', 'uuid'],
            'fund_id' => ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'one_yes' => ['nullable', 'boolean'],
            'twice_yes' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $sum = self::sumOf((array) $this->input('notes'));

            if ($sum > 0 && $sum * 100 !== Money::toPaisa((string) $this->input('amount'))) {
                $v->errors()->add('amount', __('mosque_donations.errors.notes_sum', ['sum' => Display::money($sum)]));
            }
        }];
    }

    public function attributes(): array
    {
        return ['counted_by.*' => __('mosque_donations.fields.counted_by'), 'notes.*' => __('mosque_donations.fields.notes')] + (array) __('mosque_donations.fields');
    }

    /** Whole taka of the notes; what is no number counts nothing. @param array<int|string, mixed> $notes */
    public static function sumOf(array $notes): int
    {
        $sum = 0;

        foreach (CashbookSettings::denominations() as $value) {
            $n = BanglaInput::number($notes[$value] ?? '');
            $sum += is_scalar($n) && preg_match('/^\d{1,7}$/', (string) $n) === 1 ? $value * (int) $n : 0;
        }

        return $sum;
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $notes = array_intersect_key(array_map('intval', (array) $this->validated('notes')), array_flip(CashbookSettings::denominations()));

        return ['paisa' => Money::toPaisa((string) $this->validated('amount')), 'notes' => $notes] + $this->safe()->except(['amount', 'notes']);
    }
}
