<?php

namespace App\Modules\LaundryPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M43.02 The page of prices: prices[work id][garment id, or "kg"] in taka, empty = not offered. Added by hand (batch 27). */
class LaundryPricesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['prices.*.*'];
    }

    public function rules(): array
    {
        return ['prices' => ['present', 'array', 'max:50'], 'prices.*' => ['array', 'max:500'], 'prices.*.*' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99']];
    }

    /** As Prices::save() takes it. @return array<string, array<string, int|null>> */
    public function prices(): array
    {
        $out = [];

        foreach ((array) $this->validated('prices') as $work => $row) {
            foreach (Str::isUuid($work) ? (array) $row : [] as $garment => $taka) {
                if ($garment === 'kg' || Str::isUuid($garment)) {
                    $out[$work][$garment === 'kg' ? '' : $garment] = blank($taka) ? null : Money::toPaisa((string) $taka);
                }
            }
        }

        return $out;
    }

    public function attributes(): array
    {
        return ['prices.*.*' => __('laundry_prices.price')];
    }
}
