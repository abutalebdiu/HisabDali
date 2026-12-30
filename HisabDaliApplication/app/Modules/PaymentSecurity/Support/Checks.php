<?php

namespace App\Modules\PaymentSecurity\Support;

use App\Models\AdminMfa;
use App\Models\PlatformAdmin;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\SystemHealth\Support\BackupRuns;
use App\Modules\SystemHealth\Support\HealthSettings;
use App\Modules\SystemHealth\Support\Heartbeat;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Modules\SystemHealth\Support\RestoreTests;
use App\Support\Access\PlatformRoles;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * M26.09 The checks the server makes by itself. Each gives findings
 * {key, gateway, must, ok, values}; the words (title, what is wrong, how to
 * put it right) are in lang payment_security.checks.<key>. Nothing here
 * writes, calls a payment company, or puts a key or a secret into what it
 * found: only names of settings, tables, files and numbers of payments.
 * Added by hand (batch 16).
 */
final class Checks
{
    /** Constraints and unique indexes that keep money from being counted twice or wrongly. */
    public const GUARDS = [
        'online_payments' => ['online_payments_number_unique', 'online_payments_gateway_txn_id_unique', 'online_payments_state_check', 'online_payments_amount_check', 'online_payments_paid_check', 'online_payments_purpose_check'],
        'payment_gateways' => ['payment_gateways_key_unique', 'payment_gateways_figures_check', 'payment_gateways_settle_check'],
        'payment_holds' => ['payment_holds_seller_order_id_unique', 'payment_holds_state_check', 'payment_holds_figures_check', 'payment_holds_released_check', 'payment_holds_service_bill_id_unique', 'payment_holds_one_check'],
        'service_bill_payments' => ['service_bill_payments_check', 'service_bill_payments_online_once'],
        'payment_refunds' => ['payment_refunds_check'],
        'invoice_payments' => ['invoice_payments_method_txn_id_unique', 'invoice_payments_online_payment_id_unique', 'invoice_payments_amount_check', 'invoice_payments_one_open'],
        'payment_claims' => ['payment_claims_method_txn_id_unique', 'payment_claims_online_payment_id_unique', 'payment_claims_amount_check', 'payment_claims_one_open_per_order'],
        'ai_credit_payments' => ['ai_credit_payments_method_txn_id_unique', 'ai_credit_payments_online_payment_id_unique', 'ai_credit_payments_amount_check', 'ai_credit_payments_one_open_per_order'],
        'seller_accounts' => ['seller_accounts_business_id_unique'],
        'seller_ledger_entries' => ['seller_ledger_entries_business_id_entry_no_unique', 'seller_ledger_entries_kind_check', 'seller_ledger_entries_sign_check', 'seller_ledger_entries_once_order', 'seller_ledger_entries_once_return', 'seller_ledger_entries_once_payment'],
        'safe_deals' => ['safe_deals_number_unique', 'safe_deals_state_check', 'safe_deals_figures_check', 'safe_deals_one_ad'],
        'safe_deal_holds' => ['safe_deal_holds_safe_deal_id_unique', 'safe_deal_holds_online_payment_id_unique', 'safe_deal_holds_check'],
        'safe_deal_payouts' => ['safe_deal_payouts_safe_deal_id_unique', 'safe_deal_payouts_check'],
        'gateway_statement_lines' => ['gateway_statement_lines_check'],
        'seller_payout_accounts' => ['seller_payout_accounts_check', 'seller_payout_accounts_one_approved'],
        'seller_payouts' => ['seller_payouts_number_unique', 'seller_payouts_state_check', 'seller_payouts_sum_check', 'seller_payouts_one_open'],
    ];

    /** Routes an outsider can call often: they must have a brake. */
    public const BRAKED = ['shop.pay.back', 'shop.pay.notify', 'shop.order.pay', 'panel.subscription.invoices.online', 'panel.sms_purchases.online', 'panel.ai_credits.online', 'services.booking.pay', 'account.safe_deals.pay'];

    /** Only these may be called without the form's own token: the payment company calls them. */
    public const NO_TOKEN = ['shop.pay.back', 'shop.pay.notify'];

