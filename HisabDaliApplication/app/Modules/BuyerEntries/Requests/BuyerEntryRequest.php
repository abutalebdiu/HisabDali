<?php

namespace App\Modules\BuyerEntries\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Support\BuyerEntries;

/** M17.06 "Write it now" on the buyer's order page: "book" is "<business id>:<kind>" out of the choices of this person. Added by hand (batch 13). */
class BuyerEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['book' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) {
            [$business, $kind] = $this->book();

            if (! in_array($kind, BuyerEntry::KINDS, true) || ! in_array($kind, BuyerEntries::choices($this->user())[$business]['kinds'] ?? [], true)) {
                $fail(__('buyer_entries.pick_place'));
            }
        }]];
    }

    /** @return array{0: string, 1: string} business id and kind */
    public function book(): array
    {
        $parts = explode(':', (string) $this->string('book'), 2);

        return [$parts[0], $parts[1] ?? ''];
    }

    public function messages(): array
    {
        return ['book.required' => __('buyer_entries.pick_place')];
    }
}
