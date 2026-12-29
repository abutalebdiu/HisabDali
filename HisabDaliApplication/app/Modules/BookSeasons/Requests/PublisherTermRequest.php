<?php

namespace App\Modules\BookSeasons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M66.04 Terms of return of one publisher; all may stay empty. Added by hand (batch 40). */
class PublisherTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['return_days', 'most_percent'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return ['return_days' => ['nullable', ...FieldRules::count(1, 3650)], 'most_percent' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'], 'words' => ['nullable', ...FieldRules::shortText(300)]];
    }

    /** @return array{return_days: ?int, most_percent_bp: ?int, words: ?string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['return_days' => filled($v['return_days'] ?? null) ? (int) $v['return_days'] : null, 'most_percent_bp' => filled($v['most_percent'] ?? null) ? Num::parse((string) $v['most_percent'], 2) : null, 'words' => filled($v['words'] ?? null) ? $v['words'] : null];
    }

    public function attributes(): array
    {
        return (array) __('publisher_returns.fields');
    }
}
