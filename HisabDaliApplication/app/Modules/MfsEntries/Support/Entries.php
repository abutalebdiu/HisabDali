<?php

namespace App\Modules\MfsEntries\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M65.02, M65.04 The only writer of mfs_entries. It only writes down what was
 * done on the agent's own phone; it moves no money and asks nothing of a
 * customer. One voucher mfs_entry each:
 *
 *   in        Dr drawer / Cr float
 *   out       Dr float / Cr drawer
 *   recharge  Dr drawer (what the customer paid) / Cr float; what he paid
 *             above what left the balance goes to 4994
 *   and commission that comes at once: Dr float / Cr 4994
 *
 * Added by hand (batch 39).
 */
final class Entries
{
    /**
     * Write one entry, or the total of $n of them. The same key gives the same
     * entry back.
     *
     * key: uuid of the form. day: Y-m-d, today when left out. commission: what
     * comes at once in paisa; null or left out = reckoned by the rates
     * (CommissionRates::atOnce). taken: recharge only, what the customer paid
     * when it was more than what left the balance.
     *
     * @param  array{key: string, day?: ?string, commission?: ?int, taken?: ?int}  $options
     *
     * @throws MfsException form_used, float, kind, amount, too_much, count, taken, day, day_closed|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function write(Business $business, MfsFloat $float, string $kind, int $paisa, int $n, array $options, ?string $userId = null): MfsEntry
    {
        $key = strtolower((string) $options['key']);
        Str::isUuid($key) || throw new MfsException('form_used', [], 'form_key', 'mfs_entries');

        return DB::transaction(function () use ($business, $float, $kind, $paisa, $n, $options, $key, $userId) {
            $drawer = Drawer::of($business, lock: true);

            if ($found = MfsEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) {
                // The same form with another sum in it (the back button): that is a new entry and must not vanish.
                [$found->amount_paisa, $found->kind, $found->n, (string) $found->float_id, $found->takenPaisa()] === [$paisa, $kind, $n, (string) $float->getKey(), (int) ($options['taken'] ?? $paisa)]
                    && (blank($options['day'] ?? null) || $found->day->toDateString() === Carbon::parse($options['day'])->toDateString()) || throw new MfsException('form_used', [], 'form_key', 'mfs_entries');

                return $found;
            }

            $float = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($float->getKey())->first();
            $taken = $options['taken'] ?? null;
            $taken = $taken === null || (int) $taken === $paisa ? null : (int) $taken;
            $day = self::day($options['day'] ?? null);
            self::check($float, $kind, $paisa, $n, $taken);
            Days::closedFrom($business, $day) && throw new MfsException('day_closed', ['day' => Display::date(Carbon::parse($day))], 'day', 'mfs_entries');

            $class = 'App\\Modules\\MfsCommissions\\Support\\CommissionRates';
            $commission = $options['commission'] ?? (class_exists($class) ? $class::atOnce($business, $float, $kind, $paisa, $day) : 0);
            $commission = max(0, (int) $commission);
            $extra = $taken === null ? 0 : $taken - $paisa;

            $at = Carbon::now();
            $voucher = Vouchers::create($business, 'mfs_entry', [
                'voucher_date' => $day,
                'meta' => ['mfs' => $kind, 'n' => $n],
            ], self::lines($business, (string) $drawer->account_id, (string) $float->account_id, $kind, $paisa, $extra, $commission), $userId);

            $entry = new MfsEntry;
            $entry->forceFill([
                'business_id' => $business->getKey(), 'float_id' => $float->getKey(), 'kind' => $kind, 'amount_paisa' => $paisa, 'taken_paisa' => $taken, 'n' => $n,
                'commission_paisa' => $commission + $extra, 'voucher_id' => $voucher->getKey(), 'day' => $day, 'entered_at' => $at, 'created_by' => $userId, 'form_key' => $key,
            ])->save();

            return $entry->setRelation('float', $float)->setRelation('voucher', $voucher);
        });
    }

    /** @return list<array<string, mixed>> */
    private static function lines(Business $business, string $drawer, string $float, string $kind, int $paisa, int $extra, int $commission): array
    {
        $line = fn (string $account, string $side, int $sum) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => $side, 'amount_paisa' => $sum];
        $lines = $kind === MfsEntry::OUT
            ? [$line($float, 'debit', $paisa), $line($drawer, 'credit', $paisa)]
            : [$line($drawer, 'debit', $paisa + $extra), $line($float, 'credit', $paisa)];