    /** @param Collection<int, PaymentGateway> $scope @return list<array{key: string, gateway: ?string, must: bool, ok: bool, values: array<string, mixed>}> */
    public static function all(Collection $scope): array
    {
        $out = [
            self::found('env', true, app()->isProduction(), ['list' => [(string) app()->environment()]]),
            self::found('debug', true, ! config('app.debug')),
            self::found('log_level', false, ! in_array(config('logging.channels.'.(string) (config('logging.channels.stack.channels')[0] ?? 'single').'.level'), ['debug'], true)),
            self::found('address', true, self::isHttps((string) config('app.url'))),
            self::attempt('cookies', true, self::cookies(...)),
            self::attempt('app_key', true, self::appKey(...)),
            self::found('set_up', true, $scope->isNotEmpty()),
            self::attempt('keys_encrypted', true, fn () => self::keysEncrypted($scope)),
            self::attempt('keys_elsewhere', true, fn () => self::keysElsewhere($scope)),
            self::attempt('test_gateway', true, self::testGateway(...)),
            self::attempt('admins', true, self::admins(...)),
            self::attempt('scheduler', true, self::scheduler(...)),
            self::attempt('backup', true, self::backup(...)),
            self::attempt('restore', false, fn () => [RestoreTests::lastPassed(['monthly_auto', 'dr_drill', 'incident_restore'])?->finished_at?->gt(now()->subDays((int) MonitorSettings::get('backup_restore_test_max_age_days'))) ?? false, []]),
            self::attempt('throttle', true, self::throttle(...)),
            self::attempt('constraints', true, self::constraints(...)),
            self::attempt('stuck', true, self::stuck(...)),
            self::attempt('sums', true, self::sums(...)),
        ];

        foreach ($scope as $gateway) {
            $out[] = self::found('sandbox_off', true, ! $gateway->sandbox, [], $gateway->key);
            $out[] = self::found('live_address', true, self::isHttps((string) OnlinePaymentSettings::get('urls.'.$gateway->key.'.live')), [], $gateway->key);
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    public static function found(string $key, bool $must, bool $ok, array $values = [], ?string $gateway = null): array
    {
        return ['key' => $key, 'gateway' => $gateway, 'must' => $must, 'ok' => $ok, 'values' => $ok ? array_intersect_key($values, ['day' => 1]) : $values];
    }

    /** What was not seen here in the company's sandbox: paid, failed, cancelled, refund. @return list<string> */
    public static function missingTries(string $gateway): array
    {
        $states = OnlinePayment::query()->where('gateway', $gateway)->where('sandbox', true)->whereIn('state', [OnlinePayment::PAID, OnlinePayment::FAILED, OnlinePayment::CANCELLED])->distinct()->pluck('state')->all();
        $refund = PaymentRefund::query()->where('state', PaymentRefund::DONE)->whereHas('payment', fn ($q) => $q->where('gateway', $gateway)->where('sandbox', true))->exists();

        return array_values(array_diff([OnlinePayment::PAID, OnlinePayment::FAILED, OnlinePayment::CANCELLED, 'refund'], $states, $refund ? ['refund'] : []));
    }

    // -------------------------------------------------------------- inside

    /** A check that breaks is a check that is not right. @param Closure(): array{0: bool, 1: array<string, mixed>} $check */
    private static function attempt(string $key, bool $must, Closure $check): array
    {
        try {
            // Its own savepoint: one that fails must not spoil the next.
            [$ok, $values] = DB::transaction($check);
        } catch (Throwable $e) {
            [$ok, $values] = [false, ['list' => [class_basename($e)]]];
        }

        return self::found($key, $must, $ok, $values);
    }

    private static function isHttps(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return str_starts_with($url, 'https://') && $host !== '' && $host !== 'localhost' && ! filter_var($host, FILTER_VALIDATE_IP);
    }

    private static function cookies(): array
    {
        $bad = array_keys(array_filter([
            'SESSION_SECURE_COOKIE=true' => config('session.secure') !== true,
            'SESSION_HTTP_ONLY=true' => config('session.http_only') !== true,
            'SESSION_SAME_SITE=lax' => ! in_array(config('session.same_site'), ['lax', 'strict'], true),
        ]));

        return [$bad === [], ['list' => $bad]];
    }

    private static function appKey(): array
    {
        $key = (string) config('app.key');
        $key = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;

        return [mb_strlen($key, '8bit') === 32 && count(array_unique(str_split($key))) > 8, []];
    }

    /** What is in the table can only be read with the app's key. */
    private static function keysEncrypted(Collection $scope): array
    {
        $bad = [];

        foreach ($scope as $gateway) {
            $raw = (string) $gateway->getRawOriginal('credentials');

            try {
                $keys = (array) $gateway->credentials;
                $open = $raw !== '' && (is_array(json_decode($raw, true)) || array_filter($keys, fn ($v) => is_string($v) && mb_strlen($v) > 3 && str_contains($raw, $v)) !== []);
            } catch (Throwable) {
                $open = true;
            }

            if ($open) {
                $bad[] = $gateway->label();
            }
        }

        return [$bad === [], ['list' => $bad]];
    }

    /** No key of a payment company in the settings file or a log. Says which key and which file, never the key. */
    private static function keysElsewhere(Collection $scope): array
    {
        $secrets = [];

        foreach ($scope as $gateway) {
            foreach ((array) $gateway->credentials as $field => $value) {
                // Of a key file one long line is enough; a number of a few letters would be found everywhere.
                $line = collect(preg_split('/\s+/', (string) $value))->sortByDesc(fn ($l) => strlen($l))->first();

                if (strlen((string) $line) >= 8) {
                    $secrets[$gateway->key.' '.$field] = substr((string) $line, 0, 200);
                }
            }
        }

        $places = (array) (SecuritySettings::get('scan') ?? [base_path('.env'), storage_path('logs/*.log')]);
        $files = collect($places)->flatMap(fn (string $p) => glob($p) ?: [])->filter(fn (string $f) => is_file($f) && is_readable($f))
            ->sortByDesc(fn (string $f) => filemtime($f))->take(30);
        $bad = [];

        foreach ($secrets === [] ? [] : $files as $file) {
            foreach (self::pieces($file) as $piece) {
                foreach ($secrets as $name => $secret) {
                    if (str_contains($piece, $secret) || str_contains($piece, trim((string) json_encode($secret), '"'))) {
                        $bad[$name.' ('.basename($file).')'] = true;
                    }
                }
            }
        }

        return [$bad === [], ['list' => array_keys($bad)]];
    }

    /** The end of a file, a megabyte at a time; a key on the border is seen in one of two pieces. */
    private static function pieces(string $file): \Generator
    {
        $in = @fopen($file, 'rb');

        if ($in === false) {
            return;
        }

        $size = (int) filesize($file);
        fseek($in, max(0, $size - (int) SecuritySettings::get('scan_mb') * 1048576));
        $rest = '';

        while (! feof($in)) {
            $piece = $rest.(string) fread($in, 1048576);
            yield $piece;
            $rest = substr($piece, -400);
        }

        fclose($in);
    }

    private static function testGateway(): array
    {
        $on = PaymentGateway::query()->where('key', Gateways::TEST)->where(fn ($q) => $q->where('enabled', true)->orWhere('fees_enabled', true))->exists();
        $bad = array_keys(array_filter(['HISAB_TEST_GATEWAY=false' => (bool) OnlinePaymentSettings::get('test_gateway'), 'payment_gateways: '.Gateways::TEST => $on]));

        return [$bad === [], ['list' => $bad]];
    }

    /** Admin permissions with which money is moved or let go. @return list<string> */
    public static function moneyKeys(): array
    {
        return array_values(array_filter(array_keys(PlatformRoles::keys()),
            fn (string $k) => preg_match('/^admin\.(online_payment|payment_\w+|seller_payout|payout|gateway_\w+|commission|billing|dispute)\.(?!view$)\w+$/', $k) === 1));
    }

    private static function admins(): array
    {
        $roles = array_unique(array_merge(...array_map(fn (string $k) => PlatformRoles::rolesFor($k), self::moneyKeys())));
        $settle = PlatformRoles::rolesFor('admin.online_payment.settle');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->orderBy('name')->get()->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== []);
        $safe = AdminMfa::query()->whereIn('user_id', $admins->pluck('user_id'))->whereNotNull('confirmed_at')->pluck('user_id')->map(fn ($id) => (string) $id)->all();
        $without = $admins->reject(fn (PlatformAdmin $a) => in_array((string) $a->user_id, $safe, true));
        $good = $admins->filter(fn (PlatformAdmin $a) => in_array((string) $a->user_id, $safe, true) && array_intersect((array) $a->roles, $settle) !== [])->count();

        return [$without->isEmpty() && $good >= (int) SecuritySettings::get('min_admins'), ['list' => $without->pluck('name')->map(fn ($n) => (string) $n)->values()->all(), 'count' => $good, 'need' => (int) SecuritySettings::get('min_admins')]];
    }

    private static function scheduler(): array
    {
        $age = Heartbeat::age('scheduler');

        return [$age !== null && $age <= (int) HealthSettings::get('evaluator_stale_seconds'), []];
    }

    private static function backup(): array
    {
        $age = BackupRuns::status()['base_age_s'];
        $most = (float) MonitorSettings::get('backup_base_max_age_hours');

        return [$age !== null && $age <= $most * 3600, ['hours' => (int) $most]];
    }

    private static function throttle(): array
    {
        // On the command line nobody has told the router yet which middleware there is.
        app(Kernel::class);
        $bad = [];

        foreach (self::BRAKED as $name) {
            $route = Route::getRoutes()->getByName($name);

            if ($route !== null && array_filter(app('router')->gatherRouteMiddleware($route), fn ($m) => is_string($m) && (str_contains($m, 'ThrottleRequests') || str_contains($m, 'ThrottleEachPage'))) === []) {
                $bad[] = $name;
            }
        }

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (preg_match('/(^shop\.|pay|gateway|payout|refund)/', $name) && array_diff($route->methods(), ['GET', 'HEAD']) !== [] && ! in_array($name, self::NO_TOKEN, true) && str_contains(implode(' ', $route->gatherMiddleware()), 'web')
                && array_filter(app('router')->gatherRouteMiddleware($route), fn ($m) => is_string($m) && preg_match('/PreventRequestForgery|VerifyCsrfToken|ValidateCsrfToken/', $m)) === []) {
                $bad[] = $name.' (CSRF)';
            }
        }

        return [$bad === [], ['list' => $bad]];
    }

