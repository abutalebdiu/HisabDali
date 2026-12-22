<?php

namespace App\Modules\PaymentSecurity\Support;

use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\PaymentSecurity\Models\PaymentSecurityRun;
use App\Modules\PaymentSecurity\Models\PaymentSecuritySign;
use App\Support\Access\PlatformRoles;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M26.09 The security test before a payment company may take real money.
 * run() goes through every check (Checks) and every point a person signs,
 * and keeps all it found. A company may take real money (liveAllowed) while
 * a run in which all "must" points for it were right still counts: not
 * older than valid_days, not ended, and the company's keys, mode and
 * address the same as that day. A later run that finds something grave
 * (GRAVE) and a signature taken back end it at once; one that finds a late
 * backup or a payment to look at does not, so that running the test is
 * never a risk. Added by hand (batch 16).
 */
final class PaymentSecurity
{
    /**
     * What a person signs: [must, for each company, may stand in for a check]. The small real payment can only be made after
     * going live, so it is no "must"; "tried" is asked for only when this server has no trace of the tries.
     */
    public const POINTS = [
        'legal' => ['must' => true, 'each' => false],
        'pentest' => ['must' => true, 'each' => false],
        'key_plan' => ['must' => true, 'each' => false],
        'agreement' => ['must' => true, 'each' => true],
        'contact' => ['must' => true, 'each' => true],
        'tried' => ['must' => true, 'each' => true],
        'small_real' => ['must' => false, 'each' => true],
    ];

    /** Found by a later run, these take the permission away at once. */
    public const GRAVE = ['debug', 'address', 'cookies', 'app_key', 'keys_encrypted', 'keys_elsewhere', 'test_gateway', 'throttle', 'constraints', 'sums'];

    /** May this gateway take real money: the security test is passed and not too old. Asked only in production. */
    public static function liveAllowed(string $gateway): bool
    {
        return self::stateOf($gateway)['allowed'];
    }

    /**
     * For the page and for liveAllowed: may it, until when, and why not (lang payment_security.why.*).
     *
     * @return array{allowed: bool, until: ?Carbon, why: ?string}
     */
    public static function stateOf(string $gateway): array
    {
        try {
            $run = PaymentSecurityRun::query()->whereRaw('jsonb_exists(gateways, ?)', [$gateway])->orderByDesc('created_at')->orderByDesc('id')->first();
            $why = match (true) {
                $run === null => 'never',
                $run->ended_at !== null => $run->ended_why,
                ! $run->isGood() => 'old',
                ! hash_equals((string) $run->gateways[$gateway], self::fingerprint(Gateways::row($gateway))) => 'changed',
                default => null,
            };

            return ['allowed' => $why === null, 'until' => $run?->valid_until, 'why' => $why];
        } catch (Throwable $e) {
            // No table, or a key that cannot be read: no real money.
            Log::warning('payment_security.state failed', ['gateway' => $gateway, 'error' => $e::class]);

            return ['allowed' => false, 'until' => null, 'why' => 'never'];
        }
    }

    /** The companies the test looks at: those with keys or switched on. @return Collection<int, PaymentGateway> */
    public static function scope(): Collection
    {
        return PaymentGateway::query()->whereIn('key', array_diff(array_keys(Gateways::DRIVERS), [Gateways::TEST]))->orderBy('key')->get()
            ->filter(fn (PaymentGateway $g) => $g->enabled || $g->fees_enabled || $g->getRawOriginal('credentials') !== null)->values();
    }

    /** Keys, mode, who sends the money and the address, as one print that tells nothing about them. */
    public static function fingerprint(PaymentGateway $gateway): string
    {
        $keys = (array) $gateway->credentials;
        ksort($keys);

        return hash_hmac('sha256', (string) json_encode([$gateway->key, $gateway->sandbox, $gateway->settle_mode, OnlinePaymentSettings::get('urls.'.$gateway->key.'.live'), $keys]), (string) config('app.key'));
    }

