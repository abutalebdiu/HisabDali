<?php

namespace App\Modules\HotelGuests\Support;

use App\Models\User;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M69.03 The only writer of hotel_paper_gates, for a super admin with
 * admin.hotel_paper.update (asked here again, not only on the route).
 * Nothing opens without the lawyer, the day and what the opinion says, and
 * for how many days after leaving a paper is kept. A new opinion takes the
 * place of the one before. Every step is in the change log. Added by hand
 * (batch 41).
 */
final class PaperGates
{
    private const KEY = 'admin.hotel_paper.update';

    /** @param array{lawyer?: ?string, opinion_on?: ?string, words?: ?string, keep_days?: int|string|null, pictures?: bool} $data @throws GuestException */
    public static function open(array $data, User $admin): HotelPaperGate
    {
        self::may($admin);
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));

        foreach (['lawyer', 'opinion_on', 'words', 'keep_days'] as $box) {
            $text($box) !== '' || throw self::no('needed', ['field' => (string) __('hotel_papers.fields.'.$box)], $box);
        }

        $text('opinion_on') <= GuestSettings::today() || throw self::no('future', [], 'opinion_on');
        $days = (int) $text('keep_days');
        $days >= 0 && $days <= (int) GuestSettings::get('keep_days_max') || throw self::no('days', [], 'keep_days');

        return DB::transaction(function () use ($text, $days, $data, $admin) {
            self::lock();
            HotelPaperGate::query()->notShut()->lockForUpdate()->first()?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('hotel_papers.replaced', [], 'bn')])->save();
            $row = (new HotelPaperGate)->forceFill(['lawyer' => $text('lawyer'), 'opinion_on' => $text('opinion_on'), 'words' => $text('words'), 'keep_days' => $days, 'pictures' => ! empty($data['pictures']), 'opened_by' => $admin->getKey()]);
            $row->save();
            self::log('opened', $row, $admin, ['opinion_on' => $text('opinion_on'), 'keep_days' => $days, 'pictures' => $row->pictures]);

            return $row;
        });
    }

    /** Shut at once: nothing more is written or shown; papers that are kept still go on their day. @throws GuestException */
    public static function shut(HotelPaperGate $gate, string $reason, User $admin): HotelPaperGate
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        return DB::transaction(function () use ($gate, $reason, $admin) {
            self::lock();
            $row = HotelPaperGate::query()->whereKey($gate->getKey())->lockForUpdate()->firstOrFail();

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
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('hotel_paper_gates'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, HotelPaperGate $row, User $admin, array $meta): void
    {
        Audit::record('admin.hotel_paper.'.$what, $row, summary: __('hotel_papers.audit.'.$what, [], 'bn'), meta: $meta, business: false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): GuestException
    {
        return new GuestException($reason, $values, $field, 'hotel_papers');
    }
}
