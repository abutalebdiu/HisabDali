<?php

namespace App\Modules\Ledger\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Account;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\Ledger\Support\LedgerSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * Validation for the owner's manual journal entry (M13.11 stand-in).
 * Amounts are typed in taka (Bangla or English digits) and turned into
 * paisa only here; empty lines are skipped; every account must be a
 * pickable account of the open business that needs no party; total debit
 * must equal total credit. Posting checks it all again.
 */
class ManualJournalRequest extends FormRequest
{
    /** @var array<string, Account> pickable accounts of the open business, by id */
    private array $accounts = [];

    public function authorize(): bool
    {
        // Permission on the route; owner and switch in the controller.
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.debit', 'lines.*.credit'];
    }

    protected function textFields(): array
    {
        return ['memo', 'lines.*.note'];
    }

    public function rules(): array
    {
        $max = (int) LedgerSettings::get('manual_lines_max');

        return [
            'token' => ['required', 'uuid'],
            'entry_date' => ['required', ...FieldRules::businessDate()],
            'memo' => ['required', 'min:3', ...FieldRules::shortText(250)],
            'lines' => ['required', 'array', 'max:'.$max],
            'lines.*.account_id' => ['nullable', 'uuid'],
            'lines.*.debit' => ['nullable', ...FieldRules::moneyOrZero()],
            'lines.*.credit' => ['nullable', ...FieldRules::moneyOrZero()],
            'lines.*.note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->accounts = Account::query()->pickable()->get()->keyBy('id')->all();
            $used = 0;
            $debit = 0;
            $credit = 0;

            foreach ((array) $this->input('lines', []) as $i => $line) {
                $account = (string) ($line['account_id'] ?? '');
                $d = $this->paisa($line['debit'] ?? null);
                $c = $this->paisa($line['credit'] ?? null);

                if ($account === '' && $d === 0 && $c === 0) {
                    continue; // empty line
                }

                if ($account === '') {
                    $validator->errors()->add("lines.$i.account_id", __('ledger.manual.no_account'));

                    continue;
                }

                if (! isset($this->accounts[$account])) {
                    $validator->errors()->add("lines.$i.account_id", __('validation.exists', ['attribute' => __('ledger.manual.account')]));

                    continue;
                }

                if ($this->accounts[$account]->requires_party) {
                    $validator->errors()->add("lines.$i.account_id", __('ledger.manual.party_needed', ['account' => $this->accounts[$account]->label()]));

                    continue;
                }

                // Batch 31 (M51.02): money from abroad has its own page, with the papers it needs.
                if ($this->accounts[$account]->code === ClubGift::FOREIGN_ACCOUNT) {
                    $validator->errors()->add("lines.$i.account_id", __('club_foreign.errors.by_hand'));

                    continue;
                }

                if ($d > 0 && $c > 0) {
                    $validator->errors()->add("lines.$i.debit", __('ledger.manual.both_sides'));

                    continue;
                }

                if ($d === 0 && $c === 0) {
                    $validator->errors()->add("lines.$i.debit", __('ledger.manual.no_amount'));

                    continue;
                }

                $used++;
                $debit += $d;
                $credit += $c;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($used < 2) {
                $validator->errors()->add('lines', __('ledger.manual.too_few'));
            } elseif ($debit !== $credit) {
                $validator->errors()->add('lines', __('ledger.manual.not_balanced', ['debit' => Money::show($debit), 'credit' => Money::show($credit)]));
            }
        }];
    }

    /**
     * The filled lines in the shape Posting::post takes: a list, so one
     * account may appear twice.
     *
     * @return list<array{account: string, debit?: int, credit?: int, description: ?string}>
     */
    public function postingLines(): array
    {
        $lines = [];

        foreach ((array) $this->validated('lines', []) as $line) {
            $account = (string) ($line['account_id'] ?? '');
            $d = $this->paisa($line['debit'] ?? null);
            $c = $this->paisa($line['credit'] ?? null);

            if ($account === '' || ($d === 0 && $c === 0)) {
                continue;
            }

            $note = trim((string) ($line['note'] ?? ''));
            $lines[] = ['account' => $account, ...($d > 0 ? ['debit' => $d] : ['credit' => $c]), 'description' => $note !== '' ? $note : null];
        }

        return $lines;
    }

    private function paisa(mixed $value): int
    {
        // The rules already passed "numeric|decimal:0,2|min:0"; tidy "+5", ".5" and "5." for Money.
        $value = rtrim(ltrim(trim((string) $value), '+'), '.');

        if ($value === '') {
            return 0;
        }

        return Money::toPaisa(str_starts_with($value, '.') ? '0'.$value : $value);
    }

    public function attributes(): array
    {
        return [
            'entry_date' => __('ledger.manual.entry_date'),
            'memo' => __('ledger.manual.memo'),
            'lines' => __('ledger.fields.lines'),
            'lines.*.account_id' => __('ledger.manual.account'),
            'lines.*.debit' => __('ledger.manual.debit'),
            'lines.*.credit' => __('ledger.manual.credit'),
            'lines.*.note' => __('ledger.manual.note'),
        ];
    }
}
