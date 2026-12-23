<?php

namespace App\Modules\ServiceBooks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ServiceBooks\Support\BooksSettings;
use Illuminate\Validation\Rule;

/** M81.11 Whether bookings are written into the books by themselves, and the account for each way of paying. Added by hand (batch 23). */
class BooksSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $accounts = array_map('strval', array_keys(MoneyAccounts::options()));

        return ['auto' => ['nullable', 'boolean']] + collect(BooksSettings::METHODS)->mapWithKeys(fn (string $m) => ['account_'.$m => ['required', 'string', Rule::in($accounts)]])->all();
    }

    /** @return array{auto: bool, accounts: array<string, string>} */
    public function values(): array
    {
        return ['auto' => $this->boolean('auto'), 'accounts' => collect(BooksSettings::METHODS)->mapWithKeys(fn (string $m) => [$m => (string) $this->validated('account_'.$m)])->all()];
    }

    public function attributes(): array
    {
        return collect(BooksSettings::METHODS)->mapWithKeys(fn (string $m) => ['account_'.$m => __('service_books.settings.accounts.'.$m)])->all();
    }
}
