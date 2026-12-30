<?php

namespace App\Modules\Labour\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * M07.03 An advance given to a worker, or money of it that came back (SRS R1
 * Part 4a M07.03 section 2). How much is out and what is owed is looked at
 * inside the save (WageMoney), with the worker held. Added by hand (batch 50).
 */
class WageAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['notes'];
    }

    public function rules(): array
    {
        return [
            'party_id' => ['required', 'uuid', Rule::in(Worker::query()->pluck('party_id')->map(strval(...))->all())],
            'day' => ['required', ...FieldRules::businessDate()],
            'amount' => ['required', ...FieldRules::money()],
            'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(WageBook::paymentAccounts())))],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'key' => ['nullable', 'uuid'],
            // The two things that are said first, and read (WageMoney::seen).
            'owed_seen' => ['nullable', 'string', 'max:60'],
            'large_seen' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function attributes(): array
    {
        return __('wage_advances.fields');
    }

    public function worker(): Worker
    {
        return Worker::query()->where('party_id', $this->validated('party_id'))->with('party')->firstOrFail();
    }

    /** @return array{amount: int, account_id: string, day: string, key: string, note: ?string, owed_seen: ?string, large_seen: ?string} */
    public function money(): array
    {
        $data = $this->validated();

        return ['amount' => Money::toPaisa(number_format((float) $data['amount'], 2, '.', '')), 'account_id' => $data['account_id'], 'day' => $data['day'], 'key' => $data['key'] ?? (string) Str::uuid(), 'note' => $data['notes'] ?? null,
            'owed_seen' => $data['owed_seen'] ?? null, 'large_seen' => $data['large_seen'] ?? null];
    }
}
