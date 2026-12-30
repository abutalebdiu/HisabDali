<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\User;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\SafeDeals\Models\SafeDealOpinion;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M80.18 The only writer of safe_deal_gates, for a super admin with
 * admin.safe_deal.update (asked here again, not only on the route). Nothing
 * opens without the lawyer, the day, what the opinion says, and the written
 * answer that the company may keep money for private sellers. Shutting also
 * puts the switch off and ends the deals that have no money yet; those with
 * money are finished. The way of DiagReferrers\Support\ReferralGates. Added
 * by hand (batch 48).
 */
final class SafeDealGates
{
    private const PERMISSION = 'admin.safe_deal.update';

    public const BOXES = ['lawyer', 'opinion_on', 'words', 'answer_from', 'answer_ref'];

    /** @param array<string, ?string> $data BOXES @throws SafeDealException */
    public static function open(array $data, User $admin): SafeDealOpinion
    {
        self::may($admin);
        $text = array_map(fn (string $k) => trim((string) ($data[$k] ?? '')), array_combine(self::BOXES, self::BOXES));

        foreach ($text as $box => $value) {
            $value !== '' || throw self::no('needed', ['field' => (string) __('safe_deals_admin.gate.fields.'.$box)], $box);
        }

        in_array($text['answer_from'], SafeDealOpinion::FROM, true) || throw self::no('needed', ['field' => (string) __('safe_deals_admin.gate.fields.answer_from')], 'answer_from');
        $text['opinion_on'] <= CarbonImmutable::now('Asia/Dhaka')->toDateString() || throw self::no('future', [], 'opinion_on');

        return DB::transaction(function () use ($text, $admin) {
            self::lock();
            $old = SafeDealOpinion::query()->notShut()->lockForUpdate()->first();
            // A switch that stayed on without an opinion (settings saved at the moment it was shut) does not open anything by itself.
            $old === null && SafeDealSettings::get('on') && SafeDealSettings::save(['on' => false], (string) __('safe_deals_admin.gate.title', [], 'bn'));
            $old?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('safe_deals_admin.gate.replaced', [], 'bn')])->save();
            $row = (new SafeDealOpinion)->forceFill($text + ['opened_by' => $admin->getKey()]);
            $row->save();
            self::log('opened', $row, $admin, ['opinion_on' => $text['opinion_on'], 'answer_from' => $text['answer_from']]);

            return $row;
        });
    }

    /** @throws SafeDealException */
    public static function shut(SafeDealOpinion $gate, string $reason, User $admin): SafeDealOpinion
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        $row = DB::transaction(function () use ($gate, $reason, $admin) {
            self::lock();
            $row = SafeDealOpinion::query()->whereKey($gate->getKey())->lockForUpdate()->firstOrFail();

            // Two admins at the same moment: the first reason stays. An old one that is replaced shuts nothing.
            if ($row->shut_at === null) {
                $row->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => $reason])->save();
                SafeDealSettings::get('on') && SafeDealSettings::save(['on' => false], $reason);
                self::log('shut', $row, $admin, ['reason' => $reason]);
            }

            return $row;
        });
        SafeDeals::endUnpaid();

        return $row;
    }

    private static function may(User $admin): void
    {
        ReportAccess::adminHolds($admin, self::PERMISSION) || throw self::no('not_you', [], 'gate');
    }

    /** One writer at a time, also while there is no row to lock yet. */
    private static function lock(): void
    {
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('safe_deal_gates'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, SafeDealOpinion $row, User $admin, array $meta): void
    {
        Audit::record('admin.safe_deal.gate_'.$what, $row, summary: __('safe_deals_admin.audit.gate_'.$what, [], 'bn'), meta: $meta, business: false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): SafeDealException
    {
        return new SafeDealException($reason, $values, $field, 'safe_deals_admin');
    }
}
