<?php

namespace App\Modules\Trips\Requests;

/** M39.04 One load of a trip, new or changed. Added by hand (batch 24). */
class LoadRequest extends TripForm
{
    protected function numericFields(): array
    {
        return self::loadNumbers();
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return self::loadTexts();
    }

    public function rules(): array
    {
        return self::loadRules() + ['key' => [$this->isMethod('PUT') ? 'nullable' : 'required', 'uuid']];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return self::loadValues($this->validated());
    }
}
