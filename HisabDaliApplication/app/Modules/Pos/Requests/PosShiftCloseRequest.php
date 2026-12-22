<?php

namespace App\Modules\Pos\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Support\PosSettings;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * Validation for closing a shift (M14.05). Written by hand (batch 10): the
 * cash counted, typed or added up from the notes (notes.{value} = count,
 * the M13.02 note list and limits; when both are given they must agree);
 * the expected figure the page showed; the reason of a difference (whether
 * it is needed is decided in PosShifts::close); money handed over to
 * another account, only for people who may make transfers. Bangla digits
 * are fine everywhere.
 */
class PosShiftCloseRequest extends FormRequest
{
    public const TRANSFER_KEY = 'core.ledger.transfer.create';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['counted_cash', 'expected_seen_paisa', 'notes.*', 'handover_amount'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'counted_cash' => ['nullable', ...FieldRules::moneyOrZero()],
            'expected_seen_paisa' => ['required', 'integer'],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'integer', 'min:0', 'max:'.(int) CashbookSettings::get('denomination_count_max')],
            'reason' => ['nullable', ...FieldRules::shortText(PosSettings::range('shift.reason')[1])],
            'handover_account_id' => ['nullable', 'uuid'],
            'handover_amount' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $known = array_map('strval', CashbookSettings::denominations());
            foreach (array_keys((array) $this->input('notes', [])) as $note) {
                if (! in_array((string) $note, $known, true)) {
                    $v->errors()->add('notes', __('cash_counts.errors.bad_note'));

                    return;
                }
            }

            $typed = trim((string) $this->input('counted_cash', ''));

            if ($typed === '' && $this->breakdown() === []) {
                $v->errors()->add('counted_cash', __('validation.required', ['attribute' => __('pos_shifts.fields.counted_cash')]));
            } elseif ($typed !== '' && $this->breakdown() !== [] && self::paisa($typed) !== $this->notesTotal()) {
                $v->errors()->add('counted_cash', __('cash_counts.errors.notes_mismatch', ['amount' => Money::show($this->notesTotal())]));
            }

            if ($this->handoverPaisa() > 0) {
                if (! Access::allows(self::TRANSFER_KEY)) {
                    $v->errors()->add('handover_amount', __('pos_shifts.errors.handover_not_allowed'));
                } elseif (! $this->filled('handover_account_id')) {
                    $v->errors()->add('handover_account_id', __('pos_shifts.errors.handover_account'));
                }
            }
        }];
    }

    /** The notes with a count above zero: [['note' => 1000, 'count' => 12], …]. */
    public function breakdown(): array
    {
        $rows = [];

        foreach ((array) $this->input('notes', []) as $note => $count) {
            if ((int) $count > 0) {
                $rows[] = ['note' => (int) $note, 'count' => (int) $count];
            }
        }

        return $rows;
    }

    /** Σ note × count, in paisa. */
    public function notesTotal(): int
    {
        return array_sum(array_map(fn (array $r) => $r['note'] * $r['count'] * 100, $this->breakdown()));
    }

    public function handoverPaisa(): int
    {
        $typed = trim((string) $this->input('handover_amount', ''));

        return $typed === '' ? 0 : self::paisa($typed);
    }

    /** The data PosShifts::close takes. */
    public function serviceData(): array
    {
        $typed = trim((string) $this->input('counted_cash', ''));

        return [
            'counted_paisa' => $typed === '' ? $this->notesTotal() : self::paisa($typed),
            'expected_seen_paisa' => (int) $this->validated('expected_seen_paisa'),
            'breakdown' => $this->breakdown(),
            'reason' => $this->validated('reason'),
            'handover_account_id' => $this->validated('handover_account_id'),
            'handover_paisa' => $this->handoverPaisa(),
        ];
    }

    private static function paisa(string $taka): int
    {
        return Money::toPaisa(number_format((float) $taka, 2, '.', ''));
    }

    public function attributes(): array
    {
        return [
            'counted_cash' => __('pos_shifts.fields.counted_cash'),
            'reason' => __('pos_shifts.fields.reason'),
            'notes.*' => __('pos_shifts.note_count'),
            'handover_account_id' => __('pos_shifts.fields.handover_account_id'),
            'handover_amount' => __('pos_shifts.fields.handover_amount'),
        ];
    }
}
