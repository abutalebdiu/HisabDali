<?php

namespace App\Modules\AiDrafts\Support;

use App\Modules\Purchases\Support\PurchaseMath;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The draft card's values on the web (FR-M36.02-15 to -18): cleans what the
 * form posts, works out the totals with the SAME arithmetic as the services
 * (sale: round(qty × rate) on paisa; purchase: PurchaseMath::amount on
 * ten-thousandth rates), lists what still stops the save, and builds the
 * input of the existing service (FR-M36.02-19: the draft never posts by
 * itself — SalesService, PurchaseBook and CategoryVouchers do).
 */
final class DraftForm
{
    /** @return array the posted values in the draft's shape */
    public static function clean(array $in, string $kind): array
    {
        $s = fn ($v, int $max = 100) => ($v = trim((string) BanglaInput::text((string) ($v ?? '')))) === '' ? null : mb_substr($v, 0, $max);
        $n = fn ($v) => ($v = str_replace([',', ' '], '', (string) BanglaInput::digits((string) ($v ?? '')))) === '' ? null : $v;
        $id = fn ($v) => is_string($v) && preg_match('/^[0-9a-f\-]{36}$/i', $v) ? strtolower($v) : null;

        $lines = [];
        foreach (array_values((array) ($in['lines'] ?? [])) as $row) {
            $row = (array) $row;
            $line = [
                'item_id' => $id($row['item_id'] ?? null), 'account_id' => $id($row['account_id'] ?? null),
                'qty' => $n($row['qty'] ?? null), 'unit_id' => $id($row['unit_id'] ?? null),
                'unit_key' => $s($row['unit_key'] ?? null, 20), 'rate' => $n($row['rate'] ?? null), 'amount' => $n($row['amount'] ?? null),
            ];
            if (array_filter($line, fn ($v) => $v !== null) !== [] || count((array) ($in['lines'] ?? [])) === 1) {
                $lines[] = $line;
            }
        }

        $payments = [];
        foreach (array_values((array) ($in['payments'] ?? [])) as $row) {
            $row = (array) $row;
            $payments[] = ['account_id' => $id($row['account_id'] ?? null), 'amount' => $n($row['amount'] ?? null)];
        }

        $state = in_array($in['payment_state'] ?? null, ['full', 'partial', 'none'], true) ? $in['payment_state'] : null;
        if (in_array($kind, ['collection', 'supplier_payment'], true)) {
            $state = 'full';
        }

        return [
            'voucher_date' => $s($in['voucher_date'] ?? null, 10),
            'party_id' => $id($in['party_id'] ?? null),
            'new_party_name' => in_array($kind, ['sale', 'purchase'], true) && $id($in['party_id'] ?? null) === null ? $s($in['new_party_name'] ?? null) : null,
            'lines' => array_slice($lines, 0, 20),
            'discount' => $n($in['discount'] ?? null),
            'payment_state' => $state,
            'payments' => array_slice($payments, 0, 5),
            'operation_id' => $id($in['operation_id'] ?? null),
            'asset_id' => $id($in['asset_id'] ?? null),
            'notes' => $s($in['notes'] ?? null, 200),
            'supplier_memo_no' => $s($in['supplier_memo_no'] ?? null, 40),
            'receipt_no' => $s($in['receipt_no'] ?? null, 40),
        ];
    }

    /**
     * Totals and the reasons the draft cannot be saved yet. $maxLines: more lines than usual (a photo of a memo, M36.03).
     *
     * @return array{errors: array<string, string>, values: array, lines: list<int>, subtotal: int, discount: int, total: int, paid: int, due: int, large: bool}
     */
    public static function evaluate(DraftRecords $r, string $kind, array $values, CarbonImmutable $today, ?int $maxLines = null): array
    {
        $errors = [];
        $lineKind = DraftKinds::lineKind($kind);
        $date = (string) ($values['voucher_date'] ?? '');

        // Date (BR-M36.02-08).
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false) : null;
        $lock = $r->business->lock_date ?? null;
        if ($d === null) {
            $errors['voucher_date'] = 'date_required';
        } elseif ($d->toDateString() > $today->toDateString()) {
            $errors['voucher_date'] = 'date_future';
        } elseif ($lock !== null && $d->lessThanOrEqualTo(CarbonImmutable::parse($lock)->startOfDay())) {
            $errors['voucher_date'] = 'date_locked';
        } elseif ($d->lessThan($today->subDays((int) AiDraftSettings::get('max_past_days')))) {
            $errors['voucher_date'] = 'date_old';
        }

        // Lines.
        $amounts = [];
        $max = $maxLines ?? ((int) AiDraftSettings::get('max_lines.'.$kind) ?: 10);
        if ($lineKind !== 'none') {
            if ($values['lines'] === []) {
                $errors['lines'] = 'no_lines';
            }
            if (count($values['lines']) > $max) {
                $errors['lines'] = 'too_many_lines';
            }
        }

