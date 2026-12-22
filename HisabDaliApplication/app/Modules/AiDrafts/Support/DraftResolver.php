<?php

namespace App\Modules\AiDrafts\Support;

use App\Support\BanglaInput;
use Carbon\CarbonImmutable;

/**
 * FR-M36.02-08 to -14, BR-M36.02-04 to -10: turns the model's answer
 * (normalised by AiJson) into a draft the user can check. The server, not
 * the model, decides every value:
 *
 *  - numbers are read again from the words (SpokenNumbers); a value without
 *    words is taken only when it was said in the text, else the field asks
 *    (check: value_not_said);
 *  - the date comes from the date words (SpokenDates) and the lock date;
 *  - party, item, category, cycle and asset are matched against the
 *    business's own records (NameMatch) — never invented;
 *  - money accounts come from account words (cash, bKash, Nagad, bank);
 *  - a field the server could not settle is a question: choose (2–3
 *    records), missing (nothing found), new (a party name not on the list)
 *    or check (taken, but the user must look: a figure not said, a total
 *    that does not add up, a large amount).
 *
 * $paper (M36.03, batch 11: receipt, memo, challan, unsure): the text is what
 * stands on a photographed paper. Then nothing is guessed from the rest of
 * the text, because a paper is full of other numbers and names (the shop's
 * phone, "bKash accepted here", yesterday's dues); a field the model did not
 * name is a question.
 *
 * The result is the draft array kept in ai_drafts.draft:
 *   kind, values (what the form shows), fields (path => state, reason,
 *   words, candidates, choices), unhandled (words the model left), spoken_total.
 */
final class DraftResolver
{
    /** States that stop the confirm until the user answers. */
    public const BLOCKING = ['choose', 'missing'];

    /** States shown amber that the user must look at. */
    public const AMBER = ['check', 'new'];

    public const STATES = ['ok', 'matched', 'default', 'choose', 'missing', 'new', 'check'];

    private array $fields = [];

    private string $text;

    public function __construct(private readonly DraftRecords $records, private readonly CarbonImmutable $today, private readonly ?string $paper = null) {}

    /**
     * @param  array  $ai  AiJson::normalize() output with result "draft"
     * @param  string  $text  the user's words (original, normalised; used for reading only, never stored)
     */
    public function build(string $kind, array $ai, string $text): array
    {
        $this->fields = [];
        $this->text = (string) BanglaInput::text($text);

        $values = [
            'voucher_date' => null, 'party_id' => null, 'new_party_name' => null,
            'lines' => [], 'discount' => null, 'payment_state' => null, 'payments' => [],
            'operation_id' => null, 'asset_id' => null, 'notes' => null,
            'supplier_memo_no' => null, 'receipt_no' => null,
        ];

        $values['voucher_date'] = $this->date($ai['date'] ?? []);

        $lineKind = DraftKinds::lineKind($kind);
        $max = (int) ($this->paper !== null ? AiDraftSettings::get('photo.max_lines.'.$kind) : 0) ?: ((int) AiDraftSettings::get('max_lines.'.$kind) ?: 10);
        $aiLines = array_slice((array) ($ai['lines'] ?? []), 0, $max);
        if (count((array) ($ai['lines'] ?? [])) > $max) {
            $this->field('lines', 'check', 'too_many_lines');
        }

        if ($lineKind === 'item') {
            $values['lines'] = $this->itemLines($aiLines, $values['voucher_date']);
            $values['discount'] = $this->money($ai['discount'] ?? null, 'discount', optional: true);
        } elseif ($lineKind === 'category') {
            $values['lines'] = $this->categoryLines($kind, $aiLines, $ai);
            [$values['operation_id']] = $this->optionalRecord($ai['operation_words'] ?? null, $this->records->operations(), 'operation');
            [$values['asset_id']] = $this->optionalRecord($ai['asset_words'] ?? null, $this->records->assets(), 'asset');
            $values['receipt_no'] = $this->said($ai['meta']['receipt_no'] ?? null);
        }

        if ($kind === 'purchase') {
            $values['supplier_memo_no'] = $this->said($ai['meta']['supplier_memo_no'] ?? null);
        }

        [$values['payment_state'], $values['payments']] = $this->payments($kind, $ai, $values['lines']);
        [$values['party_id'], $values['new_party_name']] = $this->party($kind, $ai['party'] ?? [], $values['payment_state']);

        $spoken = $this->money($ai['total'] ?? null, 'total', optional: true, record: false);

        return [
            'kind' => $kind,
            'values' => $values,
            'fields' => $this->fields,
            'unhandled' => array_values((array) ($ai['unhandled_words'] ?? [])),
            'spoken_total' => $spoken,
        ];
    }

