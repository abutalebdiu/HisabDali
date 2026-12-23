<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M81.01 to M81.05 The rules of service booking, set by the admin at
 * /admin/settings/services and kept as the settings row "services.settings"
 * over the starting values of config('hisabdali.services'). Limits of prices
 * start off and cannot be on without a number, and so does everything that
 * costs a buyer or a provider money (M81.14); SMS cost HisabDali money and
 * start off too. What touches a bill counts for bookings made after a change
 * (ServiceTerms). Added by hand (batch 22, batch 23).
 */
final class ServiceSettings
{
    public const KEY = 'services.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // New bookings are taken (1 or 0).
        'open' => 1,
        // Minutes a provider has to answer; days ahead that can be picked; hours that must lie before a slot begins.
        'confirm_minutes' => 30,
        'days_ahead' => 30,
        'lead_hours' => 2,
        'quantity_max' => 10,
        'slots' => ['09-11', '11-13', '14-16', '16-18', '18-20'],
        // Days of warranty where neither the service nor its kind says something else.
        'warranty_days' => 7,
        'photos_max' => 5,
        // M81.02 Limits of what a provider may ask (their numbers stand at the kind and the option), and the hint of a price.
        'limits_on' => 0,
        'suggest_on' => 0,
        'visit_limit_on' => 0,
        'visit_max_paisa' => null,
        // SMS paid by HisabDali: the buyer when a provider confirms, the buyer when another one must be picked, the provider when a booking comes.
        'sms_confirmed' => 0,
        'sms_pick' => 0,
        'sms_new' => 0,
        'sms_daily_max' => 200,
        // Batch 23. The buyer when the provider sets off, begins, sends a quote, is done with the work, the time changes, the bill is there.
        'sms_on_the_way' => 0,
        'sms_started' => 0,
        'sms_quote' => 0,
        'sms_done' => 0,
        'sms_moved' => 0,
        'sms_bill' => 0,
        // M81.09, M81.14 HisabDali's part of a bill: percent (a kind may have its own, service_categories.commission_bp) of labour and visit, or of all; a fee of the
        // buyer on the bill; a fee of the provider for each job done, and for each month. All off, no number.
        'commission_on' => 0,
        'commission_percent' => null,
        'commission_base' => 'labour',
        'buyer_fee_on' => 0,
        'buyer_fee_paisa' => null,
        'job_fee_on' => 0,
        'job_fee_paisa' => null,
        'monthly_fee_on' => 0,
        'monthly_fee_paisa' => null,
        // M81.08 Free until so many hours before the slot, then this much, for the provider; how often and until when a buyer may change the time.
        'cancel_fee_on' => 0,
        'cancel_free_hours' => 2,
        'cancel_paisa' => null,
        'moves_max' => 2,
        'moves_hours' => 2,
        // M81.07 1 = the visit charge is left out of the bill when the buyer says yes to the quote.
        'visit_in_quote' => 0,
        // M81.09 The bill can be paid online, where a gateway is on.
        'online_on' => 0,
        // M81.10 What a new provider needs: the owner's verified mark, the skill check, police clearance (optional or required).
        'nid_needed' => 1,
        'skill_needed' => 1,
        'police_rule' => 'optional',
        // M81.06 The buyer's code at the start and at the end; wrong tries until only a new one helps.
        'codes_on' => 1,
        'code_tries' => 5,
        // M81.15 Hours in which a complaint about a service has to be settled.
        'complaint_hours' => 48,
        // M81.13 (batch 24) Hours a provider has to give a day for a free visit under the warranty, and how often a buyer can ask for one job.
        'claim_hours' => 24,
        'claims_max' => 3,
        // M81.13 A sum for the buyer, decided by an admin on a complaint: off; at most so many percent of the bill and so much in all, for work of the last days.
        'comp_on' => 0,
        'comp_percent' => null,
        'comp_max_paisa' => null,
        'comp_days' => 30,
        // M81.12 (batch 24) Days after the work in which both can rate, and in which one can be changed; the average is shown from so many on.
        'rating_days' => 30,
        'rating_edit_days' => 7,
        'rating_shown_from' => 3,
        // The least average (in tenths, '0' = none), taken from so many ratings on of the last days, and what follows: training, stop (no new bookings until an admin looked) or nothing.
        'rating_least' => '40',
        'rating_low_do' => 'training',
        'rating_least_from' => 5,
        'rating_least_days' => 180,
        // Calling off after a yes: so many a month are free (not coming counts twice); then only words (warn), or words and pauses of so many days, at last until an admin looked (pause), or nothing.
        'calloff_free' => 3,
        'calloff_do' => 'pause',
        'calloff_pause_1' => 3,
        'calloff_pause_2' => 7,
        // A buyer who was not at home or cancelled late so often in so many days: a word to them, and providers they ask see it.
        'buyer_marks_max' => 3,
        'buyer_marks_days' => 60,
    ];

    /** [least, most] of the numbers on the form. */
    public const RANGES = [
        'confirm_minutes' => [5, 1440], 'days_ahead' => [1, 180], 'lead_hours' => [0, 72], 'quantity_max' => [1, 100],
        'warranty_days' => [0, 365], 'photos_max' => [0, 10], 'sms_daily_max' => [0, 100000],
        'cancel_free_hours' => [0, 168], 'moves_max' => [0, 10], 'moves_hours' => [0, 72], 'code_tries' => [3, 10], 'complaint_hours' => [1, 720], 'claim_hours' => [1, 168], 'claims_max' => [1, 10], 'comp_days' => [1, 365],
        'rating_days' => [1, 180], 'rating_edit_days' => [0, 60], 'rating_shown_from' => [1, 50], 'rating_least_from' => [3, 100], 'rating_least_days' => [30, 730],
        'calloff_free' => [0, 31], 'calloff_pause_1' => [1, 60], 'calloff_pause_2' => [1, 90], 'buyer_marks_max' => [1, 50], 'buyer_marks_days' => [7, 365],
    ];

    public const SWITCHES = ['open', 'limits_on', 'suggest_on', 'visit_limit_on', 'commission_on', 'buyer_fee_on', 'job_fee_on', 'monthly_fee_on', 'cancel_fee_on', 'visit_in_quote', 'online_on', 'codes_on', 'comp_on', 'nid_needed', 'skill_needed', ...self::SMS];

    public const SMS = ['sms_confirmed', 'sms_pick', 'sms_new', 'sms_on_the_way', 'sms_started', 'sms_quote', 'sms_done', 'sms_moved', 'sms_bill'];

    /** Typed in taka on the form => kept in paisa. */
    public const MONEY = ['visit_max' => 'visit_max_paisa', 'buyer_fee' => 'buyer_fee_paisa', 'job_fee' => 'job_fee_paisa', 'monthly_fee' => 'monthly_fee_paisa', 'cancel_fee' => 'cancel_paisa', 'comp_max' => 'comp_max_paisa'];

    /** Percents that may stay empty => the highest that can be typed. */
    public const PERCENTS = ['commission_percent' => self::PERCENT_MAX, 'comp_percent' => 100];

    /** These cost somebody money: none is on without its amount. */
    public const FEES = ['buyer_fee_on' => 'buyer_fee', 'job_fee_on' => 'job_fee', 'monthly_fee_on' => 'monthly_fee', 'cancel_fee_on' => 'cancel_fee'];

    /** One of these words. */
    public const CHOICES = ['commission_base' => ['labour', 'all'], 'police_rule' => ['optional', 'required'],
        'rating_least' => ['0', '30', '35', '38', '40', '42', '45'], 'rating_low_do' => ['training', 'stop', 'nothing'], 'calloff_do' => ['pause', 'warn', 'nothing']];

    /** The highest commission that can be typed, percent, and the highest fee, taka: a slip of the finger is not to cost a provider a day's work. */
    public const PERCENT_MAX = 50;

    public const FEE_MAX = 100000;

    /** Most time slots of a day. */
    public const SLOTS_MAX = 12;

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_filter(array_intersect_key((array) config('hisabdali.services'), self::EDITABLE), fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the starting values.
        }

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    /** A setting of the admin, or a fixed value of config('hisabdali.services'). */
    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.services.'.$key);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];
            $show = fn (mixed $v) => is_array($v) ? implode(', ', $v) : (string) $v;

            foreach ($new as $key => $value) {
                if ($show($old[$key] ?? null) !== $show($value)) {
                    $changes[$key] = [$show($old[$key] ?? null), $show($value)];
                }
            }

            // M81.10: a stricter rule gives those who work already some time.
            \App\Modules\ServiceProviders\Support\ProviderChecks::tightened($old, $new);
            Audit::record('platform.service.settings.updated', $setting,
                summary: __('service_settings.audit.saved', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
