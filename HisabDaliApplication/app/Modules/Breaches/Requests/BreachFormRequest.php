<?php

namespace App\Modules\Breaches\Requests;

use App\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/**
 * M26.08 Base of the breach forms. Added by hand. Who may send a form is
 * checked on the route (permission middleware) and in the controller
 * (BreachAccess). Times are typed in Bangladesh time (datetime-local) and
 * kept in UTC.
 */
abstract class BreachFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['version', 'estimated_subjects', 'step_up_code'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    /** A typed Bangladesh time as an ISO 8601 UTC string, or null. */
    public function utc(string $field): ?string
    {
        $value = $this->input($field);

        return $value === null || $value === '' ? null : CarbonImmutable::parse((string) $value, 'Asia/Dhaka')->utc()->toIso8601String();
    }

    /** "now" in Bangladesh time for the before_or_equal rules. */
    protected function nowDhaka(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->addMinute()->format('Y-m-d H:i:s');
    }

    public function version(): int
    {
        return (int) $this->input('version');
    }
}