    // ---------------------------------------------------------------- date

    private function date(array $date): string
    {
        $r = SpokenDates::resolve($date['words'] ?? null, $this->paper === null ? $this->text : '', $this->today);
        $value = $r['date'] ?? $this->today->toDateString();
        $state = $r['state'];
        $reason = $r['reason'] ?? null;

        if ($this->paper !== null && $state === 'default') {
            $state = 'check';
            $reason = 'date_not_on_paper';
        }

        $lock = $this->records->business->lock_date ?? null;
        if ($r['date'] !== null && $lock !== null && $r['date'] <= CarbonImmutable::parse($lock)->toDateString()) {
            $state = 'missing';
            $reason = 'date_locked';
        }

        if ($r['date'] === null) {
            $state = 'missing';
            $reason ??= 'unparsed';
        }

        $this->field('voucher_date', $state, $reason, $r['words'] ?? null, choices: $r['choices'] ?? []);

        return $value;
    }

    // ---------------------------------------------------------------- party

    /** @return array{0: ?string, 1: ?string} party id, new party name */
    private function party(string $kind, array $party, ?string $paymentState): array
    {
        $words = $party['name_words'] ?? null;
        $needed = in_array($kind, ['collection', 'supplier_payment'], true)
            || (in_array($kind, ['sale', 'purchase', 'expense', 'income'], true) && in_array($paymentState, ['partial', 'none'], true));
        $newAllowed = in_array($kind, ['sale', 'purchase'], true);

        if ($words !== null) {
            $d = NameMatch::decide(NameMatch::rank($words, $this->records->parties()), 'new');
        } else {
            $found = $this->paper === null ? NameMatch::findIn($this->text, $this->records->parties()) : ['words' => null, 'ranked' => []];
            $words = $found['words'];
            $d = NameMatch::decide($found['ranked'], $needed ? 'missing' : 'default');
        }

        if ($d['state'] === 'new') {
            $name = $this->shortest(NameMatch::variants((string) $words));
            if ($newAllowed) {
                $this->field('party', 'new', 'party_new', $words);

                return [null, $name];
            }
            // A shop's name on a receipt that is paid in full: the entry can do without it.
            $left = $this->paper !== null && ! $needed;
            $this->field('party', $left ? 'check' : 'missing', $left ? 'party_left_out' : 'party_not_found', $words);

            return [null, null];
        }

        if ($d['state'] === 'default') {
            $this->field('party', 'default', null);

            return [null, null];
        }

        $this->field('party', $d['state'], $d['state'] === 'missing' ? 'party_needed' : null, $words, $d['candidates']);

        return [$d['id'], null];
    }

    // ---------------------------------------------------------------- item lines (sale, purchase)

