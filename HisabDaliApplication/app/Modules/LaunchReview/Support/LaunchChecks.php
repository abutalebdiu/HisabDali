<?php

namespace App\Modules\LaunchReview\Support;

use App\Models\AdminMfa;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\LaunchReview\Middleware\SecurityHeaders;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\PaymentSecurity\Support\Checks;
use App\Modules\PaymentSecurity\Support\PaymentSecurity;
use App\Modules\PaymentSecurity\Support\Report;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Policies\Support\PolicyPages;
use App\Modules\SiteMessages\Support\SiteMessages;
use App\Modules\Storefront\Support\StorefrontSettings;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\BackupException;
use App\Modules\SystemHealth\Support\Backups;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Support\Display;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * M26.05 What the server looks at by itself, area by area. Those marked
 * "payment" are the checks of the payment security test (M26.09), asked for
 * once and shown here in their own words; the rest are made here, with their
 * words in lang launch_review.checks.<key>. A check that is not right gives
 * a finding of the severity named here. Nothing here writes, and nothing it
 * found holds a key, a password or a name of a buyer. Added by hand (batch 18).
 */
final class LaunchChecks
{
    /** area => [check => [severity, is it one of M26.09]] */
    public const AREAS = [
        'signin' => ['stand_ins' => ['critical', false], 'cookies' => ['high', true],'csrf' => ['critical', false], 'brakes' => ['medium', false]],
        'access' => ['admin_doors' => ['critical', false], 'account_doors' => ['critical', false]],
        'orders' => ['samples' => ['high', false], 'sample_pages' => ['medium', false], 'policies' => ['high', false], 'policy_lawyer' => ['high', false]],
        'uploads' => ['private_disk' => ['critical', false], 'headers' => ['medium', false]],
        'personal' => ['encrypted' => ['critical', false], 'sessions' => ['medium', false], 'retention' => ['medium', false]],
        'admins' => ['two_step' => ['high', false], 'known_passwords' => ['critical', false]],
        'config' => ['debug' => ['critical', true], 'app_key' => ['critical', true], 'env' => ['high', true], 'address' => ['high', true], 'proxies' => ['medium', false], 'log_level' => ['low', true]],
        'backups' => ['backup' => ['high', true], 'restore' => ['high', true], 'far_copy' => ['high', false]],
        'alerts' => ['scheduler' => ['high', true], 'open_alerts' => ['high', false]],
        'payments' => ['gateways' => ['critical', false], 'test_gateway' => ['critical', true], 'constraints' => ['critical', true], 'throttle' => ['high', true]],
        'delivery' => ['courier_test' => ['high', false]],
        'talk' => ['reports' => ['medium', false]],
    ];

    /** What a person looks at and writes a note about; the words are in lang launch_review.points.<key>. */
    public const POINTS = [
        'signin' => ['signin_try'],
        'access' => ['outsider'],
        'orders' => ['order_try'],
        'uploads' => ['bad_files'],
        'personal' => ['privacy_legal', 'data_asked'],
        'admins' => ['admin_list'],
        'config' => ['secrets', 'server'],
        'backups' => ['restore_seen'],
        'alerts' => ['alert_phone'],
        'payments' => ['payments_result'],
        'delivery' => ['agents_couriers'],
        'talk' => ['report_desk'],
    ];

    /**
     * Steps of signing in that only look real. Sign-up, a forgotten password and the codes themselves were (batch 18) and are built since
     * batch 19; what is left is asked at the server: codes_by_sms while no real gateway with its key is there (CodeSms::mode).
     */
    private const STAND_INS = [];

    /** @var array<string, list<string>> in tests only: what stands in place of the two lists above */
    private static array $fakes = [];

    /** Admin pages before the permission can be asked: signing in and out, the authenticator. */
    private const ADMIN_FREE = ['admin.login', 'admin.login.store', 'admin.logout', 'admin.mfa', 'admin.mfa.store'];

    /** Admin pages every signed-in admin may open. */
    private const ADMIN_ALL = ['admin.home', 'admin.mfa.codes'];

    /** Account pages that are for a visitor too: they say "sign in first", or prove the person by a code. */
    private const ACCOUNT_FREE = ['account.home', 'account.orders', 'account.ads', 'account.deletion.show', 'account.deletion.store', 'account.deletion.code'];

    /** Called by a company's server, which has no form token; each proves itself another way. */
    private const NO_TOKEN = [...Checks::NO_TOKEN, 'courier.notice'];

