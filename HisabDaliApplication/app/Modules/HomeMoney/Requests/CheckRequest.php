<?php

namespace App\Modules\HomeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeMoney\Support\Entries;
use App\Modules\HomeMoney\Support\HomeMoneySettings;
use App\Modules\HomeMoney\Support\Tiles;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M52.05 What is really in an account; with "write" also what the book said when the person looked, and the heading of the difference. Added by hand (batch 32). */
class CheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['actual', 'seen'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'actual' => ['required', ...FieldRules::moneyOrZero()],
            'write' => ['nullable', 'boolean'],
            'seen' => ['nullable', 'required_if:write,1', 'integer'],
            'heading' => ['nullable', 'uuid', Rule::in(Tiles::headings(CurrentBusiness::get(), $this->actual() < (int) $this->input('seen') ? Entries::EXPENSE : Entries::INCOME)->keys()->all())],
            'words' => ['nullable', ...FieldRules::longText((int) HomeMoneySettings::get('words_max'))],
        ];
    }

    public function actual(): int
    {
        // Asked before the rules have looked at it: anything they will refuse counts as nothing.
        return preg_match('/^\d{1,12}(\.\d+)?$/', is_scalar($this->input('actual')) ? (string) $this->input('actual') : '') === 1 ? Money::toPaisa(number_format((float) $this->input('actual'), 2, '.', '')) : 0;
    }

    public function attributes(): array
    {
        return ['actual' => __('home_accounts.check.actual'), 'heading' => __('home_money.fields.heading'), 'words' => __('home_money.fields.words')];
    }
}