        foreach ($lineKind === 'none' ? [] : $values['lines'] as $i => $line) {
            $p = 'lines.'.$i.'.';

            if ($lineKind === 'category') {
                if (! $r->categoryExists($kind, $line['account_id'])) {
                    $errors[$p.'category'] = 'category_required';
                }
                $paisa = self::paisa($line['amount']);
                if ($paisa === null || $paisa <= 0) {
                    $errors[$p.'amount'] = 'amount_required';
                }
                $amounts[] = max(0, (int) $paisa);

                continue;
            }

            if (! $r->itemExists($line['item_id'])) {
                $errors[$p.'item'] = 'item_required';
            }
            $qty = self::steps($line['qty'], Num::QTY);
            if ($qty === null || $qty <= 0) {
                $errors[$p.'qty'] = 'qty_required';
            }
            if ($line['item_id'] !== null && $r->itemExists($line['item_id'])) {
                if ($line['unit_id'] === null && $line['unit_key'] !== null) {
                    $values['lines'][$i]['unit_id'] = $line['unit_id'] = $r->unitFor($line['item_id'], $line['unit_key'], $date);
                }
                $line['unit_id'] ??= $values['lines'][$i]['unit_id'] = $r->defaultUnit($line['item_id']);
                if (! array_key_exists((string) $line['unit_id'], $r->units($line['item_id'], $date))) {
                    $errors[$p.'unit'] = 'unit_not_for_item';
                }
            }

            $amountPaisa = self::paisa($line['amount']);
            $amount = 0;
            if ($kind === 'sale') {
                $rate = self::paisa($line['rate']);
                if ($rate === null && $amountPaisa !== null && $qty) {
                    $rate = Num::mulDiv($amountPaisa, 1000, $qty);
                    $values['lines'][$i]['rate'] = Num::format($rate, 2);
                }
                $amount = $rate !== null && $qty ? Num::mulDiv($qty, $rate, 1000) : 0;
            } else {
                $rate = self::steps($line['rate'], Num::RATE);
                if ($rate === null && $amountPaisa !== null && $qty) {
                    $rate = Num::unitCost($amountPaisa, $qty);
                    $values['lines'][$i]['rate'] = rtrim(rtrim(Num::format($rate, Num::RATE), '0'), '.');
                }
                $amount = $rate !== null && $qty ? PurchaseMath::amount($qty, $rate) : 0;
            }
            if ($rate === null || $rate <= 0) {
                $errors[$p.'rate'] = 'rate_required';
            }
            $amounts[] = $amount;
        }

        $subtotal = array_sum($amounts);
        $discount = max(0, (int) self::paisa($values['discount'] ?? null));
        if ($discount > $subtotal && $lineKind === 'item') {
            $errors['discount'] = 'discount_too_much';
        }
        $total = max(0, $subtotal - ($lineKind === 'item' ? $discount : 0));

        // Payments (BR-M36.02-09).
        $paid = 0;
        $state = $values['payment_state'];
        if ($lineKind === 'none') {
            $p = $values['payments'][0] ?? ['account_id' => null, 'amount' => null];
            if (! $r->moneyAccountExists($p['account_id'])) {
                $errors['payments.0.account'] = 'account_required';
            }
            $total = $paid = max(0, (int) self::paisa($p['amount']));
            if ($total <= 0) {
                $errors['payments.0.amount'] = 'amount_required';
            }
        } elseif ($state === null) {
            $errors['payment_state'] = 'payment_state_required';
        } elseif ($state === 'full') {
            if (! $r->moneyAccountExists($values['payments'][0]['account_id'] ?? null)) {
                $errors['payments.0.account'] = 'account_required';
            }
            $paid = $total;
        } elseif ($state === 'partial') {
            if ($values['payments'] === []) {
                $errors['payments'] = 'payment_required';
            }
            foreach ($values['payments'] as $i => $p) {
                if (! $r->moneyAccountExists($p['account_id'])) {
                    $errors['payments.'.$i.'.account'] = 'account_required';
                }
                $a = self::paisa($p['amount']);
                if ($a === null || $a <= 0) {
                    $errors['payments.'.$i.'.amount'] = 'amount_required';
                }
                $paid += max(0, (int) $a);
            }
            if ($paid > $total) {
                $errors['payments'] = 'paid_over_total';
            }
        }

        // Party (who owes, or who pays).
        $due = max(0, $total - $paid);
        $needParty = $lineKind === 'none' || $due > 0;
        if ($values['party_id'] !== null && ! $r->partyExists($values['party_id'])) {
            $errors['party'] = 'party_required';
        } elseif ($needParty && $values['party_id'] === null && $values['new_party_name'] === null) {
            $errors['party'] = 'party_required';
        }

