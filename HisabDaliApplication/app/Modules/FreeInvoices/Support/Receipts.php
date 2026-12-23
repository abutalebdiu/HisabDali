<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Models\FreeReceiptRow;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * M47.02 The money of a freelancer's clients, the only writer of
 * free_receipts and their rows. Each step is one voucher free_receipt:
 *
 *     pay      he pays, into a wallet or an account: for one invoice, some, the oldest first, or ahead
 *     use      an advance is set against an invoice
 *     release  what was paid on an invoice becomes an advance (before the invoice is taken back)
 *     refund   an advance goes back to him
 *
 * What a client owes is counted in his currency. The books take off an
 * invoice the part of its taka that goes with the part of its money, and
 * the last payment takes the rest, so it always ends at nothing; an advance
 * the same way. The difference to the rate of the day is gained or lost.
 * Taking a step back: Vouchers::reverse, from any page (InvoiceKeeper).
 * Added by hand (batch 29).
 */
final class Receipts
{
    /**
     * The client pays. "minor" is all that is settled with him, the fees are
     * part of it. Into a wallet the rate is typed; into an account the taka
     * that came is typed and the rate follows. In taka "minor" may be left
     * out: what came with the fees and the tax. Without "invoice_ids" the
     * oldest invoice is paid first; "among" are those the member may see.
     * "advance": all of it ahead of the work; "rest_ahead" is the yes that
     * what is over becomes an advance.
     *
     * @param  array{form_key: string, day: string, currency: string, minor?: ?int, fee_minor?: int, transfer_minor?: int, wallet_id?: ?string, rate?: ?string, account_id?: ?string, got_paisa?: int, tax_paisa?: int, invoice_ids?: list<string>, among?: ?list<string>, advance?: bool, rest_ahead?: bool, project_id?: ?string, certificate_no?: ?string, certificate_on?: ?string, certificate_got?: bool, note?: ?string}  $data
     *
     * @throws FreeException
     */
    public static function pay(Business $business, Party $party, array $data, string $userId): FreeReceipt
    {
        return ClientBooks::once((string) $business->getKey(), (string) $party->getKey(), FreeReceipt::class, $data['form_key'], function (string $key) use ($business, $party, $data, $userId) {
            $currency = strtoupper((string) $data['currency']);
            isset(Fx::currencies()[$currency]) || throw ClientBooks::no('currency', [], 'currency');
            [$fee, $transfer] = [max(0, (int) ($data['fee_minor'] ?? 0)), max(0, (int) ($data['transfer_minor'] ?? 0))];
            $wallet = blank($data['wallet_id'] ?? null) ? null : self::wallet($business, $currency, (string) $data['wallet_id']);
            $money = $wallet === null ? self::toAccount($currency, $data, $fee, $transfer) : self::toWallet($currency, $data, $fee, $transfer);
            $project = self::project($business, $party, $data['project_id'] ?? null);

            $rows = empty($data['advance']) ? self::share($business, $party, $currency, $money['minor'], $data) : [];
            $rest = $money['minor'] - array_sum(array_column($rows, 'minor'));
            $receipt = self::make($business, $party, FreeReceipt::PAYMENT, $data['day'], $currency, $money['minor'], $key, $userId, $data['note'] ?? null);

            if ($rest > 0) {
                $rows[] = ['invoice_id' => null, 'lot_id' => (string) $receipt->getKey(), 'project_id' => $project === null ? null : (string) $project->getKey(), 'minor' => $rest, 'paisa' => null];
            }

            $worth = $money['got'] + $money['tax'] + $money['fee'] + $money['transfer'];
            $rows = self::spread($rows, $money['minor'], ['value_paisa' => $worth, 'fee' => $money['fee'], 'transfer' => $money['transfer']]);
            $only = self::only($rows);
            $lines = [$wallet === null ? ClientBooks::money($data['account_id'] ?? null, 'debit', $money['got']) : ClientBooks::line($business, ClientBooks::WALLETS, 'debit', $money['got'], null, $wallet->label()),
                ClientBooks::line($business, ClientBooks::TAX, 'debit', $money['tax'], $only)];
            $off = [];

            foreach ($rows as &$row) {
                // An advance stands in the books at the rate of the day it came.
                $row['paisa'] ??= $row['value_paisa'];
                $of = &$off[$row['project_id'] ?? ''];
                $of['fee'] = ($of['fee'] ?? 0) + $row['fee'];
                $of['transfer'] = ($of['transfer'] ?? 0) + $row['transfer'];
                $of[$row['invoice_id'] === null ? 'ahead' : 'due'] = ($of[$row['invoice_id'] === null ? 'ahead' : 'due'] ?? 0) + $row['paisa'];
                $of['rate'] = ($of['rate'] ?? 0) + $row['value_paisa'] - $row['paisa'];
                unset($of);
            }

            unset($row);

            foreach ($off as $id => $of) {
                $id = $id === '' ? null : (string) $id;
                array_push($lines, ClientBooks::line($business, ClientBooks::FEE, 'debit', $of['fee'], $id), ClientBooks::line($business, ClientBooks::TRANSFER, 'debit', $of['transfer'], $id),
                    ClientBooks::line($business, ClientBooks::DUE, 'credit', $of['due'] ?? 0, $id), ClientBooks::line($business, ClientBooks::ADVANCE, 'credit', $of['ahead'] ?? 0, $id), self::difference($business, $of['rate'], $id));
            }

            $receipt->forceFill(['project_id' => $only, 'fee_minor' => $fee, 'transfer_minor' => $transfer, 'rate' => $money['rate'], 'got_paisa' => $money['got'], 'tax_paisa' => $money['tax'], 'wallet_id' => $wallet?->getKey(), 'account_id' => $wallet === null ? $data['account_id'] : null]);
            self::certify($receipt, $data, $userId);
            $voucher = self::save($business, $party, $receipt, $rows, $lines, $only, $userId);
            $wallet !== null && Wallets::in($wallet, $money['minor'] - $fee - $transfer, $money['got'], $voucher, ['kind' => 'receipt', 'project_id' => $only, 'words' => $party->name]);

            return $receipt;
        });
    }

