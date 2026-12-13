<?php

namespace App\Modules\Labour\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Requests\Concerns\FarmLinkRules;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Labour\Support\WageBook;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M07.02 Attendance sheet (PG-A26): the header for every row (date, crop
 * cycle or farm work, plot, work, the account for "paid now") and one row
 * per active worker marked পুরো দিন, অর্ধেক দিন, চুক্তিতে or আসেনি
 * (SRS R1 Part 3b M07.02 section 2). Absent rows are not saved.
 *
 * Rows are posted as rows[i][party_id], rows[i][mark], rows[i][headcount],
 * rows[i][rate], rows[i][amount], rows[i][paid_now]. A day row's wage is
 * worked out on the server, so an amount sent for it is ignored
 * (FR-M07.02-04). Every row must pass or nothing is saved (FR-M07.02-16).
 */
class AttendanceSheetRequest extends FormRequest
{
    use FarmLinkRules;

    public const MARKS = ['absent', 'full', 'half', 'contract'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.headcount', 'rows.*.rate', 'rows.*.amount'];
    }

    protected function textFields(): array
    {
        return ['work'];
    }

    public function rules(): array
    {
        $workers = Worker::query()->active()->pluck('party_id')->map(fn ($id) => (string) $id)->all();
        $maxRate = LabourSettings::get('max_daily_rate');

        return [
            'worked_on' => ['required', ...FieldRules::businessDate()],
            ...$this->farmLinkRules(),
            'work' => ['nullable', ...FieldRules::shortText(80)],
            'paid_account_id' => ['nullable', 'uuid', Rule::in(array_map('strval', array_keys(WageBook::paymentAccounts())))],
            'confirm' => ['nullable', 'boolean'],
            'rows' => ['required', 'array', 'max:'.LabourSettings::get('sheet_max_rows')],
            // Online, the worker and the role must be active (M07.02 field party_id).
            'rows.*.party_id' => ['required', 'uuid', 'distinct', Rule::in($workers)],
            'rows.*.mark' => ['required', ...FieldRules::oneOf(self::MARKS)],
            'rows.*.headcount' => ['nullable', ...FieldRules::count(1, (int) LabourSettings::get('max_headcount'))],
            'rows.*.rate' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.$maxRate],
            'rows.*.amount' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.LabourSettings::get('max_contract_amount')],
            'rows.*.paid_now' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            ...__('attendance.fields'),
            'rows.*.party_id' => __('attendance.fields.party_id'),
            'rows.*.mark' => __('attendance.fields.mark'),
            'rows.*.headcount' => __('attendance.fields.headcount'),
            'rows.*.rate' => __('attendance.fields.rate'),
            'rows.*.amount' => __('attendance.fields.amount'),
        ];
    }

    public function messages(): array
    {
        return [
            'rows.*.party_id.in' => __('attendance.worker_not_active'),
            'rows.*.rate.max' => __('workers.rate_over', ['max' => \App\Support\Display::money(LabourSettings::get('max_daily_rate'))]),
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkFarmLinks($validator),
            function (Validator $validator) {
                $present = 0;
                $paidNow = false;

                foreach ((array) $this->input('rows', []) as $i => $row) {
                    $mark = $row['mark'] ?? 'absent';
                    if ($mark === 'absent') {
                        continue;
                    }
                    $present++;

                    if ($mark === 'contract') {
                        // A contract row needs its agreed amount (M07.02 edge case "Contract row without an amount").
                        if (! isset($row['amount']) || $row['amount'] === '' || (float) $row['amount'] <= 0) {
                            $validator->errors()->add("rows.{$i}.amount", __('attendance.contract_amount_needed'));
                        }
                    } elseif (! isset($row['rate']) || $row['rate'] === '') {
                        $validator->errors()->add("rows.{$i}.rate", __('attendance.rate_needed'));
                    }

                    $paidNow = $paidNow || ! empty($row['paid_now']);
                }

                if ($present === 0) {
                    $validator->errors()->add('rows', __('attendance.none_present'));
                }

                if ($paidNow) {
                    if (! Access::allows('agri.labor.wage.pay')) {
                        $validator->errors()->add('paid_account_id', __('attendance.pay_not_allowed'));
                    } elseif (! $this->filled('paid_account_id')) {
                        $validator->errors()->add('paid_account_id', __('attendance.account_needed'));
                    }
                }

                // MSG-M07.02-16: count the rows in red.
                $bad = collect(array_keys($validator->errors()->messages()))
                    ->map(fn ($key) => preg_match('/^rows\.(\d+)\./', $key, $m) ? $m[1] : null)->filter()->unique()->count();
                if ($bad > 0) {
                    $validator->errors()->add('rows', __('attendance.row_errors', ['count' => \App\Support\Display::number($bad)]));
                }
            },
        ];
    }

    /** The present rows only, keyed as posted. @return array<int|string, array<string, mixed>> */
    public function presentRows(): array
    {
        return array_filter((array) $this->validated('rows', []), fn ($row) => ($row['mark'] ?? 'absent') !== 'absent');
    }
}
