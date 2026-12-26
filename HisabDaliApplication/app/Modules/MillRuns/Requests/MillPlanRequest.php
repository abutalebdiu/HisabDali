<?php

namespace App\Modules\MillRuns\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Support\MillSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M61.01 A note of what will be dried or milled: the day and about how much. Added by hand (batch 37). */
class MillPlanRequest extends FormRequest
{
    use WeighsMill;

    protected $errorBag = 'plan';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['maunds', 'kilos'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDay();
    }

    public function rules(): array
    {
        $today = MillSettings::today();

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(MillRun::KINDS)],
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.CarbonImmutable::parse($today)->addDays((int) MillSettings::get('plan_days'))->toDateString()],
            'item_id' => ['required', 'uuid', Rule::exists('mill_goods', 'item_id')->where('business_id', CurrentBusiness::id())],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ] + $this->weightRules('');
    }

    public function after(): array
    {
        return [function (Validator $v) {
            ! $v->errors()->hasAny(['maunds', 'kilos']) && $this->noWeight('') && $v->errors()->add('kilos', __('mill_runs.errors.weight'));
        }];
    }

    /** @return array<string, mixed> */
    public function details(int $maund): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'kind' => $v['kind'], 'day' => $v['day'], 'item_id' => $v['item_id'], 'qty' => $this->weight('', $maund), 'note' => $v['note'] ?? null];
    }

    public function attributes(): array
    {
        return array_filter((array) __('mill_runs.fields'), is_string(...));
    }
}
