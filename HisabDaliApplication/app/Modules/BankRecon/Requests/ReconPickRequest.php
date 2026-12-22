<?php

namespace App\Modules\BankRecon\Requests;

use App\Http\Requests\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * M13.16 What the person ticked: proposals ("line,line|entry,entry"), or
 * statement lines and entries picked by hand. Whether they are free, theirs
 * and equal is looked at by Recons under the lock. Added by hand (batch 15).
 */
class ReconPickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $uuids = ['array', 'max:200'];

        return [
            'pairs' => ['nullable', 'array', 'max:3000'],
            'pairs.*' => ['string', 'max:800'],
            'line_ids' => ['nullable', ...$uuids],
            'line_ids.*' => ['uuid'],
            'entry_ids' => ['nullable', ...$uuids],
            'entry_ids.*' => ['uuid'],
            'category_id' => ['nullable', 'array'],
            'category_id.*' => ['nullable', 'uuid'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ($this->pairs() as $pair) {
                if ($pair['bank'] === [] || $pair['books'] === [] || array_filter([...$pair['bank'], ...$pair['books']], fn ($id) => ! Str::isUuid($id)) !== []) {
                    $validator->errors()->add('pairs', __('bank_recons.errors.pick_both'));

                    return;
                }
            }
        }];
    }

    /** @return list<array{bank: list<string>, books: list<string>}> */
    public function pairs(): array
    {
        return array_values(array_map(function ($pair) {
            [$bank, $books] = array_pad(explode('|', (string) $pair, 2), 2, '');

            return ['bank' => array_values(array_filter(explode(',', $bank))), 'books' => array_values(array_filter(explode(',', $books)))];
        }, array_filter((array) $this->input('pairs', []), 'is_string')));
    }

    /** @return list<string> */
    public function ids(string $field): array
    {
        return array_values((array) $this->validated($field, []));
    }
}