    /** @param string $source admin or command */
    public static function run(string $source, ?string $userId): PaymentSecurityRun
    {
        $scope = self::scope();
        $findings = [...Checks::all($scope), ...self::signed($scope)];
        $bad = array_filter($findings, fn (array $f) => $f['must'] && ! $f['ok']);
        // One company may be ready before another; what is wrong with the whole house stops all.
        $open = array_filter($bad, fn (array $f) => $f['gateway'] === null) !== [] ? collect()
            : $scope->reject(fn (PaymentGateway $g) => in_array($g->key, array_column($bad, 'gateway'), true));

        return DB::transaction(function () use ($source, $userId, $findings, $bad, $open) {
            $run = new PaymentSecurityRun;
            $run->forceFill([
                'source' => $source, 'run_by' => $userId, 'passed' => $bad === [], 'musts' => count(array_filter($findings, fn (array $f) => $f['must'])), 'failed' => count($bad),
                'findings' => $findings, 'gateways' => $open->mapWithKeys(fn (PaymentGateway $g) => [$g->key => self::fingerprint($g)])->all(),
                'valid_until' => $bad === [] || $open->isNotEmpty() ? now()->addDays((int) SecuritySettings::get('valid_days')) : null,
            ])->save();

            if (array_intersect(array_column($bad, 'key'), self::GRAVE) !== []) {
                self::endAll('grave', $run);
            }

            Audit::record('platform.payment_security.run', $run, summary: __('payment_security.audit.'.($run->passed ? 'passed' : 'failed'), ['count' => $run->failed], 'bn'),
                meta: ['source' => $source, 'failed' => array_values(array_unique(array_map(fn (array $f) => $f['key'].($f['gateway'] ? ':'.$f['gateway'] : ''), $bad))), 'allowed' => $open->pluck('key')->all()],
                business: false, actorType: $userId === null ? 'system' : null);

            return $run;
        });
    }

    // ------------------------------------------------------------- signing

