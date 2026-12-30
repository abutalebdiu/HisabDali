<?php

namespace App\Modules\GarageJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageJobs\Models\GarageJobConsent;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Models\GarageJobProblem;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M84.02 One small form of the page of a job card: a step, a line, a problem, the yes, handing back, a reason. Each controller reads only its own fields. Added by hand (batch 47). */
class GarageJobStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'price', 'agreed', 'fee'];
    }

    protected function textFields(): array
    {
        return ['name', 'unit', 'words', 'found', 'reason', 'said_by', 'yes_words', 'why', 'wait_words', 'taken_by'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.Settings::get('price_max_taka')];

        return [
            'step' => ['nullable', 'string', 'max:14'], 'on' => ['nullable', 'boolean'], 'start' => ['nullable', 'boolean'],
            'kind' => ['nullable', ...FieldRules::oneOf(GarageJobLine::KINDS)], 'name' => ['nullable', ...FieldRules::shortText(120)], 'work_id' => ['nullable', 'uuid'], 'item_id' => ['nullable', 'uuid'], 'problem_id' => ['nullable', 'uuid'],
            'qty' => ['nullable', ...FieldRules::quantity()], 'unit' => ['nullable', ...FieldRules::shortText(20)], 'price' => $money, 'fee' => $money, 'agreed' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.(10 * (int) Settings::get('price_max_taka'))],
            'words' => ['nullable', ...FieldRules::shortText(300)], 'found' => ['nullable', 'string', 'max:500'], 'state' => ['nullable', ...FieldRules::oneOf(GarageJobProblem::STATES)], 'reason' => ['nullable', ...FieldRules::shortText(200)],
            'how' => ['nullable', ...FieldRules::oneOf(GarageJobConsent::HOW)], 'said_by' => ['nullable', ...FieldRules::shortText(60)], 'said_on' => ['nullable', 'date_format:Y-m-d'], 'yes_words' => ['nullable', ...FieldRules::shortText(200)],
            'why' => ['nullable', ...FieldRules::shortText(200)], 'wait_words' => ['nullable', ...FieldRules::shortText(200)], 'given_on' => ['nullable', 'date_format:Y-m-d'], 'taken_by' => ['nullable', ...FieldRules::shortText(60)],
        ];
    }

    /** Null = left empty. */
    public function paisa(string $field): ?int
    {
        $v = $this->validated($field);

        return filled($v) ? Money::toPaisa((string) $v) : null;
    }

    public function attributes(): array
    {
        return (array) __('garage_jobs.fields');
    }
}
