<?php

namespace App\Modules\PressJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M46.03 The advance agreed for one job; empty = the percent of the settings, 0 = none. Added by hand (batch 29). */
class AdvanceSumRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['advance'];
    }

    public function rules(): array
    {
        return ['advance' => ['nullable', ...FieldRules::moneyOrZero(), 'max:99999999.99']];
    }

    public function paisa(): ?int
    {
        return filled($this->validated('advance')) ? Money::toPaisa((string) $this->validated('advance')) : null;
    }

    public function attributes(): array
    {
        return ['advance' => __('press_jobs.advance.sum')];
    }
}