    /**
     * An advance pays an invoice. The oldest advance is used first; "among" are those the member may see.
     *
     * @param  array{form_key: string, day: string, minor?: ?int, among?: ?list<string>}  $data  minor empty: as much as goes
     *
     * @throws FreeException not_issued, no_advance, more_than_advance, more_than_due, before_invoice, before_advance
     */
    public static function use(FreeInvoice $invoice, array $data, string $userId): FreeReceipt
    {
        [$business, $party] = self::parties($invoice);

        return ClientBooks::once((string) $business->getKey(), (string) $party->getKey(), FreeReceipt::class, $data['form_key'], function (string $key) use ($business, $party, $invoice, $data, $userId) {
            [$invoice, $stand] = self::issued($invoice);
            $lots = self::among(self::lots($business, $party, $invoice->currency), $data);
            $left = (int) $lots->sum('left_minor');
            $minor = $data['minor'] ?? min($left, $stand['due_minor']);
            $left > 0 || throw ClientBooks::no('no_advance', [], 'minor');
            $stand['due_minor'] > 0 || throw ClientBooks::no('no_due', [], 'minor');
            $minor > 0 || throw ClientBooks::no('amount', [], 'minor');
            $minor <= $left || throw ClientBooks::no('more_than_advance', ['amount' => Fx::show($left, $invoice->currency)], 'minor');
            $minor <= $stand['due_minor'] || throw ClientBooks::no('more_than_due', ['amount' => Fx::show($stand['due_minor'], $invoice->currency)], 'minor');
            self::notBefore($data['day'], $invoice->issued_on, 'before_invoice', ['invoice' => $invoice->label()]);
            $off = ClientBooks::share($stand['due_paisa'], $minor, $stand['due_minor']);
            self::partyOwes($business, $party, $off, 'minor');

            [$rows, $worth, $lines] = self::fromLots($business, $lots, $minor, $data['day']);
            $project = $invoice->project_id === null ? null : (string) $invoice->project_id;
            $rows[] = ['invoice_id' => (string) $invoice->getKey(), 'lot_id' => null, 'project_id' => $project, 'minor' => $minor, 'paisa' => $off, 'value_paisa' => 0];
            array_push($lines, ClientBooks::line($business, ClientBooks::DUE, 'credit', $off, $project), self::difference($business, $worth - $off, $project));
            $receipt = self::make($business, $party, FreeReceipt::USE, $data['day'], $invoice->currency, $minor, $key, $userId, null)->forceFill(['project_id' => $project]);
            self::save($business, $party, $receipt, $rows, $lines, $project, $userId);

            return $receipt;
        });
    }