    /** @return list<array{key: string, area: string, severity: string, ok: bool, values: array<string, mixed>}> */
    public static function all(): array
    {
        $theirs = collect(Checks::all(PaymentSecurity::scope()))->whereNull('gateway')->keyBy('key');
        $out = [];

        foreach (self::AREAS as $area => $checks) {
            foreach ($checks as $key => [$severity, $payment]) {
                [$ok, $values] = $payment ? [(bool) ($theirs[$key]['ok'] ?? false), (array) ($theirs[$key]['values'] ?? [])] : self::attempt(self::{'check'.str_replace('_', '', ucwords($key, '_'))}(...));
                $out[] = ['key' => $key, 'area' => $area, 'severity' => $severity, 'ok' => $ok, 'values' => $ok ? [] : $values];
            }
        }

        return $out;
    }

    /** For tests: the server as it will be when these are built. @param array<string, list<string>> $lists stand_ins, sample_pages */
    public static function fake(array $lists): void
    {
        self::$fakes = app()->runningUnitTests() ? $lists : [];
    }

    /** @return list<string> */
    public static function points(): array
    {
        return array_merge(...array_values(self::POINTS));
    }

    public static function areaOf(string $check): string
    {
        foreach (self::AREAS as $area => $checks) {
            if (isset($checks[$check])) {
                return $area;
            }
        }

        return 'config';
    }

    /** @param array<string, mixed> $check @param string $part title, bad or fix */
    public static function words(array $check, string $part): string
    {
        if (self::AREAS[self::areaOf($check['key'])][$check['key']][1] ?? false) {
            return Report::words($check + ['gateway' => null], $part);
        }

        $v = (array) ($check['values'] ?? []);
        $list = array_map(fn ($x) => in_array($check['key'], ['stand_ins', 'sample_pages'], true) ? (string) __('launch_review.stand_ins.'.$x) : (string) $x, (array) ($v['list'] ?? []));
        $more = count($list) - 12;

        return (string) __('launch_review.checks.'.$check['key'].'.'.$part, [
            'list' => $list === [] ? '-' : implode(', ', array_slice($list, 0, 12)).($more > 0 ? ' +'.Display::number($more) : ''),
            'count' => Display::number((int) ($v['count'] ?? 0)), 'need' => Display::number((int) ($v['need'] ?? 0)),
        ]);
    }

    // -------------------------------------------------------------- inside

    /** A check that breaks is a check that is not right. @param Closure(): array{0: bool, 1: array<string, mixed>} $check @return array{0: bool, 1: array<string, mixed>} */
    private static function attempt(Closure $check): array
    {
        try {
            // Its own savepoint: one that fails must not spoil the next.
            return DB::transaction($check);
        } catch (Throwable $e) {
            return [false, ['list' => [class_basename($e)]]];
        }
    }

    /** @param list<string> $bad @return array{0: bool, 1: array<string, mixed>} */
    private static function named(array $bad): array
    {
        $bad = array_values(array_unique($bad));

        return [$bad === [], ['list' => $bad]];
    }

    /** @param Closure(OneRoute, string, list<string>): bool $isBad @return array{0: bool, 1: array<string, mixed>} the names of the routes that are wrong */
    private static function routes(Closure $isBad): array
    {
        // On the command line nobody has told the router yet which middleware there is.
        app(Kernel::class);
        $bad = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $middleware = array_values(array_filter(app('router')->gatherRouteMiddleware($route), is_string(...)));

            if ($isBad($route, (string) $route->getName(), $middleware)) {
                $bad[] = (string) ($route->getName() ?: $route->uri());
            }
        }