    private static function constraints(): array
    {
        $there = collect(DB::select("SELECT conrelid::regclass::text AS t, conname AS n FROM pg_constraint WHERE connamespace = current_schema()::regnamespace AND contype IN ('u', 'c', 'p')"))
            ->merge(DB::select("SELECT i.tablename AS t, i.indexname AS n FROM pg_indexes i WHERE i.schemaname = current_schema() AND i.indexdef LIKE 'CREATE UNIQUE%'"))->map(fn ($r) => $r->t.'.'.$r->n)->flip();
        $bad = [];

        foreach (self::GUARDS as $table => $names) {
            foreach ($names as $name) {
                if (! $there->has($table.'.'.$name)) {
                    $bad[] = $name;
                }
            }
        }

        return [$bad === [], ['list' => $bad]];
    }

    private static function stuck(): array
    {
        $review = OnlinePayment::query()->where('state', OnlinePayment::REVIEW)->where('updated_at', '<', now()->subHours((int) SecuritySettings::get('review_hours')))->pluck('number');
        $waiting = OnlinePayment::query()->whereIn('state', [OnlinePayment::STARTED, OnlinePayment::WAITING])->where('created_at', '<', now()->subHours((int) OnlinePaymentSettings::get('check_hours') + 2))->pluck('number');
        $refunds = PaymentRefund::query()->whereIn('state', PaymentRefund::OPEN)->where('due_by', '<', now())->with('payment')->get()->map(fn (PaymentRefund $r) => (string) $r->payment?->number);
        $bad = $review->merge($waiting)->merge($refunds)->unique()->sort()->values();

        return [$bad->isEmpty(), ['list' => $bad->take(20)->all(), 'count' => $bad->count()]];
    }

