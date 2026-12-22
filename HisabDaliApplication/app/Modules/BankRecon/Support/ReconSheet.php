<?php

namespace App\Modules\BankRecon\Support;

use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Models\BankReconLine;
use App\Modules\BankRecon\Models\BankReconMatch;
use App\Modules\Ledger\Support\Money;
use Illuminate\Support\Collection;

/**
 * M13.16 The closing sheet: both balances and what stands between them, the
 * lines only at the bank, only in our books, and those matched. Of a finished
 * statement it is the one kept when it was finished. Added by hand (batch 15).
 */
final class ReconSheet
{
    /** @return array{figures: array<string, mixed>, only_books: list<array<string, mixed>>, only_bank: list<array<string, mixed>>, matched: Collection} */
    public static function make(BankRecon $recon): array
    {
        $kept = $recon->isOpen() ? null : $recon->sheet;

        return [
            'figures' => $kept['figures'] ?? ReconBooks::figures($recon),
            'only_books' => $kept['only_books'] ?? ReconBooks::onlyBooks($recon)->values()->all(),
            'only_bank' => $kept['only_bank'] ?? self::bankRows(ReconBooks::openLines($recon)),
            'matched' => self::matched($recon),
        ];
    }

    /** What was matched while working on this statement. @return Collection<int, array{id: string, how: string, bank: list<array>, books: list<array>, amount: int}> */
    public static function matched(BankRecon $recon): Collection
    {
        $matches = BankReconMatch::query()->withoutGlobalScope('business')->where('bank_recon_id', $recon->getKey())->with(['lines', 'ledgerLines:ledger_lines.id'])->get();
        $entries = ReconBooks::entries($recon, $matches->flatMap(fn ($m) => $m->ledgerLines->modelKeys())->map(fn ($id) => (string) $id)->all());

        return $matches->map(fn (BankReconMatch $m) => [
            'id' => (string) $m->id,
            'how' => $m->how,
            'bank' => self::bankRows($m->lines),
            'books' => $m->ledgerLines->map(fn ($l) => $entries->get((string) $l->id))->filter()->values()->all(),
            'amount' => (int) $m->lines->sum('amount_paisa'),
        ])->sortBy(fn ($m) => $m['bank'][0]['date'] ?? '')->values();
    }

    /** @param iterable<BankReconLine> $lines @return list<array{id: string, date: string, text: string, amount: int}> */
    public static function bankRows(iterable $lines): array
    {
        return collect($lines)->map(fn (BankReconLine $l) => ['id' => (string) $l->id, 'date' => $l->happened_on->toDateString(), 'text' => $l->text(), 'amount' => $l->amount_paisa])->values()->all();
    }

    /** Rows of the CSV: English digits, amounts with a minus for money out. @return \Generator<int, list<string>> */
    public static function csv(BankRecon $recon, string $businessName): \Generator
    {
        $sheet = self::make($recon);
        $f = $sheet['figures'];
        $t = fn (string $key) => (string) __('bank_recons.sheet.'.$key);

        yield [__('bank_recons.sheet.title'), $businessName];
        yield [__('bank_recons.fields.account_id'), (string) $recon->account?->optionLabel()];
        yield [__('bank_recons.period_word'), $recon->starts_on->toDateString(), $recon->ends_on->toDateString()];
        yield [];

        foreach (self::steps($f) as [$key, $paisa]) {
            yield [$t($key), Money::toTaka($paisa)];
        }

        foreach (['only_bank', 'only_books'] as $part) {
            yield [];
            yield [$t($part)];
            yield [$t('date'), $t('text'), $t('number'), $t('amount')];

            foreach ($sheet[$part] as $r) {
                yield [$r['date'], self::safe($r['text'].(isset($r['party']) ? ' · '.$r['party'] : '')), (string) ($r['number'] ?? ''), Money::toTaka($r['amount'])];
            }
        }

        yield [];
        yield [$t('matched')];
        yield [$t('date'), $t('bank_side'), $t('book_side'), $t('amount')];

        foreach ($sheet['matched'] as $m) {
            yield [
                $m['bank'][0]['date'] ?? '', self::safe(implode(' + ', array_column($m['bank'], 'text'))),
                self::safe(implode(' + ', array_map(fn ($e) => trim(($e['number'] ?? '').' '.$e['text']), $m['books']))), Money::toTaka($m['amount']),
            ];
        }
    }

    /** From the books' balance to the statement's, step by step. @return list<array{0: string, 1: int}> */
    public static function steps(array $f): array
    {
        return array_values(array_filter([
            ['books', $f['books']],
            ['less_only_books', -$f['only_books']],
            ['plus_only_bank', $f['only_bank']],
            $f['later'] === 0 ? null : ['plus_later', $f['later']],
            $f['off'] === 0 ? null : ['plus_off', $f['off']],
            ['closing', $f['closing']],
        ]));
    }

    /** A cell a spreadsheet must not run as a formula. */
    private static function safe(string $text): string
    {
        return preg_match('/^[=+\-@\t]/', $text) ? "'".$text : $text;
    }
}
