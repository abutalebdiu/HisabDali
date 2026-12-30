<?php

namespace App\Modules\FishProfit\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FishProfit\Support\Counted;

/** M85.06 The ticks of a cycle; one that is not sent is off. Added by hand (batch 48). */
class CountedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_fill_keys(Counted::LINES, ['nullable', 'boolean']);
    }

    /** @return array<string, bool> */
    public function lines(): array
    {
        return array_map(fn (string $line) => $this->boolean($line), array_combine(Counted::LINES, Counted::LINES));
    }
}