    /** The signature that counts, or null. */
    public static function sign(string $point, ?string $gateway): ?PaymentSecuritySign
    {
        return PaymentSecuritySign::query()->where('point', $point)->where('gateway', $gateway)->whereNull('withdrawn_at')->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public static function isFresh(?PaymentSecuritySign $sign): bool
    {
        return $sign !== null && $sign->done_on->copy()->addDays((int) SecuritySettings::get('sign_days'))->toDateString() >= now('Asia/Dhaka')->toDateString();
    }

    /** @throws PaymentSecurityException no_gateway */
    public static function putSign(string $point, ?string $gateway, string $doneOn, string $note, string $userId): PaymentSecuritySign
    {
        if (self::POINTS[$point]['each'] !== ($gateway !== null)) {
            throw new PaymentSecurityException('no_gateway');
        }

        return DB::transaction(function () use ($point, $gateway, $doneOn, $note, $userId) {
            $sign = new PaymentSecuritySign;
            $sign->forceFill(['point' => $point, 'gateway' => $gateway, 'done_on' => $doneOn, 'note' => $note, 'signed_by' => $userId])->save();
            Audit::record('platform.payment_security.signed', $sign, summary: __('payment_security.audit.signed', ['point' => self::pointLabel($point, $gateway, 'bn')], 'bn'), meta: ['note' => $note, 'done_on' => $doneOn], business: false);

            return $sign;
        });
    }

    /** A signature that was wrong. For a "must" point the test has to be run again. @throws PaymentSecurityException withdrawn */
    public static function withdraw(PaymentSecuritySign $sign, string $note, string $userId): void
    {
        DB::transaction(function () use ($sign, $note, $userId) {
            $row = PaymentSecuritySign::query()->lockForUpdate()->findOrFail($sign->getKey());

            if ($row->withdrawn_at !== null) {
                throw new PaymentSecurityException('withdrawn');
            }

            $counted = self::sign($row->point, $row->gateway)?->is($row);
            $row->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $userId, 'withdraw_note' => $note])->save();
            Audit::record('platform.payment_security.withdrawn', $row, summary: __('payment_security.audit.withdrawn', ['point' => self::pointLabel($row->point, $row->gateway, 'bn')], 'bn'), meta: ['reason' => $note], business: false);

            if ($counted && self::POINTS[$row->point]['must']) {
                self::endAll('unsigned');
            }
        });
    }

    public static function pointLabel(string $point, ?string $gateway, ?string $locale = null): string
    {
        $label = (string) __('payment_security.checks.sign_'.$point.'.title', [], $locale);

        return $gateway === null ? $label : $label.': '.__('site.checkout.payments.'.$gateway.'.title', [], $locale);
    }

    // ---------------------------------------------------------------- job

    /** Daily: tells the super admins that the test soon stops counting, because then nobody can pay online. Returns how many notices were sent for. */
    public static function remind(): int
    {
        if (! app()->isProduction()) {
            return 0;
        }

        $sent = 0;

        foreach (self::scope()->filter(fn (PaymentGateway $g) => $g->enabled || $g->fees_enabled) as $gateway) {
            $state = self::stateOf($gateway->key);
            $left = $state['until'] === null ? null : (int) ceil(now()->diffInHours($state['until'], false) / 24);

            if ($state['allowed'] && in_array($left, (array) SecuritySettings::get('remind_days'), true)) {
                self::tell('ends', ['gateway' => $gateway->label(), 'count' => $left], $gateway->key.':'.$state['until']->toDateString().':'.$left);
                $sent++;
            }
        }

        return $sent;
    }

    // -------------------------------------------------------------- inside

    /** @param Collection<int, PaymentGateway> $scope @return list<array<string, mixed>> */
    private static function signed(Collection $scope): array
    {
        $out = [];

        foreach (self::POINTS as $point => $about) {
            foreach ($about['each'] ? $scope->pluck('key')->all() : [null] as $gateway) {
                if ($point === 'tried' && Checks::missingTries($gateway) === []) {
                    // This server saw them itself.
                    $out[] = Checks::found('sign_tried', true, true, [], $gateway);

                    continue;
                }

                $sign = self::sign($point, $gateway);
                $out[] = Checks::found('sign_'.$point, $about['must'], self::isFresh($sign), array_filter([
                    'day' => $sign?->done_on->toDateString(), 'list' => $point === 'tried' ? Checks::missingTries($gateway) : null,
                ]), $gateway);
            }
        }

        return $out;
    }

    private static function endAll(string $why, ?PaymentSecurityRun $but = null): void
    {
        $good = PaymentSecurityRun::query()->whereNull('ended_at')->where('valid_until', '>', now())->when($but, fn ($q) => $q->whereKeyNot($but->getKey()))->lockForUpdate()->get();

        if ($good->isEmpty()) {
            return;
        }

        PaymentSecurityRun::query()->whereKey($good->modelKeys())->update(['ended_at' => now(), 'ended_why' => $why, 'updated_at' => now()]);
        DB::afterCommit(fn () => self::tell('stopped', [], (string) $good->first()->getKey()));
    }

    /** @param array<string, mixed> $values */
    private static function tell(string $text, array $values, string $dedupe): void
    {
        try {
            $roles = PlatformRoles::rolesFor('admin.payment_security.update');
            $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

            if ($admins !== []) {
                Notify::send(null, $admins, 'payment.for_finance', $values + ['title_key' => 'payment_security.notice.'.$text.'_title', 'body_key' => 'payment_security.notice.'.$text.'_body', '_dedupe' => 'security:'.$text.':'.mb_substr($dedupe, 0, 60)],
                    route('admin.payment_security.index', absolute: false));
            }
        } catch (Throwable $e) {
            Log::warning('payment_security.notice failed', ['text' => $text, 'error' => $e->getMessage()]);
        }
    }
}
