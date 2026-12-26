<?php

namespace App\Modules\DairyCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CarePlans\Requests\CostFields;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCosts\Support\DairyCostSettings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M58.04 "Today's feed": what, how much, for whom, where from. Added by hand (batch 35). */
class FeedRequest extends FormRequest
{
    use CostFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'cost', 'shares.*'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('done_on')) && $this->merge(['done_on' => trim((string) BanglaInput::digits($this->input('done_on')))]);
    }

    public function rules(): array
    {
        $most = (int) LivestockSettings::get('group_max');

        return [
            'form_key' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate(), 'after_or_equal:'.CarbonImmutable::parse(DairyCostSettings::today())->subDays((int) DairyCostSettings::get('back_days'))->toDateString()],
            'name' => ['required', ...FieldRules::shortText(100)],
            'who' => ['required', ...FieldRules::oneOf(DairyFeeding::WHO)],
            'units' => ['nullable', 'array', 'required_if:who,chosen', 'max:'.$most],
            'units.*' => ['uuid'],
            'shares' => ['nullable', 'array', 'max:'.(3 * $most)],
            'shares.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:'.(int) DairyCostSettings::get('share_max')],
        ] + $this->costRules(true);
    }

    /** @return array<string, mixed> as Feedings::write() takes it */
    public function details(): array
    {
        $v = $this->costData($this->validated());
        $shares = array_map(fn ($s) => (int) round(((float) $s) * 1000), array_filter((array) ($v['shares'] ?? []), fn ($s) => filled($s)));
        $v['shares'] = $v['who'] === 'chosen' ? array_intersect_key($shares, array_flip((array) ($v['units'] ?? []))) : $shares;

        return $v;
    }

    public function attributes(): array
    {
        return $this->costWords() + ['name' => __('dairy_costs.feed.name'), 'who' => __('dairy_costs.feed.who'), 'units' => __('dairy_costs.feed.chosen'), 'shares.*' => __('dairy_costs.feed.share')];
    }
}