    /** All that was paid on an invoice becomes an advance, at the taka it was booked with. Called by Invoices::cancel, the client is locked. */
    public static function release(FreeInvoice $invoice, string $reason, string $userId): FreeReceipt
    {
        [$business, $party] = self::parties($invoice);
        [$invoice, $stand] = self::issued($invoice);
        $project = $invoice->project_id === null ? null : (string) $invoice->project_id;
        $last = FreeReceipt::query()->withoutGlobalScope('business')->standing()->whereHas('rows', fn ($q) => $q->where('invoice_id', $invoice->getKey()))->max('day');
        // Dated like the taking back itself: today, never before the money came.
        $day = max(CarbonImmutable::now('Asia/Dhaka')->toDateString(), substr((string) $last, 0, 10));
        $receipt = self::make($business, $party, FreeReceipt::RELEASE, $day, $invoice->currency, $stand['paid_minor'], (string) Str::uuid(), $userId, $reason)->forceFill(['project_id' => $project]);
        self::save($business, $party, $receipt, [
            ['invoice_id' => (string) $invoice->getKey(), 'lot_id' => null, 'project_id' => $project, 'minor' => -$stand['paid_minor'], 'paisa' => -$stand['paid_paisa'], 'value_paisa' => 0],
            ['invoice_id' => null, 'lot_id' => (string) $receipt->getKey(), 'project_id' => $project, 'minor' => $stand['paid_minor'], 'paisa' => $stand['paid_paisa'], 'value_paisa' => 0],
        ], [ClientBooks::line($business, ClientBooks::DUE, 'debit', $stand['paid_paisa'], $project), ClientBooks::line($business, ClientBooks::ADVANCE, 'credit', $stand['paid_paisa'], $project)], $project, $userId);

        return $receipt;
    }

    /**
     * An advance goes back to the client: out of a wallet (at what that money
     * stands there in the books) or an account (the taka that left, typed).
     *
     * @param  array{form_key: string, day: string, currency: string, minor: int, wallet_id?: ?string, account_id?: ?string, paid_paisa?: int, among?: ?list<string>, note?: ?string}  $data  among as in use()
     *
     * @throws FreeException no_advance, more_than_advance, before_advance, account, paid
     */
    public static function refund(Business $business, Party $party, array $data, string $userId): FreeReceipt
    {
        return ClientBooks::once((string) $business->getKey(), (string) $party->getKey(), FreeReceipt::class, $data['form_key'], function (string $key) use ($business, $party, $data, $userId) {
            $currency = strtoupper((string) $data['currency']);
            $minor = (int) $data['minor'];
            $lots = self::among(self::lots($business, $party, $currency), $data);
            $left = (int) $lots->sum('left_minor');
            $left > 0 || throw ClientBooks::no('no_advance', [], 'minor');
            $minor > 0 || throw ClientBooks::no('amount', [], 'minor');
            $minor <= $left || throw ClientBooks::no('more_than_advance', ['amount' => Fx::show($left, $currency)], 'minor');
            $wallet = blank($data['wallet_id'] ?? null) ? null : self::wallet($business, $currency, (string) $data['wallet_id']);
            $paid = match (true) {
                $wallet !== null => Wallets::worth($wallet, $minor, $data['day'], field: 'minor'),
                $currency === Fx::TAKA => $minor,
                default => (int) ($data['paid_paisa'] ?? 0),
            };
            $paid > 0 || throw ClientBooks::no('paid', [], 'paid_paisa');

            [$rows, $worth, $lines] = self::fromLots($business, $lots, $minor, $data['day']);
            // What went back is less money that came for the project.
            $rows = self::spread($rows, -$minor, ['value_paisa' => -$paid]);
            $only = self::only($rows);
            array_push($lines, $wallet === null ? ClientBooks::money($data['account_id'] ?? null, 'credit', $paid) : ClientBooks::line($business, ClientBooks::WALLETS, 'credit', $paid, null, $wallet->label()), self::difference($business, $worth - $paid, $only));
            $receipt = self::make($business, $party, FreeReceipt::REFUND, $data['day'], $currency, $minor, $key, $userId, $data['note'] ?? null)
                ->forceFill(['project_id' => $only, 'got_paisa' => $paid, 'rate' => $currency === Fx::TAKA ? '1' : Fx::rate($paid, $minor), 'wallet_id' => $wallet?->getKey(), 'account_id' => $wallet === null ? $data['account_id'] : null]);
            $voucher = self::save($business, $party, $receipt, $rows, $lines, $only, $userId);
            $wallet !== null && Wallets::out($wallet, $minor, $paid, $voucher, ['kind' => 'refund', 'project_id' => $only, 'words' => $party->name]);

            return $receipt;
        });
    }

