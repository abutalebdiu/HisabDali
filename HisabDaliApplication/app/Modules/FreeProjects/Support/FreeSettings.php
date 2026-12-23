<?php

namespace App\Modules\FreeProjects\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M47 What a freelancer or an agency sets for itself, kept as
 * businesses.settings "freelance" over the starting values of
 * config('hisabdali.freelance.defaults'), and the fixed limits that are
 * config only (config('hisabdali.freelance')).
 *
 * The other parts of M47 (invoices, money, team, renewals) keep their keys
 * here too: put the starting value into config freelance.defaults, read
 * FreeSettings::of($business)['key'], write FreeSettings::save($business,
 * ['key' => …]) after your own request has checked it. Keys without a
 * starting value are not kept.
 *
 * Added by hand (batch 29).
 */
final class FreeSettings
{
    /**
     * own_projects (a member sees only the projects he or she works on; whoever may change projects sees all), approve_first
     * (hours come on an invoice only after they were approved), round_minutes (each day rounded up on the invoice), adviser_*
     * (what the tax adviser said, in words), and the keys of the other parts.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return (array) config('hisabdali.freelance.defaults');
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        $start = self::defaults();

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['freelance'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.freelance.'.$key);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['freelance'] ?? []), $given);
            $row->forceFill(['settings' => ['freelance' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            // How to pay (M47.02) may name a bank account, and the words of the tax adviser are private: the log says that they changed, not what they say.
            $quiet = fn (array $s) => array_replace($s, array_map(fn ($v) => $v === null ? null : '#'.substr(sha1((string) $v), 0, 6), array_intersect_key($s, ['invoice_pay_bn' => 1, 'invoice_pay_en' => 1, 'adviser_words' => 1])));
            $flat = fn (array $s) => array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, $quiet($s));
            $changes = Audit::compare($flat($old), $flat(self::of($row)));

            if ($changes !== []) {
                Audit::record('service.freelance.settings.updated', $row, summary: __('free_projects.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