    /**
     * Every paisa has one place:
     *  - of a paid order: what is held for sellers and what went back because it had no use make up what was paid;
     *  - of a bill of a service (M81.09): what is held for the provider is what the bill got, and the rest went back;
     *  - of a safe deal (M80.18): kept for it, or all back; and what went back, the fee and what was sent make up what was kept;
     *  - of a bill of HisabDali's: the one payment row, or the money going back;
     *  - what a hold says went back is what the refunds say;
     *  - a seller's account is the sum of its entries.
     */
    private static function sums(): array
    {
        $bad = collect(DB::select("
            SELECT p.number AS n FROM online_payments p WHERE p.state = 'paid' AND (
                p.received_paisa IS DISTINCT FROM p.amount_paisa
                OR (p.purpose = 'order' AND p.amount_paisa <> (SELECT coalesce(sum(h.amount_paisa), 0) FROM payment_holds h WHERE h.online_payment_id = p.id)
                    + (SELECT coalesce(sum(r.amount_paisa), 0) FROM payment_refunds r WHERE r.online_payment_id = p.id AND NOT EXISTS (SELECT 1 FROM payment_holds h WHERE h.online_payment_id = p.id AND h.seller_order_id = r.seller_order_id)))
                OR (p.purpose = 'service_bill' AND (p.amount_paisa <> (SELECT coalesce(sum(h.amount_paisa), 0) FROM payment_holds h WHERE h.online_payment_id = p.id) + (SELECT coalesce(sum(r.amount_paisa), 0) FROM payment_refunds r WHERE r.online_payment_id = p.id)
                    OR (SELECT coalesce(sum(h.amount_paisa), 0) FROM payment_holds h WHERE h.online_payment_id = p.id) <> (SELECT coalesce(sum(s.amount_paisa), 0) FROM service_bill_payments s WHERE s.online_payment_id = p.id AND s.undone_at IS NULL)))
                OR (p.purpose = 'safe_deal' AND p.amount_paisa <> (SELECT coalesce(sum(d.amount_paisa), 0) FROM safe_deal_holds d WHERE d.online_payment_id = p.id)
                    + CASE WHEN EXISTS (SELECT 1 FROM safe_deal_holds d WHERE d.online_payment_id = p.id) THEN 0 ELSE (SELECT coalesce(sum(r.amount_paisa), 0) FROM payment_refunds r WHERE r.online_payment_id = p.id) END)
                OR (p.purpose NOT IN ('order', 'service_bill', 'safe_deal') AND 1 <> (SELECT count(*) FROM invoice_payments i WHERE i.online_payment_id = p.id AND i.status = 'approved')
                    + (SELECT count(*) FROM payment_claims c WHERE c.online_payment_id = p.id AND c.status = 'approved') + (SELECT count(*) FROM ai_credit_payments a WHERE a.online_payment_id = p.id AND a.status = 'approved')
                    + (SELECT count(*) FROM ad_order_payments o WHERE o.online_payment_id = p.id AND o.status = 'approved') + (SELECT count(*) FROM ad_package_payments k WHERE k.online_payment_id = p.id AND k.status = 'approved') + (SELECT count(*) FROM service_membership_payments m WHERE m.online_payment_id = p.id AND m.status = 'approved')
                    + (SELECT count(*) FROM payment_refunds r WHERE r.online_payment_id = p.id AND r.amount_paisa = p.amount_paisa))
            )
            UNION ALL SELECT o.number FROM payment_holds h JOIN seller_orders o ON o.id = h.seller_order_id
                WHERE h.refund_paisa <> (SELECT coalesce(sum(r.amount_paisa), 0) FROM payment_refunds r WHERE r.online_payment_id = h.online_payment_id AND r.seller_order_id = h.seller_order_id)
            UNION ALL SELECT e.number FROM safe_deal_holds d JOIN safe_deals e ON e.id = d.safe_deal_id LEFT JOIN safe_deal_payouts o ON o.safe_deal_id = e.id
                WHERE d.refund_paisa <> (SELECT coalesce(sum(r.amount_paisa), 0) FROM payment_refunds r WHERE r.online_payment_id = d.online_payment_id) OR (o.id IS NOT NULL AND o.net_paisa <> d.amount_paisa - d.refund_paisa - d.fee_paisa)
                    OR (e.state IN ('paid', 'sent', 'looking', 'trouble', 'returning')) <> (d.state = 'held' AND o.id IS NULL)
            UNION ALL SELECT b.name FROM seller_accounts s JOIN businesses b ON b.id = s.business_id
                WHERE s.balance_paisa <> (SELECT coalesce(sum(e.amount_paisa), 0) FROM seller_ledger_entries e WHERE e.business_id = s.business_id)
        "))->pluck('n')->unique()->values();

        return [$bad->isEmpty(), ['list' => $bad->take(20)->all(), 'count' => $bad->count()]];
    }
}
