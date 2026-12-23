<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Account;
use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M81.11 What a provider sets about its books (/panel/service_money), kept as
 * businesses.settings "service_books": whether bookings are written into the
 * books by themselves (on at the start), and into which account the money of
 * each way goes. Money paid online has its own account (Holds::accountId).
 * Limits that are nobody's setting are config only. Added by hand (batch 23).
 */
final class BooksSettings
{
    /** HisabDali's fee that buyers paid to the provider, and what buyers are let off (SystemAccounts). */
    public const FEE_ACCOUNT = '2130';

    public const LET_OFF_ACCOUNT = '4970';

    public const METHODS = ['cash', 'bkash', 'nagad'];

    /** Codes of the accounts to begin with; where the chart lacks one, cash. */
    private const START = ['cash' => '1010', 'bkash' => '1030', 'nagad' => '1031'];

    private const FIXED = [
        // Minutes until the next try of itself; after the last nobody tries but the owner.
        'again' => [10, 30, 120, 720, 1440],
        // The job looks at bills, payments and jobs of so many days for something that was missed.
        'look_back_days' => 3,
        'job_batch' => 200,
        'per_page' => 25,
        'note' => 200,
    ];

    /** @return array{auto: bool, accounts: array<string, string>} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['service_books'] ?? []);

        return ['auto' => (bool) ($saved['auto'] ?? true), 'accounts' => array_intersect_key(array_filter((array) ($saved['accounts'] ?? []), 'is_string'), array_flip(self::METHODS))];
    }

    public static function auto(Business $business): bool
    {
        return self::of($business)['auto'];
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.service_books.'.$key, self::FIXED[$key] ?? null);
    }

    /** The account the money of a way goes into: the chosen one while it can be used, else the usual one of the chart, else cash. */
    public static function accountId(Business $business, string $method): ?string
    {
        $chosen = self::of($business)['accounts'][$method] ?? null;
        $codes = [self::START[$method] ?? '1010', '1010'];
        $usable = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_payment_account', true)->where('status', Account::ACTIVE)
            ->where(fn ($q) => $q->whereIn('code', $codes)->when($chosen, fn ($w) => $w->orWhere('id', $chosen)))->get(['id', 'code']);

        $found = $usable->firstWhere('id', $chosen) ?? $usable->firstWhere('code', $codes[0]) ?? $usable->firstWhere('code', $codes[1]);

        return $found === null ? null : (string) $found->getKey();
    }

    /** @param array{auto: bool, accounts: array<string, ?string>} $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = ['auto' => $values['auto'], 'accounts' => array_filter($values['accounts'])];
            $settings = (array) ($row->settings ?? []);
            // An empty list of accounts is kept as {} and not as [].
            $row->forceFill(['settings' => ['service_books' => ['auto' => $new['auto'], 'accounts' => (object) $new['accounts']]] + $settings])->save();
            $business->setRawAttributes($row->refresh()->getAttributes(), true);
            $flat = fn (array $v) => ['auto' => (int) $v['auto']] + array_replace(array_fill_keys(self::METHODS, null), $v['accounts']);
            $changes = Audit::compare($flat($old), $flat($new));

            if ($changes !== []) {
                Audit::record('commerce.service.books.settings', $row, summary: __('service_books.audit.settings', ['count' => (string) count($changes)], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
