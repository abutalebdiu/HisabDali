<?php

namespace App\Modules\GatewayRecon\Support;

use App\Modules\GatewayRecon\Models\GatewayStatement;
use App\Modules\GatewayRecon\Models\GatewayStatementLine as Line;
use App\Modules\Imports\Support\ImportException;
use App\Modules\Imports\Support\SheetReader;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\SafeDeals\Models\SafeDealPayout;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M18.06 The money the payment company says went through against ours, both
 * ways: a line of theirs without an entry, with another sum, or for a
 * payment we do not have as paid; and an entry of ours that is not in their
 * file. It changes nothing in the payments: what is wrong is put right on
 * the payment's or refund's own page, and look() compares again. A
 * statement can be closed when every difference has a note. The only place
 * that writes gateway_statements. Added by hand (batch 16).
 */
final class GatewayStatements
{
    /** @param array<string, int> $columns column => its place counted from 1 @throws StatementException */
    public static function make(string $gateway, string $from, string $to, UploadedFile $file, array $columns, ?string $adminId): GatewayStatement
    {
        try {
            $rows = SheetReader::raw((string) $file->getRealPath(), strtolower($file->getClientOriginalExtension()), (int) config('hisabdali.gateway_recon.max_rows', 10000));
        } catch (ImportException $e) {
            throw new StatementException('file', ['why' => $e->getMessage()]);
        }

        $read = $rows === [] ? throw new StatementException('empty') : StatementColumns::read($rows, $columns);

        if ($read['lines'] === []) {
            throw new StatementException('empty');
        }

        return DB::transaction(function () use ($gateway, $from, $to, $file, $read, $adminId) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['gateway_statements.'.$gateway]);

            // Two statements of the same days would show everything twice.
            if (GatewayStatement::query()->where('gateway', $gateway)->where('from_on', '<=', $to)->where('to_on', '>=', $from)->exists()) {
                throw new StatementException('overlap', [], 'from_on');
            }

            $row = new GatewayStatement;
            $row->forceFill(['gateway' => $gateway, 'from_on' => $from, 'to_on' => $to, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'left_out' => array_slice($read['left'], 0, 200), 'made_by' => $adminId])->save();

            foreach ($read['lines'] as $line) {
                (new Line)->forceFill($line + ['gateway_statement_id' => $row->getKey(), 'result' => 'unknown'])->save();
            }

            self::compare($row);
            Audit::record('platform.gateway_statement.made', $row, summary: __('gateway_statement.audit.made', ['name' => $row->auditLabel()], 'bn'), meta: ['lines' => count($read['lines']), 'left_out' => count($read['left'])], business: false);

            return $row;
        });
    }

    /** Compare again: something was put right meanwhile. Notes stay. @throws StatementException closed */
    public static function look(GatewayStatement $statement): GatewayStatement
    {
        return DB::transaction(function () use ($statement) {
            $row = self::open($statement);
            self::compare($row);

            return $row;
        });
    }

    /** @throws StatementException closed */
    public static function note(GatewayStatement $statement, string $lineId, string $note, ?string $adminId): void
    {
        DB::transaction(function () use ($statement, $lineId, $note, $adminId) {
            $row = self::open($statement);
            $row->lines()->whereKey($lineId)->firstOrFail()->forceFill(['note' => $note, 'noted_by' => $adminId])->save();
        });
    }

    /** @param string|null $note needed when something of ours is not in the file, or rows could not be read @throws StatementException closed, open_lines, note */
    public static function close(GatewayStatement $statement, ?string $note, ?string $adminId): GatewayStatement
    {
        return DB::transaction(function () use ($statement, $note, $adminId) {
            $row = self::open($statement);
            self::compare($row);
            $sums = self::sums($row);

            if ($row->lines()->where('result', '!=', Line::OK)->whereNull('note')->exists()) {
                throw new StatementException('open_lines', [], 'note');
            }

            if (blank($note) && ($sums['missing']['n'] > 0 || $row->left_out !== [])) {
                throw new StatementException('note', [], 'note');
            }

            $row->forceFill(['state' => GatewayStatement::CLOSED, 'closed_at' => now(), 'closed_by' => $adminId, 'note' => $note, 'sheet' => $sums])->save();
            Audit::record('platform.gateway_statement.closed', $row, summary: __('gateway_statement.audit.closed', ['name' => $row->auditLabel()], 'bn'), meta: array_filter(['note' => $note, 'missing' => $sums['missing']['n']]), business: false);

            return $row;
        });
    }

    /** The wrong file, or it has to be done again. @throws StatementException */
    public static function remove(GatewayStatement $statement, string $reason, ?string $adminId): void
    {
        DB::transaction(function () use ($statement, $reason) {
            $row = self::open($statement);
            Audit::record('platform.gateway_statement.removed', $row, summary: __('gateway_statement.audit.removed', ['name' => $row->auditLabel()], 'bn'), meta: ['reason' => $reason], business: false);
            $row->delete();
        });
    }

    /**
     * Ours of those days that no line of theirs has: [kind, number, url name and key, day, paisa, txn].
     *
     * @return Collection<int, array{kind: string, number: string, day: string, paisa: int, txn: ?string, url: string}>
     */
    public static function missing(GatewayStatement $statement): Collection
    {
        // The days are of Dhaka, the times in the table UTC: before 6 in the morning the date differs (found in batch 18).
        $from = Carbon::parse($statement->from_on->toDateString(), 'Asia/Dhaka')->startOfDay()->utc();
        $to = Carbon::parse($statement->to_on->toDateString(), 'Asia/Dhaka')->endOfDay()->utc();
        $sandbox = Gateways::row($statement->gateway)->sandbox;
        $has = fn (string $column) => fn ($q) => $q->select($column)->from('gateway_statement_lines')->where('gateway_statement_id', $statement->getKey())->whereNotNull($column);
        // Money that came and was not accepted is there as well: refused ones have a sum received.
        $payments = OnlinePayment::query()->where('gateway', $statement->gateway)->where('sandbox', $sandbox)->whereNotNull('received_paisa')->whereRaw('coalesce(paid_at, closed_at, checked_at) between ? and ?', [$from, $to])
            ->whereNotIn('id', $has('online_payment_id'))->orderBy('created_at')->get()
            ->map(fn (OnlinePayment $p) => ['kind' => 'payment', 'number' => $p->number, 'day' => ($p->paid_at ?? $p->closed_at ?? $p->checked_at)->copy()->timezone('Asia/Dhaka')->toDateString(), 'paisa' => (int) $p->received_paisa, 'txn' => $p->txn_id, 'url' => route('admin.online_payments.show', $p->number)]);
        $refunds = PaymentRefund::query()->where('state', PaymentRefund::DONE)->whereBetween('sent_on', [$statement->from_on->toDateString(), $statement->to_on->toDateString()])
            ->whereHas('payment', fn ($q) => $q->where('gateway', $statement->gateway)->where('sandbox', $sandbox))->whereNotIn('id', $has('payment_refund_id'))->with('payment')->orderBy('created_at')->get()
            ->map(fn (PaymentRefund $r) => ['kind' => 'refund', 'number' => (string) $r->payment->number, 'day' => $r->sent_on->toDateString(), 'paisa' => -$r->amount_paisa, 'txn' => $r->reference, 'url' => route('admin.online_payments.show', $r->payment->number)]);

        return $payments->concat($refunds)->sortBy('day')->values();
    }

    /** @return array<string, array{n: int, paisa: int}> payments, refunds, other, fee, fee_expected, problems, missing */
    public static function sums(GatewayStatement $statement): array
    {
        $lines = $statement->lines()->get();
        $sum = fn (Collection $c, string $key = 'amount_paisa') => ['n' => $c->count(), 'paisa' => (int) $c->sum($key)];
        $missing = self::missing($statement);
        $came = $lines->where('kind', 'payment');

        return [
            'payments' => $sum($came), 'refunds' => $sum($lines->where('kind', 'refund')), 'payouts' => $sum($lines->where('kind', 'payout')), 'other' => $sum($lines->whereNull('kind')),
            'fee' => $sum($lines->whereNotNull('fee_paisa'), 'fee_paisa'),
            // What the agreement's percent gives for the lines that say a fee.
            'fee_expected' => ['n' => $came->count(), 'paisa' => (int) $came->whereNotNull('fee_paisa')->sum(fn (Line $l) => Num::mulDiv(abs($l->amount_paisa), Gateways::row($statement->gateway)->fee_bp, 10000))],
            'problems' => $sum($lines->whereIn('result', Line::PROBLEMS)),
            'missing' => ['n' => $missing->count(), 'paisa' => (int) $missing->sum('paisa')],
        ];
    }

    // -------------------------------------------------------------- inside

    private static function open(GatewayStatement $statement): GatewayStatement
    {
        $row = GatewayStatement::query()->lockForUpdate()->findOrFail($statement->getKey());

        return $row->isOpen() ? $row : throw new StatementException('closed');
    }

    private static function compare(GatewayStatement $statement): void
    {
        $seen = [];

        foreach ($statement->lines()->get() as $line) {
            [$kind, $row, $ours, $result] = self::match($statement->gateway, $line);
            $key = $row === null ? null : $kind.$row->getKey();

            if ($key !== null && isset($seen[$key])) {
                $result = 'twice';
            }

            $seen[$key ?? ''] = true;
            $line->forceFill([
                'kind' => $kind, 'result' => $result, 'ours_paisa' => $ours,
                'online_payment_id' => $kind === 'payment' ? $row->getKey() : null, 'payment_refund_id' => $kind === 'refund' ? $row->getKey() : null, 'seller_payout_id' => $row instanceof SellerPayout ? $row->getKey() : null, 'safe_deal_payout_id' => $row instanceof SafeDealPayout ? $row->getKey() : null,
            ])->save();
        }
    }

    /** @return array{0: ?string, 1: ?\Illuminate\Database\Eloquent\Model, 2: ?int, 3: string} */
    private static function match(string $gateway, Line $line): array
    {
        $refund = PaymentRefund::query()->whereHas('payment', fn ($q) => $q->where('gateway', $gateway))->where(fn ($q) => $q->where('reference', $line->txn)->orWhere('gateway_ref', $line->txn))->first();

        // Some companies write a refund with the number of the payment it belongs to.
        if ($refund === null && $line->amount_paisa < 0) {
            $refund = PaymentRefund::query()->whereHas('payment', fn ($q) => $q->where('gateway', $gateway)->where(fn ($w) => $w->where('txn_id', $line->txn)->orWhere('number', $line->txn)))
                ->orderByRaw('(amount_paisa = ?) desc', [abs($line->amount_paisa)])->orderBy('created_at')->first();
        }

        if ($refund !== null) {
            return ['refund', $refund, -$refund->amount_paisa, match (true) {
                $refund->state !== PaymentRefund::DONE => 'state', $refund->amount_paisa !== abs($line->amount_paisa) => 'amount', default => Line::OK
            }];
        }

        $payment = OnlinePayment::query()->where('gateway', $gateway)->where(fn ($q) => $q->where('txn_id', $line->txn)->orWhere('number', $line->txn))->orderByRaw('(txn_id = ?) desc nulls last', [$line->txn])->first();

        if ($payment !== null) {
            return ['payment', $payment, $payment->received_paisa, match (true) {
                ! $payment->isPaid() => 'state', (int) $payment->received_paisa !== $line->amount_paisa => 'amount', default => Line::OK
            }];
        }

        $payout = $line->amount_paisa < 0 ? SellerPayout::query()->where('gateway', $gateway)->where('state', SellerPayout::SENT)->where(fn ($q) => $q->where('reference', $line->txn)->orWhere('number', $line->txn))->first() : null;

        if ($payout !== null) {
            return ['payout', $payout, -$payout->net_paisa, $payout->net_paisa === -$line->amount_paisa ? Line::OK : 'amount'];
        }

        // M80.18 (batch 48): sent to the seller of a safe deal.
        $payout = $line->amount_paisa < 0 ? SafeDealPayout::query()->where('state', SafeDealPayout::SENT)->where(fn ($q) => $q->where('reference', $line->txn)->orWhereHas('deal', fn ($d) => $d->where('number', $line->txn)))
            ->whereHas('deal.hold.payment', fn ($q) => $q->where('gateway', $gateway))->first() : null;

        if ($payout !== null) {
            return ['payout', $payout, -$payout->net_paisa, $payout->net_paisa === -$line->amount_paisa ? Line::OK : 'amount'];
        }

        return [null, null, null, 'unknown'];
    }
}