        return self::named($bad);
    }

    /** @param list<string> $middleware */
    private static function has(array $middleware, string $pattern): bool
    {
        return preg_grep('/'.$pattern.'/', $middleware) !== [];
    }

    private static function writes(OneRoute $route): bool
    {
        return array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== [];
    }

    private static function checkStandIns(): array
    {
        // The log of a developer's machine is no SMS either.
        return self::named(self::$fakes['stand_ins'] ?? [...self::STAND_INS, ...(CodeSms::mode() === 'sms' ? [] : ['codes_by_sms'])]);
    }

    private static function checkSamplePages(): array
    {
        // The contact page and the ads are real since batch 20, and a request for a service reaches the admins; with the samples on, invented ads stand beside them. Services and their providers are real since batch 22.
        return self::named(self::$fakes['sample_pages'] ?? (StorefrontSettings::samples() ? ['ads'] : []));
    }

    private static function checkCsrf(): array
    {
        // Pages of the browser only: a door without a session has no cookie another site could use.
        return self::routes(fn (OneRoute $r, string $name, array $m) => self::writes($r) && self::has($m, 'StartSession')
            && ! self::has($m, 'PreventRequestForgery|VerifyCsrfToken|ValidateCsrfToken') && ! in_array($name, self::NO_TOKEN, true));
    }

    /** Forms a stranger can send need a brake. */
    private static function checkBrakes(): array
    {
        return self::routes(fn (OneRoute $r, string $name, array $m) => self::writes($r) && ! self::has($m, 'Authenticate(:|$)') && ! self::has($m, 'AdminAccess|OpenBusiness') && ! self::has($m, 'ThrottleRequests|ThrottleEachPage'));
    }

    private static function checkAdminDoors(): array
    {
        return self::routes(fn (OneRoute $r, string $name, array $m) => preg_match('#^admin(/|$)#', $r->uri()) === 1 && ! in_array($name, self::ADMIN_FREE, true)
            && (! self::has($m, 'AdminAccess') || (! in_array($name, self::ADMIN_ALL, true) && ! self::has($m, 'CheckPermission'))));
    }

    private static function checkAccountDoors(): array
    {
        return self::routes(fn (OneRoute $r, string $name, array $m) => preg_match('#^(account|agent|panel)(/|$)#', $r->uri()) === 1 && ! in_array($name, self::ACCOUNT_FREE, true) && ! self::has($m, 'Authenticate(:|$)|OpenBusiness'));
    }

    /** The sample products would be sold to real people. */
    private static function checkSamples(): array
    {
        return [! StorefrontSettings::samples(), []];
    }

    private static function checkPolicies(): array
    {
        return self::named(array_values(array_filter(['terms', 'privacy', 'refund'], fn (string $type) => PolicyPages::live($type) === null)));
    }

    /** M24.04 (batch 49): each policy that is live was looked at by a lawyer, as an admin wrote down. */
    private static function checkPolicyLawyer(): array
    {
        return self::named(PolicyDocument::query()->live()->orderBy('doc_type')->get()->reject->lawyerSaw()
            ->map(fn (PolicyDocument $d) => __('policies.options.doc_type.'.$d->doc_type).' '.Display::digits($d->version))->values()->all());
    }

    /** The disk of NID pictures, papers and chats must not be reachable by an address. */
    private static function checkPrivateDisk(): array
    {
        $bad = [];

        foreach (array_unique([(string) config('filesystems.default'), 'local']) as $name) {
            $disk = (array) config('filesystems.disks.'.$name);
            $root = rtrim((string) ($disk['root'] ?? ''), '/');

            if ($name === 'public' || ($disk['visibility'] ?? null) === 'public' || ($disk['serve'] ?? false) || ($root !== '' && ($disk['driver'] ?? '') === 'local' && (str_starts_with($root.'/', public_path().'/') || str_starts_with($root.'/', storage_path('app/public').'/')))) {
                $bad[] = $name;
            }
        }

        return self::named($bad);
    }

    private static function checkHeaders(): array
    {
        app(Kernel::class);

        return [in_array(SecurityHeaders::class, app('router')->getMiddlewareGroups()['web'] ?? [], true), []];
    }

    /** Every column for a secret holds only what can be read with the app's key. */
    private static function checkEncrypted(): array
    {
        $columns = collect(DB::select("SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = current_schema() AND column_name LIKE '%\\_enc' AND data_type IN ('text', 'character varying')"))
            ->merge(array_map(fn (array $p) => (object) ['t' => $p[0], 'c' => $p[1]], [['admin_mfa', 'secret'], ['seller_payout_accounts', 'number'], ['safe_deal_accounts', 'number'], ['safe_deals', 'code'], ['seller_couriers', 'credentials'], ['payment_gateways', 'credentials'], ['delivery_codes', 'code'], ['big_listings', 'registration_no']]));
        $bad = [];

        foreach ($columns as $column) {
            $table = '"'.$column->t.'"';
            $name = '"'.$column->c.'"';

            // An encrypted value begins with the id of the key, or is what Laravel's Crypt writes: base64 of {"iv":…
            if (DB::selectOne("SELECT EXISTS (SELECT 1 FROM {$table} WHERE {$name} IS NOT NULL AND {$name}::text <> '' AND {$name}::text !~ '^\"?(k:[0-9A-Za-z]+:)?eyJ') AS e")->e) {
                $bad[] = $column->t.'.'.$column->c;
            }
        }

        return self::named($bad);
    }

    /** Batch 51: what was typed into a refused form lies in the table of sessions until the next page. */
    private static function checkSessions(): array
    {
        return [(bool) config('session.encrypt'), []];
    }

    /** Batch 51: a proxy stands in front and is not named: then all visitors have one address, for the brakes and the log. */
    private static function checkProxies(): array
    {
        return self::named(array_filter([Proxies::unknown()]));
    }

    /** M26.06 (batch 49): does data past its keeping period really go at night, or is it only counted. */
    private static function checkRetention(): array
    {
        return [\App\Modules\DataRetention\Support\RetentionMode::isReal(), []];
    }

    private static function checkTwoStep(): array
    {
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->orderBy('name')->get();
        $safe = AdminMfa::query()->whereIn('user_id', $admins->pluck('user_id'))->whereNotNull('confirmed_at')->pluck('user_id')->map(strval(...))->all();
        $without = $admins->reject(fn (PlatformAdmin $a) => in_array((string) $a->user_id, $safe, true));
        $supers = $admins->filter(fn (PlatformAdmin $a) => in_array((string) $a->user_id, $safe, true) && in_array('super', (array) $a->roles, true))->count();
        $need = (int) LaunchSettings::get('min_supers');

        return [$without->isEmpty() && $supers >= $need, ['list' => $without->pluck('name')->map(strval(...))->values()->all(), 'count' => $supers, 'need' => $need]];
    }

    /** The sample accounts and every admin: none may have a password that stands in the project's files. */
    private static function checkKnownPasswords(): array
    {
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->pluck('user_id')->map(strval(...))->all();
        // The sample accounts are made when the site is set up, so they are among the first; comparing is slow on purpose.
        $users = User::query()->whereIn('id', array_slice($admins, 0, 20))->get()->merge(User::query()->where('status', 'active')->orderBy('created_at')->orderBy('id')->limit(10)->get())->unique('id');
        $n = 0;
        $bad = [];

        foreach ($users as $user) {
            foreach ((array) LaunchSettings::get('known_passwords') as $password) {
                if ($user->password !== null && Hash::check((string) $password, (string) $user->password)) {
                    $n++;
                    in_array((string) $user->id, $admins, true) && $bad[] = (string) $user->name;

                    break;
                }
            }
        }

        return [$n === 0, ['count' => $n, 'list' => $bad]];
    }

    /** M26.02 (batch 49): last night's backup lies in a second place too. Whoever's hosting makes the backups (HISAB_BACKUP=false) answers for that at the point "restore_seen". */
    private static function checkFarCopy(): array
    {
        $state = Backups::state();
        $problem = match (true) {
            ! $state['on'] => null,
            $state['far']['problem'] !== null => $state['far']['problem'],
            $state['base'] === null || $state['base']->far_at === null || $state['base']->far_at->lt(now()->subHours((int) MonitorSettings::get('backup_base_max_age_hours'))) => $state['base']?->far_error ?? 'far_not_yet',
            default => null,
        };

        return [$problem === null, ['list' => $problem === null ? [] : [BackupException::words($problem)]]];
    }

    private static function checkOpenAlerts(): array
    {
        return self::named(SystemAlert::query()->where('status', '<>', SystemAlert::RESOLVED)->where('severity', 'critical')->pluck('rule_key')->map(strval(...))->all());
    }

    /** No company takes real money without the payment security test; none switched on is right too: then people pay at the door. */
    private static function checkGateways(): array
    {
        return self::named(PaymentGateway::query()->where('key', '<>', Gateways::TEST)->where(fn ($q) => $q->where('enabled', true)->orWhere('fees_enabled', true))->orderBy('key')->get()
            ->reject(fn (PaymentGateway $g) => PaymentSecurity::liveAllowed($g->key))->map(fn (PaymentGateway $g) => $g->label())->all());
    }

    /** A parcel booked in a courier's test system is never fetched. */
    private static function checkCourierTest(): array
    {
        $n = SellerCourier::query()->withoutGlobalScopes()->where('enabled', true)->where('sandbox', true)->count();

        return [$n === 0, ['count' => $n]];
    }

    private static function checkReports(): array
    {
        // Reported talks of the shop and of ads, reported ads (M20.04, M80.06, M80.08), and what people wrote from the website.
        $n = collect(['shop_chat_reports', 'ad_chat_reports', 'ad_reports'])->sum(fn (string $table) => DB::table($table)->where('state', 'open')->where('created_at', '<', now()->subHours((int) LaunchSettings::get('report_hours')))->count())
            + SiteMessages::late();

        return [$n === 0, ['count' => $n, 'need' => (int) LaunchSettings::get('report_hours')]];
    }
}
