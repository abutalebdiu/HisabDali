<?php

namespace App\Modules\SafeDeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealTrouble;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M80.18 The small forms on the page of a deal; which one it is says the name of the route. Whose turn it is, SafeDeals and SafeDealTroubles ask. Added by hand (batch 48). */
class SafeDealFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code', 'back'];
    }

    protected function textFields(): array
    {
        return ['words', 'way_words', 'courier_name', 'courier_no'];
    }

    private function form(): string
    {
        return last(explode('.', (string) $this->route()?->getName()));
    }

    public function rules(): array
    {
        $words = ['required', ...FieldRules::longText(1000), 'min:5'];
        $photos = [
            'photos' => ['nullable', 'array', 'max:'.(int) SafeDealSettings::get('photos')],
            'photos.*' => ['file', 'mimes:'.implode(',', (array) ChatSettings::get('photo_mimes')), 'max:'.(int) ChatSettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'],
        ];

        return match ($this->form()) {
            'store' => ['form_key' => ['required', 'uuid'], 'words' => ['nullable', ...FieldRules::longText(500)], 'read' => ['accepted']],
            'agree' => ['way' => ['required', ...FieldRules::oneOf(SafeDeal::WAYS)], 'way_words' => ['required', ...FieldRules::longText(500), 'min:5'], 'read' => ['accepted']],
            'pay' => ['gateway' => ['required', ...FieldRules::shortText(20)]],
            'hand' => ['code' => ['required', 'string', 'regex:/^\d{4}$/']],
            'send' => ['courier_name' => ['required', ...FieldRules::shortText(120), 'min:2'], 'courier_no' => ['required', ...FieldRules::shortText(80), 'min:3']] + $photos,
            'trouble' => ['reason' => ['required', ...FieldRules::oneOf(array_unique([...SafeDealTrouble::BUYER_REASONS, ...SafeDealTrouble::SELLER_REASONS]))], 'words' => $words] + $photos,
            'answer' => ['words' => $words] + $photos,
            'appeal', 'look' => ['words' => $words],
            'offer', 'take' => ['back' => ['required', ...FieldRules::moneyOrZero()], 'goods' => ['nullable', 'boolean']],
            'decide' => ['back' => ['required', ...FieldRules::moneyOrZero()], 'goods' => ['nullable', 'boolean'], 'words' => $words],
            default => [],
        };
    }

    public function words(string $key = 'words'): string
    {
        return trim((string) $this->validated($key));
    }

    public function back(): int
    {
        return Money::toPaisa((string) $this->validated('back'));
    }

    public function goods(): bool
    {
        return (bool) $this->validated('goods');
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($f) => $f instanceof UploadedFile));
    }

    public function messages(): array
    {
        return ['read.accepted' => __('safe_deals.errors.read'), 'code.regex' => __('safe_deals.errors.code_wrong')];
    }

    public function attributes(): array
    {
        return (array) __('safe_deals.fields') + ['photos.*' => __('safe_deals.fields.photos')];
    }
}
