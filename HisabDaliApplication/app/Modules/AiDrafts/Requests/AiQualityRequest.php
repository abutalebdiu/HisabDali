<?php

namespace App\Modules\AiDrafts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\DraftKinds;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** Filters of the quality page and its CSV (M36.08, FR-M36.08-04): a period of at most quality.max_period_days. */
class AiQualityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['prompt_version'];
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'kind' => ['nullable', ...FieldRules::oneOf(DraftKinds::all())],
            'mode' => ['nullable', ...FieldRules::oneOf(AiDraft::MODES)],
            'prompt_version' => ['nullable', ...FieldRules::shortText(60)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            [$from, $to] = $this->period();
            if ($from->diffInDays($to) + 1 > (int) AiDraftSettings::get('quality.max_period_days')) {
                $v->errors()->add('from', __('ai_quality.messages.period_too_long', ['days' => (int) AiDraftSettings::get('quality.max_period_days')]));
            }
        }];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the period, the last window_days by default */
    public function period(): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $to = $this->filled('to') ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('to')), $today, false) : $today;
        $from = $this->filled('from') ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('from')), null, false) : null;
        $from ??= $to->subDays((int) AiDraftSettings::get('quality.window_days') - 1);

        return [$from ?: $today, $to ?: $today];
    }

    public function filters(): array
    {
        return array_filter([
            'kind' => $this->input('kind'),
            'mode' => $this->input('mode'),
            'prompt_version' => $this->input('prompt_version'),
        ]);
    }
}
