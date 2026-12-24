<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\User;
use App\Modules\ClubGifts\Models\ClubForeignCheck;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M51.02 The only writer of club_foreign_checks, for a platform admin with
 * admin.club_foreign.update (asked here again, not only on the route).
 * Nothing is opened without who gave the legal opinion, its number, its day
 * and what it says. Every step is in the change log. Added by hand (batch 31).
 */
final class ForeignChecks
{
    private const KEY = 'admin.club_foreign.update';

    /**
     * @param  array{given_by?: ?string, number?: ?string, issued_on?: ?string, words?: ?string}  $data
     *
     * @throws ClubException not_you, needed, future
     */
    public static function open(array $data, User $admin): ClubForeignCheck
    {
        self::may($admin);
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));

        foreach (['given_by', 'number', 'issued_on', 'words'] as $box) {
            $text($box) !== '' || throw self::no('needed', ['field' => (string) __('club_foreign.fields.'.$box)], $box);
        }

        $text('issued_on') <= ClubSettings::today() || throw self::no('future', [], 'issued_on');

        return DB::transaction(function () use ($text, $admin) {
            self::lock();
            ClubForeignCheck::query()->notShut()->lockForUpdate()->first()?->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => (string) __('club_foreign.replaced', [], 'bn')])->save();
            $row = (new ClubForeignCheck)->forceFill(['given_by' => $text('given_by'), 'number' => $text('number'), 'issued_on' => $text('issued_on'), 'words' => $text('words'), 'opened_by' => $admin->getKey()]);
            $row->save();
            self::log('opened', $row, $admin, ['number' => $row->number, 'issued_on' => $text('issued_on')]);

            return $row;
        });
    }

    /** Shut at once; what is written already stays in the books. @throws ClubException not_you, reason */
    public static function shut(ClubForeignCheck $check, string $reason, User $admin): ClubForeignCheck
    {
        self::may($admin);
        $reason = trim($reason);
        mb_strlen($reason) >= 5 || throw self::no('reason', [], 'reason');

        return DB::transaction(function () use ($check, $reason, $admin) {
            self::lock();
            $row = ClubForeignCheck::query()->whereKey($check->getKey())->lockForUpdate()->firstOrFail();

            // Two admins at the same moment: the first reason stays.
            if ($row->shut_at !== null) {
                return $row;
            }

            $row->forceFill(['shut_at' => now(), 'shut_by' => $admin->getKey(), 'shut_reason' => $reason])->save();
            self::log('shut', $row, $admin, ['reason' => $reason]);

            return $row;
        });
    }

    public static function current(): ?ClubForeignCheck
    {
        return ClubForeignCheck::query()->notShut()->first();
    }

    private static function may(User $admin): void
    {
        ReportAccess::adminHolds($admin, self::KEY) || throw self::no('not_you', [], 'check');
    }

    /** One writer at a time, also while there is no row to lock yet. */
    private static function lock(): void
    {
        DB::getDriverName() === 'pgsql' && DB::select("select pg_advisory_xact_lock(hashtext('club_foreign_checks'))");
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, ClubForeignCheck $row, User $admin, array $meta): void
    {
        Audit::record('admin.club_foreign.'.$what, $row, summary: __('club_foreign.audit.'.$what, [], 'bn'), meta: $meta, business: false, actor: $admin, actorType: 'admin');
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): ClubException
    {
        return new ClubException($reason, $values, $field, 'club_foreign');
    }
}