    /** The bank's paper of foreign money, also later. @param array{certificate_no?: ?string, certificate_on?: ?string, certificate_got?: bool} $data */
    public static function paper(FreeReceipt $receipt, array $data, string $userId): void
    {
        self::certify($receipt, $data, $userId);
        $receipt->save();
        Audit::record('service.freelance.receipt.paper', $receipt, summary: __('free_receipts.audit.paper', ['number' => $receipt->voucher?->number], 'bn'), business: (string) $receipt->business_id);
    }

    // ------------------------------------------------------------------ asked

    /** Advances with something left, the oldest first, each with left_minor and left_paisa. @return Collection<int, FreeReceipt> */
    public static function lots(Business $business, Party|string|null $party = null, ?string $currency = null): Collection
    {
        $party = $party instanceof Party ? (string) $party->getKey() : $party;
        $left = FreeReceiptRow::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereNotNull('lot_id')
            ->when($party !== null, fn ($q) => $q->whereHas('lot', fn ($l) => $l->where('party_id', $party)))->groupBy('lot_id')->havingRaw('SUM(minor) > 0')->selectRaw('lot_id, SUM(minor) AS minor, SUM(paisa) AS paisa')->toBase()->get()->keyBy('lot_id');

        return FreeReceipt::query()->withoutGlobalScope('business')->whereIn('id', $left->keys()->all())->when($currency !== null, fn ($q) => $q->where('currency', $currency))->with(['voucher', 'party', 'rows'])->orderBy('day')->orderBy('created_at')->orderBy('id')->get()
            ->each(fn (FreeReceipt $r) => $r->setAttribute('left_minor', (int) $left[(string) $r->getKey()]->minor)->setAttribute('left_paisa', (int) $left[(string) $r->getKey()]->paisa)
                ->setAttribute('lot_project_id', $r->rows->firstWhere('lot_id', $r->getKey())?->project_id)->syncOriginal());
    }

