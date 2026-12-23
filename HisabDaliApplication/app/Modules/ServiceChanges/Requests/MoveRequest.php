<?php

namespace App\Modules\ServiceChanges\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;

/** M81.08 The time a buyer picks from the list of free ones, "2026-12-29|14-16"; whether it is still free is asked under the lock. Added by hand (batch 23). */
class MoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['time' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}\|\d{2}-\d{2}$/', fn (string $attribute, mixed $value, callable $fail) => is_string($value) && (! Slots::isSlot(substr($value, 11)) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) ? $fail(__('service_changes.errors.taken')) : null]];
    }

    /** @return array{0: string, 1: string} day and slot */
    public function time(): array
    {
        return explode('|', (string) $this->validated('time'));
    }

    protected function getRedirectUrl(): string
    {
        return route('services.booking', (string) $this->route('number'));
    }

    public function attributes(): array
    {
        return ['time' => __('service_changes.fields.time')];
    }
}
