<?php

namespace App\Modules\MfsEntries\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** M65.02 "দিনের মোট লিখুন": for each company how much cash in and out, and how many there were. rows[float id][in], [in_n], [out], [out_n]. Added by hand (batch 39). */
class MfsTotalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.in', 'rows.*.out', 'rows.*.in_n', 'rows.*.out_n'];
    }

    public function rules(): array
    {
        $count = ['nullable', ...FieldRules::count(1, (int) MfsSettings::get('count_max'))];

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'rows' => ['required', 'array', 'max:60'],
            'rows.*' => ['array'],
            'rows.*.in' => ['nullable', ...FieldRules::moneyOrZero()],
            'rows.*.out' => ['nullable', ...FieldRules::moneyOrZero()],
            'rows.*.in_n' => $count,
            'rows.*.out_n' => $count,
            'form_key' => ['required', 'uuid'],
            'sure' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->sums() as $sum) {
                $sum['n'] === null && $validator->errors()->add("rows.{$sum['float']}.{$sum['kind']}_n", __('mfs_entries.errors.count_needed'));
            }
            array_filter(array_column($this->sums(), 'float'), fn (string $id) => ! Str::isUuid($id)) === [] || $validator->errors()->add('rows', __('mfs_entries.errors.float'));
            $this->sums() === [] && $validator->errors()->add('rows', __('mfs_entries.errors.nothing'));
        }];
    }

    /** @return list<array{float: string, kind: string, paisa: int, n: ?int}> */
    public function sums(): array
    {
        $out = [];

        foreach ((array) $this->input('rows', []) as $float => $row) {
            foreach ([MfsEntry::IN, MfsEntry::OUT] as $kind) {
                $paisa = isset($row[$kind]) && $row[$kind] !== '' ? Money::toPaisa((string) $row[$kind]) : 0;

                if ($paisa > 0) {
                    $out[] = ['float' => (string) $float, 'kind' => $kind, 'paisa' => $paisa, 'n' => isset($row[$kind.'_n']) && $row[$kind.'_n'] !== '' ? (int) $row[$kind.'_n'] : null];
                }
            }
        }

        return $out;
    }

    public function attributes(): array
    {
        return ['day' => __('mfs_entries.fields.day'), 'rows' => __('mfs_entries.fields.amount'), 'rows.*.in' => __('mfs_entries.kinds.in'), 'rows.*.out' => __('mfs_entries.kinds.out'), 'rows.*.in_n' => __('mfs_entries.fields.n'), 'rows.*.out_n' => __('mfs_entries.fields.n')];
    }
}
