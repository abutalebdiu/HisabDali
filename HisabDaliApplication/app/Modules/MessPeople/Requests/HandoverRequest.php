<?php

namespace App\Modules\MessPeople\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Support\MessSettings;
use App\Support\FieldRules;

/** M54.06 The mess goes over to somebody else: to whom, what was counted, and words. Added by hand (batch 33). */
class HandoverRequest extends FormRequest
{
    /** The owner of the mess, who may have no row as a member. */
    public const OWNER = 'owner';

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['counted.*'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        $most = (int) MessSettings::get('money_max') * 10;

        return ['to' => ['required', 'string', 'max:40'], 'counted' => ['nullable', 'array', 'max:60'], 'counted.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.$most],
            'seen' => ['nullable', 'array', 'max:60'], 'seen.*' => ['nullable', 'integer'], 'post' => ['nullable', 'boolean'], 'words' => ['nullable', ...FieldRules::shortText(500)], 'form_key' => ['required', 'uuid']];
    }

    /** @return array<string, array{seen: int, counted: ?int}> account id => what the page showed (paisa) and what was counted */
    public function count(): array
    {
        $out = [];

        foreach ((array) $this->validated('seen', []) as $id => $seen) {
            $counted = $this->validated('counted')[$id] ?? null;
            $out[(string) $id] = ['seen' => (int) $seen, 'counted' => blank($counted) ? null : Money::toPaisa((string) $counted)];
        }

        return $out;
    }

    public function attributes(): array
    {
        return (array) __('mess_people.fields') + ['counted.*' => __('mess_people.fields.counted')];
    }
}
