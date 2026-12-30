<?php

namespace App\Modules\PettyCash\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Documents\Requests\TakesRecordPhotos;
use App\Modules\Documents\Support\RecordPhotos;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation for a M13.17 settlement (SS) of one advance, SRS §7.6
 * "Settlement". The advance comes from the URL (advance_id of the SRS).
 * Added by hand. Rows without an amount are ignored; returned at most
 * (open − costs) (edge case "Over-return": validation.max with that
 * amount); extra only when costs pass what is open; "পুরো হিসাব মিলেছে"
 * (full) needs everything open accounted for (BR-M13.17-02). The voucher
 * type checks all of it again inside the transaction. Batch 50: a receipt
 * for a cost, or photos for the whole.
 */
class StaffSettlementRequest extends FormRequest
{
    use TakesRecordPhotos;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.amount', 'returned_amount', 'extra_paid'];
    }

    protected function textFields(): array
    {
        return ['lines.*.note', 'note'];
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        $max = (int) PettySettings::get('settlement_lines_max');
        $note = (int) PettySettings::get('note_max');

        return [
            'lines' => ['nullable', 'array', "max:{$max}"],
            'lines.*.account_id' => ['nullable', 'uuid', 'required_with:lines.*.amount',
                Rule::exists('accounts', 'id')->where('business_id', $business)->where('status', 'active')->where('is_hidden', false)
                    ->where('account_type', 'expense')->where('is_category', true)->whereNotIn('code', IncomeExpenseSettings::codes('not_offered.expense'))],
            'lines.*.amount' => ['nullable', 'required_with:lines.*.account_id', ...FieldRules::money()],
            'lines.*.note' => ['nullable', ...FieldRules::shortText($note)],
            'lines.*.receipt' => ['nullable', ...$this->recordPhotoFile(RecordPhotos::VOUCHER)],
            ...$this->recordPhotoRules(RecordPhotos::VOUCHER),
            'returned_amount' => ['nullable', ...FieldRules::moneyOrZero()],
            'extra_paid' => ['nullable', ...FieldRules::moneyOrZero()],
            'return_account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)
                ->where('status', 'active')->where('is_payment_account', true)->where('is_hidden', false)],
            'settled_on' => ['required', ...FieldRules::businessDate()],
            'full' => ['nullable', 'boolean'],
            'note' => ['nullable', ...FieldRules::shortText($note)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            // Batch 50: a receipt of a cost nobody wrote down would be lost without a word.
            foreach ($this->receiptRows() as $i => $file) {
                in_array($i, $this->costRows(), true) || $v->errors()->has('lines.'.$i.'.*') || $v->errors()->add('lines.'.$i.'.receipt', __('record_photos.errors.line_amount'));
            }

            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $advance = $this->route('advance');
            $open = $advance ? StaffCash::advanceOpen($advance) : 0;
            $costs = $this->costsPaisa();
            $returned = $this->paisa('returned_amount');
            $extra = $this->paisa('extra_paid');

            if ($costs === 0 && $returned === 0) {
                $v->errors()->add('lines', __('petty_cash.errors.nothing_to_settle'));
            }

            if ($returned > max(0, $open - $costs)) {
                $v->errors()->add('returned_amount', __('validation.max.numeric', ['attribute' => __('petty_cash.settle.returned_amount'), 'max' => Money::show(max(0, $open - $costs))]));
            }

            if ($extra > 0 && $extra !== max(0, $costs - $open)) {
                $v->errors()->add('extra_paid', __('petty_cash.errors.extra_exact', ['amount' => Money::show(max(0, $costs - $open))]));
            } elseif ($extra === 0 && $costs > $open) {
                $v->errors()->add('extra_paid', __('petty_cash.errors.extra_exact', ['amount' => Money::show($costs - $open)]));
            }

            if (($returned > 0 || $extra > 0) && ! $this->filled('return_account_id')) {
                $v->errors()->add('return_account_id', __('validation.required', ['attribute' => __('petty_cash.settle.return_account_id')]));
            }

            if ($this->boolean('full') && $costs + $returned - $extra !== $open) {
                $v->errors()->add('returned_amount', __('petty_cash.errors.not_full', ['amount' => Money::show($open), 'given' => Money::show(max(0, $costs + $returned - $extra))]));
            }

            if ($advance && $this->input('settled_on') < $advance->voucher_date->toDateString()) {
                $v->errors()->add('settled_on', __('petty_cash.errors.before_advance', ['date' => Display::date($advance->voucher_date)]));
            }
        });
    }

    public function messages(): array
    {
        return $this->recordPhotoMessages(RecordPhotos::VOUCHER) + $this->recordPhotoMessages(RecordPhotos::VOUCHER, 'lines.*.receipt');
    }

    /** The receipt of each cost and the photos of the whole, for RecordPhotos::during(). @return list<array{file: UploadedFile, line?: int, row?: int}> */
    public function receipts(): array
    {
        $out = $this->photos();
        $rows = $this->costRows();

        foreach ($this->receiptRows() as $i => $file) {
            $out[] = ['file' => $file, 'line' => (int) array_search($i, $rows, true), 'row' => $i];
        }

        return $out;
    }

    /** @return array<int|string, UploadedFile> by the number of the row in the form */
    private function receiptRows(): array
    {
        return array_filter(array_map(fn ($line) => is_array($line) ? ($line['receipt'] ?? null) : null, (array) $this->file('lines', [])), fn ($f) => $f instanceof UploadedFile);
    }

    /** The rows of the form that are a cost, in the order serviceData() gives them. @return list<int|string> */
    private function costRows(): array
    {
        return array_keys(array_filter((array) $this->input('lines', []), fn ($line) => is_array($line) && ($line['amount'] ?? null) !== null && ($line['amount'] ?? '') !== '' && ! empty($line['account_id'])));
    }

    public function attributes(): array
    {
        return [
            'lines' => __('petty_cash.settle.lines'),
            'lines.*.account_id' => __('petty_cash.settle.account_id'),
            'lines.*.amount' => __('petty_cash.settle.amount'),
            'lines.*.note' => __('petty_cash.settle.line_note'),
            'lines.*.receipt' => __('record_photos.field.line'),
            'returned_amount' => __('petty_cash.settle.returned_amount'),
            'extra_paid' => __('petty_cash.settle.extra_paid'),
            'return_account_id' => __('petty_cash.settle.return_account_id'),
            'settled_on' => __('petty_cash.settle.settled_on'),
            'full' => __('petty_cash.settle.full'),
            'note' => __('petty_cash.settle.note'),
        ];
    }

    /** The data StaffCash::settle takes, in paisa. */
    public function serviceData(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach ((array) ($v['lines'] ?? []) as $line) {
            if (($line['amount'] ?? null) !== null && ($line['amount'] ?? '') !== '' && ! empty($line['account_id'])) {
                $lines[] = ['account_id' => (string) $line['account_id'], 'amount_paisa' => Num::parse((string) $line['amount'], 2), 'note' => $line['note'] ?? null];
            }
        }

        return [
            'lines' => $lines,
            'returned_paisa' => $this->paisa('returned_amount'),
            'extra_paisa' => $this->paisa('extra_paid'),
            'return_account_id' => $v['return_account_id'] ?? null,
            'settled_on' => (string) $v['settled_on'],
            'full' => $this->boolean('full'),
            'note' => $v['note'] ?? null,
        ];
    }

    private function costsPaisa(): int
    {
        $sum = 0;

        foreach ((array) $this->input('lines', []) as $line) {
            $amount = is_array($line) ? ($line['amount'] ?? null) : null;
            if ($amount !== null && $amount !== '' && ! empty($line['account_id'])) {
                $sum += Num::parse((string) $amount, 2);
            }
        }

        return $sum;
    }

    private function paisa(string $field): int
    {
        $value = $this->input($field);

        return $value === null || $value === '' ? 0 : Num::parse((string) $value, 2);
    }
}
