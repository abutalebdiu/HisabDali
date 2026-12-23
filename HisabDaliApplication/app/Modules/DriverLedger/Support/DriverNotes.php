<?php

namespace App\Modules\DriverLedger\Support;

use App\Models\User;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Models\DriverView;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M38.06 The only writer of driver_notes: "হিসাব মেলে না". A driver who sees
 * the own account writes the day and a few words; the business answers once
 * and closes it, or he does. It changes nothing in the books: that is for
 * the business to do on its own pages.
 *
 *     open ─▶ answered ─▶ closed
 *
 * Added by hand (batch 24).
 */
final class DriverNotes
{
    /** @param DriverView $view one DriverViews::find() gave for this user @throws DriverLedgerException */
    public static function write(DriverView $view, User $user, string $day, string $body, string $key): DriverNote
    {
        [$first, $last] = self::days();

        if ($day < $first || $day > $last) {
            throw new DriverLedgerException('day', ['days' => Display::number((int) LedgerSettings::get('own_days'))], 'day');
        }

        return DB::transaction(function () use ($view, $user, $day, $body, $key) {
            // The view is locked, so two presses count one after the other; and it may have ended a moment ago.
            $row = DriverView::query()->withoutGlobalScope('business')->whereKey($view->getKey())->lockForUpdate()->with(['business', 'driver.party', 'party', 'link'])->first();

            if ($row === null || DriverViews::blocker($row, $user) !== null) {
                throw new DriverLedgerException('changed', [], 'body');
            }

            $before = DriverNote::query()->withoutGlobalScope('business')->where('driver_view_id', $row->getKey())->where('form_key', strtolower($key))->first();

            if ($before !== null) {
                return $before;
            }

            $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay()->utc();

            if (DriverNote::query()->withoutGlobalScope('business')->where('driver_id', $row->driver_id)->where('user_id', $user->getKey())->where('created_at', '>=', $today)->count() >= ($most = (int) LedgerSettings::get('notes_a_day'))) {
                throw new DriverLedgerException('notes', ['count' => Display::number($most)], 'body');
            }

            $note = new DriverNote;
            $note->forceFill(['business_id' => $row->business_id, 'driver_view_id' => $row->getKey(), 'driver_id' => $row->driver_id, 'user_id' => $user->getKey(), 'day' => $day, 'body' => $body, 'form_key' => strtolower($key)])->save();
            LedgerNotices::business($row->business, $note, $row->driver->displayName());

            return $note;
        });
    }

    /** @throws DriverLedgerException */
    public static function answer(DriverNote $note, string $answer, string $userId): void
    {
        self::locked($note, function (DriverNote $row) use ($answer, $userId) {
            if ($row->state !== DriverNote::OPEN) {
                throw new DriverLedgerException('answered', [], 'answer');
            }

            $row->forceFill(['state' => DriverNote::ANSWERED, 'answer' => $answer, 'answered_by' => $userId, 'answered_at' => now()])->save();
            self::log($row, 'note_answered');
            self::tellDriver($row, 'answered');
        });
    }

    /** By either side; once closed it stays so. $side: business, driver. */
    public static function close(DriverNote $note, string $side): void
    {
        self::locked($note, function (DriverNote $row) use ($side) {
            if ($row->isClosed()) {
                return;
            }

            $silent = $row->state === DriverNote::OPEN;
            $row->forceFill(['state' => DriverNote::CLOSED, 'closed_side' => $side, 'closed_at' => now()])->save();

            if ($side === 'business') {
                self::log($row, 'note_closed');
                $silent && self::tellDriver($row, 'note_closed');
            }
        });
    }

    /** First and last day a driver can write about: what he sees. @return array{0: string, 1: string} */
    public static function days(): array
    {
        $today = DailySettings::today();

        return [CarbonImmutable::parse($today)->subDays((int) LedgerSettings::get('own_days') - 1)->toDateString(), $today];
    }

    /** Notes that wait for an answer of the business. */
    public static function open(string $businessId): int
    {
        return DriverNote::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('state', DriverNote::OPEN)->count();
    }

    public static function key(): string
    {
        return (string) Str::uuid();
    }

    private static function tellDriver(DriverNote $note, string $what): void
    {
        $view = $note->view()->with(['business', 'driver.party', 'party', 'link'])->first();

        // Only while he can read it.
        if ($view !== null && $note->user_id !== null && ($user = User::query()->find($note->user_id)) !== null && DriverViews::blocker($view, $user) === null) {
            LedgerNotices::driver($view, (string) $note->user_id, $what, $what.':'.$note->getKey());
        }
    }

    private static function log(DriverNote $note, string $what): void
    {
        Audit::record('transport.driver_view.'.$what, $note, summary: __('driver_ledger.audit.'.$what, ['name' => $note->driver?->displayName(), 'day' => $note->day->format('d-m-Y')], 'bn'), business: (string) $note->business_id);
    }

    private static function locked(DriverNote $note, \Closure $do): void
    {
        DB::transaction(function () use ($note, $do) {
            $row = DriverNote::query()->withoutGlobalScope('business')->whereKey($note->getKey())->with('driver.party')->lockForUpdate()->firstOrFail();
            $do($row);
            $note->setRawAttributes($row->getAttributes(), true);
        });
    }
}
