<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\User;
use App\Modules\DiagReferrers\Models\DiagReferralGate;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M77.03 The only writer of diag_referral_gates, for a super admin with
 * admin.referral_fee.update (asked here again, not only on the route).
 * Nothing opens without the lawyer, the day and what the opinion says. A new
 * opinion takes the place of the one before. Every step is in the change log.
 * The way of ChamberPatients\Support\PatientGates. Added by hand (batch 45).
 */
final class ReferralGates
{
    private const KEY = 'admin.referral_fee.update';

    /** @param array{lawyer?: ?string, opinion_on?: ?string, words?: ?string} $data @throws ReferralException */
    public static function open(array $data, User $admin): DiagReferralGate
    {
        self::may($admin);
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));

        foreach (['lawyer', 'opinion_on', 'words'] as $box) {
            $text($box) !== '' || throw self::no('needed', ['field' => (string) __('diag_referral_gates.fields.'.$box)], $box);
        }

        $text('opinion_on') <= CarbonImmutable::now('Asia/Dhaka')->toDateString() || throw self::no('future', [], 'opinion_on');

        return DB::transaction(function () use ($text, $admin) {
            self::lock();
            DiagReferralGate::query()->notShut()->lockForUpdate()->first()?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('diag_referral_gates.replaced', [], 'bn')])->save();
            $row = (new DiagReferralGate)->forceFill(['lawyer' => $text('lawyer'), 'opinion_on' => $text('opinion_on'), 'words' => $text('words'), 'opened_by' => $admin->getKey()]);
            $row->save();
            self::log('opened', $row, $admin, ['opinion_on' => $text('opinion_on')]);

            return $row;
        });
    }

    /** Shut at once: nothing new is reckoned; what is owed already stays and can be given or taken back. @throws ReferralException */
    public static function shut(DiagReferralGate $gate, string $reason, User $admin): DiagReferralGate
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        return DB::transaction(function () use ($gate, $reason, $admin) {
            self::lock();
            $row = DiagReferralGate::query()->whereKey($gate->getKey())->lockForUpdate()->firstOrFail();

            // Two admins at the same moment: the first reason stays.
            if ($row->shut_at === null) {
                $row->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => $reason])->save();
                self::log('shut', $row, $admin, ['reason' => $reason]);
            }

            return $row;
        });
    }

    private static function may(User $admin): void
    {
        ReportAccess::adminHolds($admin, self::KEY) || throw self::no('not_you', [], 'gate');
    }

    /** One writer at a time, also while there is no row to lock yet. */
    private static function lock(): void
    {
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('diag_referral_gates'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, DiagReferralGate $row, User $admin, array $meta): void
    {
        Audit::record('admin.referral_fee.'.$what, $row, summary: __('diag_referral_gates.audit.'.$what, [], 'bn'), meta: $meta, business: false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): ReferralException
    {
        return new ReferralException($reason, $values, $field, 'diag_referral_gates');
    }
}
