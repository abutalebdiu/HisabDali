<?php

namespace App\Modules\Budgets\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Budgets\Support\Headings;
use App\Modules\Budgets\Support\Months;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Closure;
use Illuminate\Support\Str;

/**
 * M23.07 The budget of a month: amounts["whole" or heading] in taka, an empty
 * box is no budget; fill is the button that was pressed (copy, average, whole
 * or a heading). Whose headings and asset they are is checked by Budgets.
 * Added by hand (batch 23).
 */
class BudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amounts.*'];
    }

    public function rules(): array
    {
        $key = fn (string $attribute, mixed $value, Closure $fail) => $value === null || in_array($value, [Budgets::WHOLE, Budgets::COPY, Budgets::AVERAGE], true) || (is_string($value) && Str::isUuid($value)) ?: $fail(__('budgets.errors.heading'));

        return [
            'month' => ['required', fn (string $attribute, mixed $value, Closure $fail) => Months::parse($value) !== null && Months::inReach(Months::parse($value)) ?: $fail(__('budgets.errors.month'))],
            'asset' => ['nullable', 'uuid'],
            'amounts' => ['nullable', 'array', 'max:500'],
            'amounts.*' => ['nullable', ...FieldRules::moneyOrZero()],
            'fill' => ['nullable', $key],
        ];
    }

    public function month(): string
    {
        return (string) Months::parse($this->validated('month'));
    }

    public function asset(): ?string
    {
        return $this->validated('asset') ?: null;
    }

    public function fill(): ?string
    {
        return $this->validated('fill') ?: null;
    }

    /** @return array<string, ?int> */
    public function amounts(): array
    {
        return array_map(fn ($taka) => blank($taka) ? null : Money::toPaisa(number_format((float) $taka, 2, '.', '')), (array) ($this->validated('amounts') ?? []));
    }

    /** "বীজ ও চারা", not "amounts.0193…", in what is said about a box. */
    public function attributes(): array
    {
        $headings = Headings::of((string) CurrentBusiness::id());
        $out = ['amounts.'.Budgets::WHOLE => __('budgets.all'), 'month' => __('budgets.month'), 'asset' => __('budgets.asset')];

        foreach ($headings->ids() as $id) {
            $out['amounts.'.$id] = $headings->name($id);
        }

        return $out;
    }
}