    public static function of(Voucher $voucher): ?FreeReceipt
    {
        return $voucher->voucher_type === 'free_receipt' ? FreeReceipt::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    /** Steps the member may see: none that touches a project he or she may not see. */
    public static function seen(Business $business): Builder
    {
        return FreeReceipt::query()->withoutGlobalScope('business')->where('free_receipts.business_id', $business->getKey())
            ->whereDoesntHave('rows', fn ($q) => $q->whereNotNull('project_id')->whereNotIn('project_id', Projects::seen($business)->select('free_projects.id')));
    }

    // ------------------------------------------------------------------ parts

    /** @param array<string, mixed> $data @return array{minor: int, rate: string, got: int, tax: int, fee: int, transfer: int} */
    private static function toWallet(string $currency, array $data, int $fee, int $transfer): array
    {
        // In taka it is enough to say what reached the wallet.
        $minor = (int) ($data['minor'] ?? ($currency === Fx::TAKA && ! empty($data['got_paisa']) ? $data['got_paisa'] + $fee + $transfer : 0));
        $minor > 0 || throw ClientBooks::no('amount', [], 'minor');
        (int) ($data['tax_paisa'] ?? 0) === 0 || throw ClientBooks::no('tax_wallet', [], 'tax_paisa');
        $net = $minor - $fee - $transfer;
        $net > 0 || throw ClientBooks::no('fees', ['amount' => Fx::show($minor, $currency)], 'fee_minor');
        $rate = ClientBooks::rate($currency, $data['rate'] ?? null);

        return ['minor' => $minor, 'rate' => $rate, 'got' => Fx::paisa($net, $rate), 'tax' => 0, 'fee' => Fx::paisa($fee, $rate), 'transfer' => Fx::paisa($transfer, $rate)];
    }

    /** @param array<string, mixed> $data @return array{minor: int, rate: string, got: int, tax: int, fee: int, transfer: int} */
    private static function toAccount(string $currency, array $data, int $fee, int $transfer): array
    {
        [$got, $tax] = [(int) ($data['got_paisa'] ?? 0), max(0, (int) ($data['tax_paisa'] ?? 0))];
        $got > 0 || throw ClientBooks::no('got', [], 'got_paisa');
        blank($data['account_id'] ?? null) && throw ClientBooks::no('account', [], 'account_id');

        if ($currency === Fx::TAKA) {
            $sum = $got + $tax + $fee + $transfer;
            $minor = (int) ($data['minor'] ?? $sum);
            $minor === $sum || throw ClientBooks::no('sum_differs', ['sum' => Money::show($sum), 'minor' => Money::show($minor)], 'minor');

            return ['minor' => $minor, 'rate' => '1', 'got' => $got, 'tax' => $tax, 'fee' => $fee, 'transfer' => $transfer];
        }

        $minor = (int) ($data['minor'] ?? 0);
        $minor > 0 || throw ClientBooks::no('amount', [], 'minor');
        $net = $minor - $fee - $transfer;
        $net > 0 || throw ClientBooks::no('fees', ['amount' => Fx::show($minor, $currency)], 'fee_minor');
        $rate = ClientBooks::rate($currency, Fx::rate($got + $tax, $net), 'got_paisa');

        return ['minor' => $minor, 'rate' => $rate, 'got' => $got, 'tax' => $tax, 'fee' => Fx::paisa($fee, $rate), 'transfer' => Fx::paisa($transfer, $rate)];
    }

    /** Which invoices a sum pays: those ticked, else the oldest first. @param array<string, mixed> $data @return list<array{invoice_id: string, lot_id: null, project_id: ?string, minor: int, paisa: int}> */
    private static function share(Business $business, Party $party, string $currency, int $minor, array $data): array
    {
        $open = Invoices::open($business, (string) $party->getKey(), $currency);
        $ids = array_values(array_filter((array) ($data['invoice_ids'] ?? [])));
        isset($data['among']) && $open = $open->filter(fn (FreeInvoice $i) => in_array((string) $i->getKey(), $data['among'], true));

        if ($ids !== []) {
            $open = $open->filter(fn (FreeInvoice $i) => in_array((string) $i->getKey(), $ids, true));
            $open->count() === count(array_unique($ids)) || throw ClientBooks::no('invoice_gone', [], 'invoice_ids');
        }

        $all = (int) $open->sum('due_minor');
        $all > 0 || ! empty($data['rest_ahead']) || throw ClientBooks::no('nothing_due', [], 'minor');
        $minor <= $all || ! empty($data['rest_ahead']) || throw ClientBooks::no('more_than_due_rest', ['amount' => Fx::show($all, $currency), 'rest' => Fx::show($minor - $all, $currency)], 'rest_ahead');
        $rows = [];

        foreach ($open as $invoice) {
            $take = min($minor, $invoice->due_minor);

            if ($take > 0) {
                self::notBefore($data['day'], $invoice->issued_on, 'before_invoice', ['invoice' => $invoice->label()]);
                $rows[] = ['invoice_id' => (string) $invoice->getKey(), 'lot_id' => null, 'project_id' => $invoice->project_id === null ? null : (string) $invoice->project_id, 'minor' => $take, 'paisa' => ClientBooks::share($invoice->due_paisa, $take, $invoice->due_minor)];
                $minor -= $take;
            }
        }

        self::partyOwes($business, $party, (int) array_sum(array_column($rows, 'paisa')), 'minor');

        return $rows;
    }

    /** Money taken on another page is on the client's account, not on an invoice: never more than the books say he owes. */
    private static function partyOwes(Business $business, Party $party, int $paisa, string $field): void
    {
        $owed = max(0, SalesBook::receivable((string) $business->getKey(), (string) $party->getKey()));
        $paisa <= $owed || throw ClientBooks::no('party_less', ['amount' => Money::show($owed)], $field);
    }

    /** Only the advances the member may see, when the page says which. @param Collection<int, FreeReceipt> $lots @param array<string, mixed> $data @return Collection<int, FreeReceipt> */
    private static function among(Collection $lots, array $data): Collection
    {
        return isset($data['among']) ? $lots->filter(fn (FreeReceipt $r) => in_array((string) $r->getKey(), $data['among'], true))->values() : $lots;
    }

    /** Takes so much out of advances, the oldest first. @param Collection<int, FreeReceipt> $lots @return array{0: list<array<string, mixed>>, 1: int, 2: list<array<string, mixed>|null>} rows, their taka, the lines of 2190 */
    private static function fromLots(Business $business, Collection $lots, int $minor, string $day): array
    {
        [$rows, $worth, $by] = [[], 0, []];

        foreach ($lots as $lot) {
            $take = min($minor, $lot->left_minor);

            if ($take <= 0) {
                break;
            }

            self::notBefore($day, $lot->day, 'before_advance', []);
            $paisa = ClientBooks::share($lot->left_paisa, $take, $lot->left_minor);
            $project = $lot->lot_project_id === null ? null : (string) $lot->lot_project_id;
            $rows[] = ['invoice_id' => null, 'lot_id' => (string) $lot->getKey(), 'project_id' => $project, 'minor' => -$take, 'paisa' => -$paisa, 'value_paisa' => 0];
            $by[$project ?? ''] = ($by[$project ?? ''] ?? 0) + $paisa;
            $worth += $paisa;
            $minor -= $take;
        }

        return [$rows, $worth, array_map(fn (string|int $id, int $paisa) => ClientBooks::line($business, ClientBooks::ADVANCE, 'debit', $paisa, $id === '' ? null : (string) $id), array_keys($by), $by)];
    }

    /** Shares sums of taka over the rows by their part of the money; the last one takes the rest, so nothing is left over. @param list<array<string, mixed>> $rows @param array<string, int> $sums @return list<array<string, mixed>> */
    private static function spread(array $rows, int $whole, array $sums): array
    {
        $sign = $whole < 0 ? -1 : 1;
        $whole = abs($whole);

        foreach ($rows as &$row) {
            $part = abs($row['minor']);

            foreach ($sums as $key => $sum) {
                $take = $sum === 0 ? 0 : ClientBooks::share(abs($sum), $part, $whole);
                $row[$key] = $sign * $take;
                $sums[$key] = $sign * (abs($sum) - $take);
            }

            $whole -= $part;
        }

        unset($row);

        return $rows;
    }

    /** The one project of the rows, or null when there are several or none. @param list<array<string, mixed>> $rows */
    private static function only(array $rows): ?string
    {
        $ids = array_unique(array_map(fn (array $r) => $r['project_id'] ?? '', $rows));

        return count($ids) === 1 && reset($ids) !== '' ? (string) reset($ids) : null;
    }

    /** More than the books said: gained; less: lost. @return array<string, mixed>|null */
    private static function difference(Business $business, int $paisa, ?string $projectId): ?array
    {
        return $paisa > 0 ? ClientBooks::line($business, ClientBooks::GAINED, 'credit', $paisa, $projectId) : ClientBooks::line($business, ClientBooks::LOST, 'debit', -$paisa, $projectId);
    }

    private static function make(Business $business, Party $party, string $kind, string $day, string $currency, int $minor, string $key, string $userId, ?string $note): FreeReceipt
    {
        $receipt = new FreeReceipt;

        return $receipt->forceFill(['id' => $receipt->newUniqueId(), 'business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'kind' => $kind, 'day' => $day, 'currency' => $currency, 'minor' => $minor, 'form_key' => $key, 'created_by' => $userId, 'note' => blank($note) ? null : mb_substr((string) $note, 0, 200)]);
    }

    /** @param list<array<string, mixed>> $rows @param list<array<string, mixed>|null> $lines */
    private static function save(Business $business, Party $party, FreeReceipt $receipt, array $rows, array $lines, ?string $project, string $userId): Voucher
    {
        $words = implode(', ', array_filter([$party->name, $receipt->isForeign() ? Fx::showFull($receipt->minor, $receipt->currency, 'bn') : null, $receipt->kind === FreeReceipt::PAYMENT ? null : $receipt->kindLabel('bn'), $receipt->note]));
        $voucher = ClientBooks::write($business, 'free_receipt', (string) $party->getKey(), $project, $receipt->day->toDateString(), $lines, $userId, $words, ['free_receipt_id' => (string) $receipt->getKey(), 'for' => $receipt->kind], (string) $receipt->form_key);
        $receipt->forceFill(['voucher_id' => $voucher->getKey()])->save();
        $receipt->setRelation('voucher', $voucher)->setRelation('party', $party);

        foreach ($rows as $row) {
            (new FreeReceiptRow)->forceFill(['business_id' => $business->getKey(), 'receipt_id' => $receipt->getKey()] + array_intersect_key($row, array_flip(['invoice_id', 'lot_id', 'project_id', 'minor', 'paisa', 'value_paisa'])))->save();
        }

        return $voucher;
    }

    /** @param array<string, mixed> $data */
    private static function certify(FreeReceipt $receipt, array $data, string $userId): void
    {
        $got = (bool) ($data['certificate_got'] ?? false);
        $receipt->forceFill(['certificate_no' => blank($data['certificate_no'] ?? null) ? null : $data['certificate_no'], 'certificate_on' => $data['certificate_on'] ?? null,
            'certificate_got_at' => $got ? ($receipt->certificate_got_at ?? now()) : null, 'certificate_got_by' => $got ? ($receipt->certificate_got_by ?? $userId) : null]);
    }

    /** Locked, of this business and in the client's money. */
    private static function wallet(Business $business, string $currency, string $id): FreeWallet
    {
        $wallet = FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->find($id) ?? throw ClientBooks::no('wallet', [], 'wallet_id');
        $wallet->currency === $currency || throw ClientBooks::no('wallet_currency', ['wallet' => $wallet->label(), 'currency' => $currency], 'wallet_id');

        return Wallets::lock($wallet);
    }

    private static function project(Business $business, Party $party, ?string $id): ?FreeProject
    {
        return blank($id) ? null : FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->find($id) ?? throw ClientBooks::no('project', [], 'project_id');
    }

    /** @return array{0: Business, 1: Party} */
    private static function parties(FreeInvoice $invoice): array
    {
        return [Business::query()->findOrFail($invoice->business_id), Party::query()->withoutGlobalScope('business')->findOrFail($invoice->party_id)];
    }

    /** @return array{0: FreeInvoice, 1: array{paid_minor: int, paid_paisa: int, due_minor: int, due_paisa: int}} */
    private static function issued(FreeInvoice $invoice): array
    {
        $row = FreeInvoice::query()->withoutGlobalScope('business')->with('voucher')->findOrFail($invoice->getKey());
        $row->isIssued() || throw ClientBooks::no('not_issued');

        return [$row, Invoices::standing([$row])[(string) $row->getKey()]];
    }

    /** @param array<string, mixed> $values */
    private static function notBefore(string $day, \DateTimeInterface $first, string $reason, array $values): void
    {
        $day >= $first->format('Y-m-d') || throw ClientBooks::no($reason, $values + ['day' => Display::date($first)], 'day');
    }
}
