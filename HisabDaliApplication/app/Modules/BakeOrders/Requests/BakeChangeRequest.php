<?php

namespace App\Modules\BakeOrders\Requests;

use App\Http\Requests\FormRequest;

/** M67.03 Another day, hour, place or words for an order that is there. Added by hand (batch 40). */
class BakeChangeRequest extends FormRequest
{
    use Tidies;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['place', 'cake_words', 'packing'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge($this->days('needed_on', 'needed_at'));
    }

    public function rules(): array
    {
        return $this->eventRules();
    }

    public function messages(): array
    {
        return $this->eventMessages();
    }
}
