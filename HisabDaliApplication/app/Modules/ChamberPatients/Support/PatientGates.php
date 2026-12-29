<?php

namespace App\Modules\ChamberPatients\Support;

use App\Models\User;
use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M76.01 The only writer of chamber_patient_gates, for a super admin with
 * admin.chamber_patient.update (asked here again, not only on the route).
 * Nothing opens without the lawyer, the day and what the opinion says, and
 * for how many months after the last visit a name is kept. A new opinion
 * takes the place of the one before. Every step is in the change log. The
 * way of HotelGuests\Support\PaperGates. Batch 45: each house (chamber,
 * diagnostic) has an opinion of its own. Added by hand (batch 44).
 */
final class PatientGates
{
    private const KEY = 'admin.chamber_patient.update';

    /** @param array{lawyer?: ?string, opinion_on?: ?string, words?: ?string, keep_months?: int|string|null} $data @throws ChamberException */
    public static function open(array $data, User $admin, string $house = PatientHouses::CHAMBER): ChamberPatientGate
    {
        self::may($admin);
        PatientHouses::get($house);
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));

        foreach (['lawyer', 'opinion_on', 'words', 'keep_months'] as $box) {
            $text($box) !== '' || throw self::no('needed', ['field' => (string) __('chamber_gates.fields.'.$box)], $box);
        }

        $text('opinion_on') <= ChamberSettings::today() || throw self::no('future', [], 'opinion_on');
        $months = (int) $text('keep_months');
        $months >= 1 && $months <= (int) ChamberSettings::get('keep_months_max') || throw self::no('months', [], 'keep_months');

        return DB::transaction(function () use ($text, $months, $admin, $house) {
            self::lock();
            ChamberPatientGate::query()->notShut()->where('house', $house)->lockForUpdate()->first()?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('chamber_gates.replaced', [], 'bn')])->save();
            $row = (new ChamberPatientGate)->forceFill(['house' => $house, 'lawyer' => $text('lawyer'), 'opinion_on' => $text('opinion_on'), 'words' => $text('words'), 'keep_months' => $months, 'opened_by' => $admin->getKey()]);
            $row->save();
            self::log('opened', $row, $admin, ['opinion_on' => $text('opinion_on'), 'keep_months' => $months]);

            return $row;
        });
    }

    /** Shut at once: no name is written or shown any more; those that are kept still go on their day. @throws ChamberException */
    public static function shut(ChamberPatientGate $gate, string $reason, User $admin): ChamberPatientGate
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        return DB::transaction(function () use ($gate, $reason, $admin) {
            self::lock();
            $row = ChamberPatientGate::query()->whereKey($gate->getKey())->lockForUpdate()->firstOrFail();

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
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('chamber_patient_gates'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, ChamberPatientGate $row, User $admin, array $meta): void
    {
        Audit::record('admin.chamber_patient.'.$what, $row, summary: __('chamber_gates.'.($row->house === PatientHouses::DIAGNOSTIC ? 'diagnostic.' : '').'audit.'.$what, [], 'bn'), meta: $meta + ['house' => $row->house], business: false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'chamber_gates');
    }
}
