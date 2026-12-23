<?php

namespace App\Modules\DriverLedger\Support;

use App\Models\Business;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Models\DriverView;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M38.06 What the driver and the business hear in the app, never by SMS and never with an amount. Sent after the change is saved; one that fails undoes nothing. Added by hand (batch 24). */
final class LedgerNotices
{
    /** $what: opened, closed, answered, note_closed. */
    public static function driver(DriverView $view, string $userId, string $what, string $dedupe): void
    {
        $values = ['business' => (string) $view->business?->name];
        $path = route('account.driver_accounts.index', absolute: false);
        self::later(fn () => Notify::send(null, [$userId], 'driver.account', self::texts($what, $values) + ['_dedupe' => mb_substr($dedupe, 0, 80)], $path));
    }

    /** A driver says that a day does not match: for those who may answer. */
    public static function business(Business $business, DriverNote $note, string $name): void
    {
        $values = fn (string $locale) => ['name' => $name, 'day' => $locale === 'bn' ? self::bn($note->day->format('d-m-Y')) : $note->day->format('d-m-Y')];
        $path = route('panel.driver_ledger.show', $note->driver_id, false).'#notes';
        self::later(fn () => Notify::send($business, null, 'driver.note', self::texts('note', $values) + ['_dedupe' => 'driver_note:'.$note->getKey()], $path));
    }

    /** @param array<string, string>|callable(string): array<string, string> $values @return array<string, array<string, string>> */
    private static function texts(string $what, array|callable $values): array
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                // The sender reads {…} as places to fill.
                $texts[$part][$locale] = strtr((string) __('driver_ledger.notice.'.$what.'.'.$part, is_array($values) ? $values : $values($locale), $locale), '{}', '()');
            }
        }

        return $texts;
    }

    private static function bn(string $digits): string
    {
        return strtr($digits, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    private static function later(callable $send): void
    {
        DB::afterCommit(function () use ($send) {
            try {
                $send();
            } catch (Throwable $e) {
                Log::warning('driver_ledger.notice failed', ['error' => $e->getMessage()]);
            }
        });
    }
}
