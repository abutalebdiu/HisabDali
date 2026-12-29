<?php

namespace App\Modules\BookSeasons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BookSeasons\Support\SeasonSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M66.04 What is planned of the goods of one page, or "so many percent more than last year" for all that the filters show. Added by hand (batch 40). */
class SeasonPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['plan.*.qty', 'percent'];
    }

    protected function textFields(): array
    {
        return ['plan.*.note'];
    }

    public function rules(): array
    {
        return [
            'plan' => ['nullable', 'array', 'max:'.((int) SeasonSettings::get('plan_rows') + 10)],
            'plan.*' => ['array'],
            'plan.*.qty' => ['nullable', ...FieldRules::count(0, (int) SeasonSettings::get('plan_max'))],
            'plan.*.note' => ['nullable', ...FieldRules::shortText(120)],
            'percent' => ['nullable', ...FieldRules::count(0, (int) SeasonSettings::get('more_max'))],
        ];
    }

    /** @return array<string, array{qty: ?string, note: ?string}> by item id */
    public function rows(): array
    {
        $rows = [];

        foreach ((array) ($this->validated()['plan'] ?? []) as $id => $r) {
            Str::isUuid((string) $id) && $rows[(string) $id] = ['qty' => filled($r['qty'] ?? null) ? (string) $r['qty'] : null, 'note' => $r['note'] ?? null];
        }

        return $rows;
    }

    public function attributes(): array
    {
        return ['plan.*.qty' => __('book_seasons.plan.planned'), 'plan.*.note' => __('book_seasons.fields.note'), 'percent' => __('book_seasons.plan.percent')];
    }
}
