<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * A message to HisabDali (PG-P10, kept by App\Modules\SiteMessages since batch
 * 20) or to the seller of a sample vehicle (PG-P18, sent nowhere). For a seller, "kind" says whether it is a
 * message or a viewing request; a viewing needs a date and a time of day.
 */
class ContactRequest extends FormRequest
{
    public const KINDS = ['message', 'viewing'];

    public const SLOTS = ['morning', 'noon', 'afternoon', 'evening'];

    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'subject', 'message'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
            'kind' => ['nullable', ...FieldRules::oneOf(self::KINDS)],
            'subject' => ['nullable', 'required_without:kind', ...FieldRules::shortText(150)],
            'message' => ['required_unless:kind,viewing', 'nullable', ...FieldRules::longText(1000)],
            'date' => ['required_if:kind,viewing', 'nullable', 'date', 'after_or_equal:'.now('Asia/Dhaka')->toDateString(), 'before:'.now('Asia/Dhaka')->addDays(60)->toDateString()],
            'slot' => ['required_if:kind,viewing', 'nullable', ...FieldRules::oneOf(self::SLOTS)],
        ];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }
}