        if ($values['operation_id'] !== null && ! isset($r->operations()[$values['operation_id']])) {
            $errors['operation'] = 'operation_gone';
        }
        if ($values['asset_id'] !== null && ! isset($r->assets()[$values['asset_id']])) {
            $errors['asset'] = 'asset_gone';
        }

        return [
            'errors' => $errors,
            'values' => $values,
            'lines' => $amounts,
            'subtotal' => $subtotal,
            'discount' => $lineKind === 'item' ? $discount : 0,
            'total' => $total,
            'paid' => $paid,
            'due' => $due,
            'large' => $total >= (int) AiDraftSettings::get('large_amount_paisa'),
        ];
    }

    /** The service input of the kind, from evaluated values. */
    public static function serviceInput(DraftRecords $r, string $kind, array $eval): array
    {
        $v = $eval['values'];
        $taka = fn (int $paisa) => Num::format($paisa, 2);
        $notes = $v['notes'];

        $payments = match ($v['payment_state']) {
            'full' => [['account_id' => $v['payments'][0]['account_id'] ?? null, 'paisa' => $eval['total']]],
            'partial' => array_map(fn ($p) => ['account_id' => $p['account_id'], 'paisa' => (int) self::paisa($p['amount'])], $v['payments']),
            default => [],
        };
        $payments = array_values(array_filter($payments, fn ($p) => $p['paisa'] > 0));

        switch ($kind) {
            case 'sale':
                $store = null;

                return [
                    'voucher_date' => $v['voucher_date'],
                    'party_id' => $v['party_id'],
                    'new_party_name' => $v['party_id'] === null ? $v['new_party_name'] : null,
                    'items' => array_map(function ($l) use ($r, &$store) {
                        $stocked = $r->stocked($l['item_id']);
                        if ($stocked && $store === null) {
                            $store = SalesForms::defaultStore($r->business);
                        }

                        return [
                            'item_id' => $l['item_id'], 'stock_location_id' => $stocked ? $store : null, 'unit_id' => $l['unit_id'],
                            'qty' => $l['qty'], 'rate' => $l['rate'], 'discount_type' => 'amount', 'discount_value' => null,
                        ];
                    }, $v['lines']),
                    'bill_discount_type' => 'amount',
                    'bill_discount_value' => $eval['discount'] > 0 ? $taka($eval['discount']) : null,
                    'payments' => array_map(fn ($p) => ['account_id' => $p['account_id'], 'amount' => $taka($p['paisa'])], $payments),
                    'notes' => $notes,
                ];

            case 'purchase':
                return [
                    'voucher_date' => $v['voucher_date'],
                    'party_id' => $v['party_id'],
                    'new_party_name' => $v['party_id'] === null ? $v['new_party_name'] : null,
                    'lines' => array_map(fn ($l) => [
                        'item_id' => $l['item_id'], 'unit_id' => $l['unit_id'], 'qty' => $l['qty'], 'rate' => $l['rate'], 'store_id' => null,
                    ], $v['lines']),
                    'discount' => $taka($eval['discount']),
                    'pay_mode' => match ($v['payment_state']) { 'full' => 'full', 'none' => 'none', default => 'part' },
                    'payments' => $v['payment_state'] === 'none' ? [] : array_map(fn ($p) => ['account_id' => $p['account_id'], 'amount' => $taka($p['paisa'])], $payments),
                    'supplier_memo_no' => $v['supplier_memo_no'],
                    'notes' => $notes,
                ];

            case 'expense':
            case 'income':
                return [
                    'voucher_date' => $v['voucher_date'],
                    'party_id' => $v['party_id'],
                    'operation_id' => $v['operation_id'],
                    'asset_id' => $v['asset_id'],
                    'receipt_no' => $v['receipt_no'],
                    'notes' => $notes,
                    'lines' => array_map(fn ($l, $paisa) => ['account_id' => $l['account_id'], 'amount_paisa' => $paisa, 'description' => null], $v['lines'], $eval['lines']),
                    'payments' => array_map(fn ($p) => ['account_id' => $p['account_id'], 'amount_paisa' => $p['paisa']], $payments),
                ];

            default: // collection, supplier_payment
                return [
                    'voucher_date' => $v['voucher_date'],
                    'party_id' => $v['party_id'],
                    'payments' => [['account_id' => $v['payments'][0]['account_id'] ?? null, 'amount' => $taka($eval['total'])]],
                    'notes' => $notes,
                ];
        }
    }

    /** Taka text → paisa; null when empty or not a number. */
    public static function paisa(?string $taka): ?int
    {
        return self::steps($taka, 2);
    }

    private static function steps(?string $value, int $decimals): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $steps = Num::parse($value, $decimals);
        } catch (Throwable) {
            return null;
        }

        return $steps >= 0 && $steps < 10 ** 15 ? $steps : null;
    }
}