    private function itemLines(array $aiLines, string $date): array
    {
        $lines = [];

        if ($aiLines === []) {
            $this->field('lines', 'missing', 'no_lines');

            return [];
        }

        foreach ($aiLines as $i => $row) {
            $p = 'lines.'.$i.'.';
            $line = ['item_id' => null, 'account_id' => null, 'qty' => null, 'unit_id' => null, 'unit_key' => null, 'rate' => null, 'amount' => null];

            // Item.
            $words = $row['item_words'] ?? null;
            if ($words !== null) {
                $d = NameMatch::decide(NameMatch::rank($words, $this->records->items()), 'missing');
            } else {
                $found = count($aiLines) === 1 && $this->paper === null ? NameMatch::findIn($this->text, $this->records->items(), true) : ['words' => null, 'ranked' => []];
                $words = $found['words'];
                $d = NameMatch::decide($found['ranked'], 'missing');
            }
            $line['item_id'] = $d['id'];
            $this->field($p.'item', $d['state'], $d['state'] === 'missing' ? 'item_not_found' : null, $words, $d['candidates']);

            // Quantity.
            $qty = $this->number($row['qty'] ?? null);
            $line['qty'] = $qty['value'];
            $this->field($p.'qty', $qty['state'], $qty['reason'] ?? ($qty['state'] === 'missing' ? 'qty_missing' : null), $qty['words']);

            // Unit.
            [$line['unit_id'], $line['unit_key']] = $this->unit($p, $row['unit_words'] ?? null, $line['item_id'], $date);

            // Rate and line amount (taka).
            $rate = $this->number($row['rate'] ?? null);
            $amount = $this->number($row['amount'] ?? null);
            $line['rate'] = $this->taka($rate['value']);
            $line['amount'] = $this->taka($amount['value']);

            // "৩০ টাকা কেজি" while the line is in মণ: change the rate to the line's unit.
            $rateKey = $this->unitKey($row['rate_unit_words'] ?? null);
            if ($line['rate'] !== null && $rateKey !== null && $rateKey !== $line['unit_key'] && $line['item_id'] !== null) {
                $converted = $this->convertRate($line['rate'], $line['item_id'], $line['unit_id'], $rateKey, $date);
                if ($converted !== null) {
                    $line['rate'] = $converted;
                    $rate['state'] = 'check';
                    $rate['reason'] = 'rate_converted';
                }
            }

            // Only a quantity: the one "… টাকায়" of the sentence is the line amount.
            if ($this->paper === null && $line['rate'] === null && $line['amount'] === null && count($aiLines) === 1 && ($hint = $this->amountHint()) !== null) {
                $line['amount'] = $hint;
                $amount = ['state' => 'check', 'reason' => 'amount_from_text', 'words' => null];
            }

            if ($line['rate'] === null && $line['amount'] !== null && $line['qty'] !== null) {
                $rate = ['state' => 'check', 'reason' => 'rate_from_total', 'words' => null];
            } elseif ($line['rate'] === null && $line['amount'] === null) {
                $rate = ['state' => 'missing', 'reason' => $this->paper === 'challan' ? 'challan_no_price' : 'rate_missing', 'words' => $rate['words']];
            }

            $this->field($p.'rate', $rate['state'], $rate['reason'] ?? null, $rate['words'] ?? null);
            if ($line['amount'] !== null) {
                $this->field($p.'amount', $amount['state'], $amount['reason'] ?? null, $amount['words'] ?? null);
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /** @return array{0: ?string, 1: ?string} unit id, unit key */
    private function unit(string $p, ?string $words, ?string $itemId, string $date): array
    {
        if ($words === null) {
            $id = $this->records->defaultUnit($itemId);
            $this->field($p.'unit', $itemId === null ? 'missing' : 'default', $itemId === null ? 'unit_after_item' : null);

            return [$id, null];
        }

        $key = $this->unitKey($words);
        if ($key === null) {
            $this->field($p.'unit', 'missing', 'unit_unknown', $words);

            return [null, null];
        }

        if ($itemId === null) {
            $this->field($p.'unit', 'check', 'unit_after_item', $words);

            return [null, $key];
        }

        $id = $this->records->unitFor($itemId, $key, $date);
        $this->field($p.'unit', $id === null ? 'missing' : 'ok', $id === null ? 'unit_not_for_item' : null, $words);

        return [$id, $key];
    }

    private function unitKey(?string $words): ?string
    {
        if ($words === null) {
            return null;
        }

        $w = NameMatch::normalize($words);
        foreach ((array) AiDraftSettings::get('unit_words') as $word => $key) {
            $n = NameMatch::normalize((string) $word);
            if ($w === $n || NameMatch::stripEnding($w) === $n || str_starts_with($w, $n)) {
                return (string) $key;
            }
        }

        return null;
    }

    private function convertRate(string $rate, string $itemId, ?string $unitId, string $rateKey, string $date): ?string
    {
        $rateUnit = $this->records->unitFor($itemId, $rateKey, $date);
        $lineFactor = $this->records->factor($itemId, $unitId, $date);
        $rateFactor = $rateUnit !== null ? $this->records->factor($itemId, $rateUnit, $date) : null;

        if ($lineFactor === null || $rateFactor === null || $rateFactor === 0) {
            return null;
        }

        $paisa = (int) round(((float) $rate) * 100);

        return number_format(\App\Modules\Stock\Support\Num::mulDiv($paisa, $lineFactor, $rateFactor) / 100, 2, '.', '');
    }

    // ---------------------------------------------------------------- category lines (expense, income)

    private function categoryLines(string $kind, array $aiLines, array $ai): array
    {
        $categories = $this->records->categories($kind);
        $lines = [];

        if ($aiLines === []) {
            $aiLines = [['category_words' => null, 'amount' => null]];
        }

        foreach ($aiLines as $i => $row) {
            $p = 'lines.'.$i.'.';
            $line = ['item_id' => null, 'account_id' => null, 'qty' => null, 'unit_id' => null, 'unit_key' => null, 'rate' => null, 'amount' => null];

            $words = $row['category_words'] ?? $row['item_words'] ?? null;
            $d = $words !== null ? NameMatch::decide(NameMatch::rank($words, $categories), 'missing') : ['state' => 'missing', 'id' => null, 'candidates' => []];
            if ($d['state'] === 'missing' && $this->paper === null) {
                $found = NameMatch::findIn($this->text, $categories, true);
                if ($found['ranked'] !== []) {
                    $words ??= $found['words'];
                    $d = NameMatch::decide($found['ranked'], 'missing');
                }
            }
            $line['account_id'] = $d['id'];
            $this->field($p.'category', $d['state'], $d['state'] === 'missing' ? 'category_not_found' : null, $words, $d['candidates']);

            $amount = $this->number($row['amount'] ?? null);
            if ($amount['value'] === null && count($aiLines) === 1) {
                // On a paper: its total; in a sentence: the money paid, else its first number.
                $pay = $this->number($this->paper !== null ? ($ai['total'] ?? null) : ($ai['payments'][0]['amount'] ?? null));
                $amount = $pay['value'] !== null || $this->paper !== null ? $pay : $this->firstNumber();
            }
            $line['amount'] = $this->taka($amount['value']);
            $this->field($p.'amount', $amount['state'], $amount['reason'] ?? ($amount['state'] === 'missing' ? 'amount_missing' : null), $amount['words']);

            $lines[] = $line;
        }

        return $lines;
    }

    /** @return array{0: ?string} the id of an optional cycle or asset said by name */
    private function optionalRecord(?string $words, array $records, string $path): array
    {
        if ($words === null) {
            return [null];
        }

        $d = NameMatch::decide(NameMatch::rank($words, $records), 'check');
        $this->field($path, $d['state'], $d['state'] === 'check' ? $path.'_not_found' : null, $words, $d['candidates']);

        return [$d['id']];
    }

    // ---------------------------------------------------------------- payments

    /** @return array{0: ?string, 1: list<array{account_id: ?string, amount: ?string}>} */
    private function payments(string $kind, array $ai, array $lines): array
    {
        $aiPayments = array_slice((array) ($ai['payments'] ?? []), 0, (int) AiDraftSettings::get('max_lines.payments') ?: 3);

        if (in_array($kind, ['collection', 'supplier_payment'], true)) {
            $row = $aiPayments[0] ?? ['account_words' => null, 'amount' => $ai['lines'][0]['amount'] ?? null];
            $amount = $this->number($row['amount'] ?? null);
            if ($amount['value'] === null) {
                $amount = $this->paper !== null ? $this->number($ai['total'] ?? null) : $this->firstNumber();
            }
            $account = $this->account('payments.0.account', $row['account_words'] ?? null);
            $this->field('payments.0.amount', $amount['state'], $amount['reason'] ?? ($amount['state'] === 'missing' ? 'amount_missing' : null), $amount['words']);

            return ['full', [['account_id' => $account, 'amount' => $this->taka($amount['value'])]]];
        }

        $state = $ai['payment_state'] ?? 'unknown';
        $stateReason = null;
        // Paid or not is seldom written on a paper: without a sum that was paid, the person looks.
        $stateField = $this->paper !== null && $aiPayments === [] ? 'check' : 'ok';

        if ($state === 'unknown') {
            $stateField = 'check';
            if ($this->paper === 'challan') {
                // Goods came with a delivery note: the bill is still to be paid.
                $state = 'none';
            } elseif ($this->has(AiDraftSettings::list('paid_none_words'))) {
                $state = 'none';
            } elseif ($this->has(AiDraftSettings::list('paid_full_words'))) {
                $state = 'full';
            } elseif ($aiPayments !== [] || ($this->paper === null && $this->dueHint() !== null)) {
                $state = 'partial';
            } elseif (in_array($kind, ['expense', 'income'], true)) {
                $state = 'full';
                $stateField = 'default';
            } else {
                $state = null;
                $stateField = 'missing';
                $stateReason = 'payment_unknown';
            }
        }
        $this->field('payment_state', $stateField, $stateReason ?? ($stateField === 'check' ? 'payment_guessed' : null));

        if ($state === 'none' || $state === null) {
            return [$state, []];
        }

        if ($state === 'full') {
            $account = $this->account('payments.0.account', $aiPayments[0]['account_words'] ?? null);

            return ['full', [['account_id' => $account, 'amount' => null]]];
        }

        // Partial: the said amounts, or "… বাকি" taken off the total.
        $out = [];
        foreach ($aiPayments as $i => $row) {
            $amount = $this->number($row['amount'] ?? null);
            $out[] = ['account_id' => $this->account('payments.'.$i.'.account', $row['account_words'] ?? null), 'amount' => $this->taka($amount['value'])];
            $this->field('payments.'.$i.'.amount', $amount['state'], $amount['reason'] ?? ($amount['state'] === 'missing' ? 'amount_missing' : null), $amount['words']);
        }

        if ($out === [] && $this->paper === null && ($due = $this->dueHint()) !== null) {
            $total = $this->linesTotal($lines);
            $paid = $total !== null ? max(0, $total - (int) round(((float) $due) * 100)) : null;
            $out[] = ['account_id' => $this->account('payments.0.account', null), 'amount' => $paid !== null ? number_format($paid / 100, 2, '.', '') : null];
            $this->field('payments.0.amount', $paid !== null ? 'check' : 'missing', $paid !== null ? 'paid_from_due' : 'amount_missing');
        }

        return ['partial', $out];
    }

    /** BR-M36.02-06: the money account named by the words (or the text), else cash. */
    private function account(string $path, ?string $words): ?string
    {
        $codes = (array) AiDraftSettings::get('account_codes');
        $group = $this->accountGroup($words) ?? ($this->paper === null ? $this->accountGroup($this->text) : null);
        $cash = $this->records->accountByCode((string) ($codes['cash'] ?? '1010'));
        $fallback = $cash ?? array_key_first($this->records->moneyAccounts());

        switch ($group) {
            case 'cash':
                $this->field($path, $cash ? 'ok' : 'missing', $cash ? null : 'account_missing', $words);

                return $cash;
            case 'bkash':
            case 'nagad_wallet':
                $id = $this->records->accountByCode((string) ($codes[$group] ?? ''));
                $this->field($path, $id ? 'ok' : 'missing', $id ? null : 'account_missing', $words);

                return $id;
            case 'nagad_word':
                // "নগদে" is cash, or the Nagad wallet when the business has one.
                $wallet = $this->records->accountByCode((string) ($codes['nagad_wallet'] ?? '1031'));
                if ($wallet !== null && $cash !== null) {
                    $this->field($path, 'choose', 'nagad_which', $words, [$cash, $wallet]);

                    return null;
                }
                $this->field($path, $cash ? 'ok' : 'missing', $cash ? null : 'account_missing', $words);

                return $cash;
            case 'bank':
                $banks = $this->records->bankAccounts();
                if (count($banks) === 1) {
                    $this->field($path, 'ok', null, $words);

                    return $banks[0];
                }
                $this->field($path, $banks === [] ? 'missing' : 'choose', $banks === [] ? 'account_missing' : 'bank_which', $words, array_slice($banks, 0, (int) AiDraftSettings::get('max_candidates')));

                return null;
        }

        $this->field($path, $fallback ? 'default' : 'missing', $fallback ? null : 'account_missing');

        return $fallback;
    }

    private function accountGroup(?string $words): ?string
    {
        if ($words === null || $words === '') {
            return null;
        }

        $w = NameMatch::normalize($words);
        foreach (['nagad_wallet', 'bkash', 'bank', 'cash', 'nagad_word'] as $group) {
            foreach (AiDraftSettings::list('account_words.'.$group) as $word) {
                if (preg_match('/(^|\s)'.preg_quote(NameMatch::normalize($word), '/').'/u', $w)) {
                    return $group;
                }
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- numbers

    /**
     * A spoken number read by the server.
     *
     * @return array{value: ?string, state: string, reason: ?string, words: ?string}
     */
    private function number(?array $n): array
    {
        if ($n === null) {
            return ['value' => null, 'state' => 'missing', 'reason' => null, 'words' => null];
        }

        $words = $n['words'] ?? null;
        $value = $n['value'] ?? null;

        if ($words !== null) {
            $read = SpokenNumbers::read($words);
            if ($read !== null) {
                $inText = str_contains(NameMatch::normalize($this->text), NameMatch::normalize($words)) || SpokenNumbers::said($read, $this->text);

                return ['value' => $read, 'state' => $inText ? 'ok' : 'check', 'reason' => $inText ? null : 'words_not_said', 'words' => $words];
            }
        }

        if ($value !== null && SpokenNumbers::thousandths($value) !== null) {
            $plain = SpokenNumbers::format((int) SpokenNumbers::thousandths($value));
            $said = SpokenNumbers::said($plain, $this->text);

            return ['value' => $plain, 'state' => $said ? 'ok' : 'check', 'reason' => $said ? null : 'value_not_said', 'words' => $words];
        }

        return ['value' => null, 'state' => 'missing', 'reason' => 'unparsed', 'words' => $words];
    }

    /** A money field (taka, 2 decimals) from a spoken number; optional ones leave no field when not said. */
    private function money(?array $n, string $path, bool $optional = false, bool $record = true): ?string
    {
        if ($n === null && $optional) {
            return null;
        }

        $r = $this->number($n);
        if ($record) {
            $this->field($path, $r['state'], $r['reason'], $r['words']);
        }

        return $this->taka($r['value']);
    }

    private function taka(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $t = SpokenNumbers::thousandths($value);

        return $t === null ? null : number_format(round($t / 10) / 100, 2, '.', '');
    }

    /** The first number of the text, as a guess the user must check. */
    private function firstNumber(): array
    {
        $all = SpokenNumbers::all($this->text);

        return $all === []
            ? ['value' => null, 'state' => 'missing', 'reason' => null, 'words' => null]
            : ['value' => $all[0], 'state' => 'check', 'reason' => 'amount_from_text', 'words' => null];
    }

    /** "৬০০০ টাকায়": the amount of a whole line, in taka. */
    private function amountHint(): ?string
    {
        if (preg_match('/([0-9০-৯][0-9০-৯,\.]*\s*(?:হাজার|লাখ)?)\s*টাকা(?:\x{09DF}|\x{09AF}\x{09BC})(?![\p{L}\p{M}])/u', $this->text, $m)) {
            return $this->taka(SpokenNumbers::read($m[1]));
        }

        return null;
    }

    /** "২০০০ বাকি": what stays owed, in taka. */
    private function dueHint(): ?string
    {
        if (preg_match('/([0-9০-৯][0-9০-৯,\.]*\s*(?:হাজার|লাখ)?)\s*(?:টাকা\s*)?বাকি/u', $this->text, $m)) {
            return $this->taka(SpokenNumbers::read($m[1]));
        }

        return null;
    }

    /** Sum of the line amounts in paisa (qty × rate when no amount), null when one is not known. */
    private function linesTotal(array $lines): ?int
    {
        $sum = 0;
        foreach ($lines as $line) {
            if ($line['amount'] !== null) {
                $sum += (int) round(((float) $line['amount']) * 100);
            } elseif ($line['qty'] !== null && $line['rate'] !== null) {
                $sum += (int) round(((float) $line['qty']) * ((float) $line['rate']) * 100);
            } else {
                return null;
            }
        }

        return $sum;
    }

    // ---------------------------------------------------------------- helpers

    private function said(?string $value): ?string
    {
        return $value !== null && str_contains(NameMatch::normalize($this->text), NameMatch::normalize($value)) ? $value : null;
    }

    private function has(array $words): bool
    {
        $t = NameMatch::normalize($this->text);
        foreach ($words as $w) {
            if ($w !== '' && str_contains($t, NameMatch::normalize($w))) {
                return true;
            }
        }

        return false;
    }

    private function shortest(array $variants): ?string
    {
        usort($variants, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));

        return $variants[0] ?? null;
    }

    private function field(string $path, string $state, ?string $reason = null, ?string $words = null, array $candidates = [], array $choices = []): void
    {
        // "Not in your words" and the like, said for a paper.
        if ($this->paper !== null) {
            $reason = match ($reason) {
                'words_not_said', 'value_not_said' => 'not_on_paper',
                'qty_missing', 'rate_missing', 'amount_missing' => 'not_read',
                default => $reason,
            };
        }

        $this->fields[$path] = array_filter([
            'state' => $state,
            'reason' => $reason,
            'words' => $words !== null ? mb_substr($words, 0, 100) : null,
            'candidates' => array_values($candidates),
            'choices' => array_values($choices),
        ], fn ($v) => $v !== null && $v !== []);
    }
}
