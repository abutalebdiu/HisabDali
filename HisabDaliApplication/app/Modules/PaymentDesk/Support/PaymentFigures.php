<?php

namespace App\Modules\PaymentDesk\Support;

use App\Modules\Disputes\Models\Dispute;
use App\Modules\GatewayRecon\Models\GatewayStatement;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\SafeDeals\Models\SafeDealPayout;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M24.08 All money of online payments at a glance, only read: what came and
 * went in a time, where it is now, and what waits for an admin. Sums come
 * straight from the payments, holds, refunds and payouts; pretend and
 * sandbox money is counted apart from real money, never together. Added by
 * hand (batch 16).
 */
final class PaymentFigures
{
    /** Kept money of sellers, and of safe deals between two people (M80.18, batch 48), which have papers of their own. */
    private const HOLDS = 'SELECT online_payment_id, state, amount_paisa, refund_paisa, fee_paisa, withheld_paisa, offset_paisa, released_paisa, release_from, sent_on FROM payment_holds
        UNION ALL SELECT online_payment_id, state, amount_paisa, refund_paisa, fee_paisa, 0, 0, released_paisa, release_from, sent_on FROM safe_deal_holds';

    /**
     * Each gateway in the time from..to (days in Dhaka): paid for orders, services (M81.09) and safe deals (M80.18), and for HisabDali itself, paid back, sent to sellers,
     * kept as commission and fee.
     *
     * @return Collection<int, object{gateway: string, sandbox: bool, n: int, orders: int, own: int, back: int, sent: int, kept: int}>
     */
    public static function flow(string $from, string $to): Collection
    {
        return collect(DB::select("
            WITH days AS (SELECT ?::date AS a, ?::date AS b),
            came AS (SELECT gateway, sandbox, count(*) AS n, coalesce(sum(received_paisa) FILTER (WHERE purpose IN ('order', 'service_bill', 'safe_deal')), 0) AS orders, coalesce(sum(received_paisa) FILTER (WHERE purpose NOT IN ('order', 'service_bill', 'safe_deal')), 0) AS own
                FROM online_payments, days WHERE state = 'paid' AND (paid_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Dhaka')::date BETWEEN a AND b GROUP BY gateway, sandbox),
            back AS (SELECT p.gateway, p.sandbox, sum(r.amount_paisa) AS back FROM payment_refunds r JOIN online_payments p ON p.id = r.online_payment_id, days WHERE r.state = 'done' AND r.sent_on BETWEEN a AND b GROUP BY p.gateway, p.sandbox),
            sent AS (SELECT p.gateway, p.sandbox, sum(h.released_paisa) AS sent, sum(h.withheld_paisa + h.fee_paisa + h.offset_paisa) AS kept FROM (".self::HOLDS.") h JOIN online_payments p ON p.id = h.online_payment_id, days
                WHERE h.state = 'released' AND h.sent_on BETWEEN a AND b GROUP BY p.gateway, p.sandbox)
            SELECT gateway, sandbox, coalesce(n, 0) AS n, coalesce(orders, 0) AS orders, coalesce(own, 0) AS own, coalesce(back, 0) AS back, coalesce(sent, 0) AS sent, coalesce(kept, 0) AS kept
            FROM came FULL JOIN back USING (gateway, sandbox) FULL JOIN sent USING (gateway, sandbox) ORDER BY sandbox, gateway", [$from, $to]))
            ->map(fn ($r) => (object) (['gateway' => $r->gateway, 'sandbox' => (bool) $r->sandbox] + array_map(intval(...), array_intersect_key((array) $r, array_flip(['n', 'orders', 'own', 'back', 'sent', 'kept'])))));
    }

    /**
     * What each company should still hold: for sellers, and for those who get it back.
     *
     * @return Collection<int, object{gateway: string, sandbox: bool, held: int, due: int, back: int, total: int}>
     */
    public static function now(): Collection
    {
        return collect(DB::select('
            WITH held AS (SELECT p.gateway, p.sandbox, sum(h.amount_paisa - h.refund_paisa) FILTER (WHERE h.release_from IS NULL OR h.release_from > now()) AS held, sum(h.amount_paisa - h.refund_paisa) FILTER (WHERE h.release_from <= now()) AS due
                FROM ('.self::HOLDS.") h JOIN online_payments p ON p.id = h.online_payment_id WHERE h.state = 'held' GROUP BY p.gateway, p.sandbox),
            back AS (SELECT p.gateway, p.sandbox, sum(r.amount_paisa) AS back FROM payment_refunds r JOIN online_payments p ON p.id = r.online_payment_id WHERE r.state <> 'done' GROUP BY p.gateway, p.sandbox)
            SELECT gateway, sandbox, coalesce(held, 0) AS held, coalesce(due, 0) AS due, coalesce(back, 0) AS back FROM held FULL JOIN back USING (gateway, sandbox) ORDER BY sandbox, gateway"))
            ->map(fn ($r) => (object) ['gateway' => $r->gateway, 'sandbox' => (bool) $r->sandbox, 'held' => (int) $r->held, 'due' => (int) $r->due, 'back' => (int) $r->back, 'total' => (int) $r->held + (int) $r->due + (int) $r->back]);
    }

    /**
     * What waits for an admin; only what is there.
     *
     * @return list<array{key: string, n: int, paisa: ?int, url: string, late: bool}>
     */
    public static function todo(): array
    {
        $out = [];
        $add = function (string $key, object $row, string $url, bool $late = false) use (&$out) {
            if ((int) $row->n > 0) {
                $out[] = ['key' => $key, 'n' => (int) $row->n, 'paisa' => isset($row->paisa) ? (int) $row->paisa : null, 'url' => $url, 'late' => $late];
            }
        };
        $refunds = fn () => PaymentRefund::query()->toBase()->selectRaw('count(*) as n, coalesce(sum(amount_paisa), 0) as paisa');
        $payouts = fn (string $state) => SellerPayout::query()->where('state', $state)->toBase()->selectRaw('count(*) as n, coalesce(sum(net_paisa), 0) as paisa')->first();

        $add('review', OnlinePayment::query()->where('state', OnlinePayment::REVIEW)->toBase()->selectRaw('count(*) as n, coalesce(sum(received_paisa), 0) as paisa')->first(), route('admin.online_payments.index', ['show' => 'review']));
        $add('refund_late', $refunds()->whereIn('state', PaymentRefund::OPEN)->where('due_by', '<', now())->first(), route('admin.online_payments.refunds'), true);
        $add('refund_due', $refunds()->whereIn('state', PaymentRefund::OPEN)->where('due_by', '>=', now())->first(), route('admin.online_payments.refunds'));
        $add('accounts', SellerPayoutAccount::query()->where('state', SellerPayoutAccount::WAITING)->toBase()->selectRaw('count(*) as n')->first(), route('admin.seller_payouts.accounts'));
        $add('payout_draft', $payouts(SellerPayout::DRAFT), route('admin.seller_payouts.index', ['show' => 'draft']));
        $add('payout_approved', $payouts(SellerPayout::APPROVED), route('admin.seller_payouts.index', ['show' => 'approved']));
        $add('safe_deals', SafeDealPayout::query()->where('state', '!=', SafeDealPayout::SENT)->toBase()->selectRaw('count(*) as n, coalesce(sum(net_paisa), 0) as paisa')->first(), route('admin.safe_deals.index', ['show' => 'pay']));
        $add('statements', GatewayStatement::query()->where('state', GatewayStatement::OPEN)->toBase()->selectRaw('count(*) as n')->first(), route('admin.gateway_statements.index'));
        $add('disputes', Dispute::query()->where('state', Dispute::PAYING)->whereNotNull('late_at')->toBase()->selectRaw('count(*) as n')->first(), route('admin.disputes.index'), true);

        return $out;
    }

    /** The last day each company's statement was compared to, and whether anything was paid by it after that. @return array<string, array{to: ?Carbon, days: int}> gateways that are on */
    public static function compared(): array
    {
        $last = GatewayStatement::query()->where('state', GatewayStatement::CLOSED)->groupBy('gateway')->selectRaw('gateway, max(to_on) as t')->pluck('t', 'gateway');
        $out = [];

        foreach (PaymentGateway::query()->where(fn ($q) => $q->where('enabled', true)->orWhere('fees_enabled', true))->orderBy('key')->pluck('key') as $key) {
            $to = isset($last[$key]) ? Carbon::parse($last[$key], 'Asia/Dhaka') : null;
            $first = $to === null ? OnlinePayment::query()->where('gateway', $key)->where('state', 'paid')->min('paid_at') : null;
            $since = $to ?? ($first === null ? null : Carbon::parse($first, 'UTC')->timezone('Asia/Dhaka'));
            $out[$key] = ['to' => $to, 'days' => $since === null ? 0 : (int) $since->copy()->startOfDay()->diffInDays(now('Asia/Dhaka')->startOfDay())];
        }

        return $out;
    }

    /**
     * Day by day, for the table and the file.
     *
     * @return Collection<int, object{day: string, n: int, paid: int, back: int, sent: int, kept: int}>
     */
    public static function days(string $from, string $to, bool $sandbox): Collection
    {
        return collect(DB::select("
            SELECT d::date::text AS day,
                (SELECT count(*) FROM online_payments WHERE state = 'paid' AND sandbox = s AND (paid_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Dhaka')::date = d::date) AS n,
                (SELECT coalesce(sum(received_paisa), 0) FROM online_payments WHERE state = 'paid' AND sandbox = s AND (paid_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Dhaka')::date = d::date) AS paid,
                (SELECT coalesce(sum(r.amount_paisa), 0) FROM payment_refunds r JOIN online_payments p ON p.id = r.online_payment_id WHERE r.state = 'done' AND p.sandbox = s AND r.sent_on = d::date) AS back,
                (SELECT coalesce(sum(h.released_paisa), 0) FROM (".self::HOLDS.") h JOIN online_payments p ON p.id = h.online_payment_id WHERE h.state = 'released' AND p.sandbox = s AND h.sent_on = d::date) AS sent,
                (SELECT coalesce(sum(h.withheld_paisa + h.fee_paisa + h.offset_paisa), 0) FROM (".self::HOLDS.") h JOIN online_payments p ON p.id = h.online_payment_id WHERE h.state = 'released' AND p.sandbox = s AND h.sent_on = d::date) AS kept
            FROM generate_series(?::date, ?::date, interval '1 day') AS d, (SELECT ?::boolean AS s) AS w ORDER BY d DESC", [$from, $to, $sandbox ? 'true' : 'false']))
            ->map(fn ($r) => (object) (['day' => $r->day] + array_map(intval(...), array_diff_key((array) $r, ['day' => 1]))))
            ->filter(fn ($r) => $r->n + $r->back + $r->sent + $r->kept > 0)->values();
    }
}