        if ($commission > 0) {
            $lines[] = $line($float, 'debit', $commission);
        }
        if ($commission + $extra > 0) {
            $lines[] = $line((string) SystemAccounts::ensure($business, '4994')->getKey(), 'credit', $commission + $extra);
        }

        return $lines;
    }

    /** Is this a sum and a kind that can be written on this float? A page asks before it speaks of "below zero"; write() asks again. @throws MfsException float, kind, count, amount, too_much, taken */
    public static function check(?MfsFloat $float, string $kind, int $paisa, int $n, ?int $taken = null): void
    {
        $no = fn (string $reason, array $values = [], string $field = 'amount') => throw new MfsException($reason, $values, $field, 'mfs_entries');

        $float !== null && $float->isOpen() || $no('float', field: 'float');
        in_array($kind, MfsEntry::KINDS, true) || $no('kind', field: 'kind');
        ! $float->isRecharge() || $kind === MfsEntry::RECHARGE || $no('kind', field: 'kind');
        $n >= 1 && $n <= (int) MfsSettings::get('count_max') || $no('count', ['max' => Display::number((int) MfsSettings::get('count_max'))], 'n');
        $paisa >= 100 && $paisa % 100 === 0 || $no('amount');
        $most = (int) MfsSettings::get($n > 1 ? 'total_max' : 'entry_max') * 100;
        max($paisa, (int) $taken) <= $most || $no('too_much', ['max' => Money::show($most)]);

        if ($taken !== null) {
            $kind === MfsEntry::RECHARGE && $taken > $paisa && $taken % 100 === 0 || $no('taken', field: 'taken');
        }
    }

    private static function day(?string $day): string
    {
        $today = LedgerReport::today();
        $day = $day === null || $day === '' ? $today : Carbon::parse($day)->toDateString();
        $day <= $today && $day >= Carbon::parse($today)->subDays((int) MfsSettings::get('back_days'))->toDateString() || throw new MfsException('day', ['days' => Display::number((int) MfsSettings::get('back_days'))], 'day', 'mfs_entries');

        return $day;
    }

    /**
     * "ভুল হয়েছে": the voucher is taken back and the entry counts no more. Who
     * may: the page asks (mayUndo).
     *
     * @throws MfsException day_closed, gone|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function undo(MfsEntry $entry, string $reason, ?string $userId = null): MfsEntry
    {
        return DB::transaction(function () use ($entry, $reason, $userId) {
            Drawer::of((string) $entry->business_id, lock: true);
            $entry = MfsEntry::query()->withoutGlobalScope('business')->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();

            if ($entry->stands()) {
                Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($entry->voucher_id), $reason, $userId); // EntryKeeper marks the entry
            }

            return $entry->refresh();
        });
    }

    /** Whether this person may take it back: with the right to it, or his own last one within some minutes. */
    public static function mayUndo(MfsEntry $entry, ?string $userId, bool $manage): bool
    {
        if (! $entry->stands()) {
            return false;
        }

        return $manage || ($userId !== null && (string) $entry->created_by === $userId && self::lastOf((string) $entry->business_id, $userId) === (string) $entry->getKey()
            && $entry->entered_at->gt(Carbon::now()->subMinutes((int) MfsSettings::get('undo_minutes'))));
    }

    private static function lastOf(string $businessId, string $userId): ?string
    {
        return MfsEntry::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('created_by', $userId)->standing()->orderByDesc('entered_at')->orderByDesc('id')->value('id');
    }
}
