<?php

namespace App\Modules\FarmerCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FarmerCredits\Support\Farmers;
use App\Modules\FarmerCredits\Support\FarmerSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M60.02 A batch of a farmer (store, update), a new day for it (move) and the day he sold it (sold). Which one is told by the route. Added by hand (batch 36). */
class FarmerBatchRequest extends FormRequest
{
    private const DAYS = ['started_on', 'sells_on', 'collect_on', 'sold_on'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['heads'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (self::DAYS as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }
    }

    public function rules(): array
    {
        $last = CarbonImmutable::parse(Farmers::today())->addDays((int) FarmerSettings::get('ahead_days'))->toDateString();
        $plan = ['nullable', 'string', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.$last];
        $words = ['name' => ['required', ...FieldRules::shortText(100)], 'heads' => ['nullable', ...FieldRules::count(1, 9999999)], 'note' => ['nullable', ...FieldRules::longText(500)]];

        return match (true) {
            $this->routeIs('*.store') => $words + ['started_on' => ['required', ...FieldRules::businessDate()], 'sells_on' => [...$plan, 'after_or_equal:started_on'], 'collect_on' => [...$plan, 'after_or_equal:started_on']],
            $this->routeIs('*.move') => ['sells_on' => $plan, 'collect_on' => $plan, 'reason' => ['required', 'min:2', ...FieldRules::shortText(200)]],
            $this->routeIs('*.sold') => ['sold_on' => ['required', ...FieldRules::businessDate()], 'collect_on' => [...$plan, 'after_or_equal:sold_on']],
            default => $words,
        };
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('farmer_credits.batch.fields'));
    }
}
