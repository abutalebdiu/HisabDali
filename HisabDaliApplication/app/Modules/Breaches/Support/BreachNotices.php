<?php

namespace App\Modules\Breaches\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Models\BreachIncidentSubject;
use App\Modules\Privacy\Support\Consents;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M26.08 The notice to people (workflow step 7, FR-M26.08-09 to -12).
 * Added by hand.
 *
 *  - draft(): the four parts in Bangla and English, from the summary, the
 *    categories and the "what you can do" library (BR-M26.08-06);
 *  - save(): the admin's text and channels (in_app always);
 *  - approve(): Super admin with step-up, lawyer review recorded
 *    (AC-M26.08-02), then the first wave at once;
 *  - wave(): at most breach.notice_batch_per_minute subjects: a user gets
 *    the in-app notice, the push and the SMS (within the SMS day cap,
 *    FR-M26.08-11; the rest wait for the next day, MSG-M26.08-15); a minor
 *    also by SMS to the guardian on record (FR-M26.08-12); a business's
 *    notice goes to its owner; parties are told to the owner of their
 *    business with their names (MSG-M26.08-11) and become not_required; a
 *    deleted user or one without a number for an SMS-only notice is
 *    not_contactable. runWaves() runs every minute (routes/console.php).
 *  - pause() / resume(): a Super admin stops a wave halfway (§9).
 */
final class BreachNotices
{
    public const PARTS = ['what_happened' => [20, 600], 'what_data' => [10, 300], 'what_we_did' => [10, 400], 'what_you_can_do' => [10, 400]];

    /** @return array<string, string> the eight texts as a first draft */
    public static function draft(BreachIncident $incident): array
    {
        $categories = array_values(array_intersect(Severity::RANK, (array) $incident->data_categories));
        $out = [];

        foreach (['bn', 'en'] as $l) {
            $out['what_happened_'.$l] = $l === 'bn' ? (string) $incident->summary : '';
            $out['what_data_'.$l] = implode(', ', array_map(fn ($c) => __('breaches.options.data_categories.'.$c, [], $l), $categories));
            $out['what_we_did_'.$l] = '';
            $out['what_you_can_do_'.$l] = implode(' ', array_map(fn ($c) => __('breaches.library.'.$c, [], $l), $categories));
        }

        return $out;
    }

    /** @throws BreachException */
    public static function save(BreachIncident $incident, array $vars, array $channels, User $actor): BreachIncident
    {
        return DB::transaction(function () use ($incident, $vars, $channels, $actor) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());

            if ($row->isClosed() || $row->notice_approved_at !== null) {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.notice_locked'));
            }

            $clean = [];

            foreach (self::PARTS as $part => [$min, $max]) {
                foreach (['bn', 'en'] as $l) {
                    $text = trim((string) ($vars[$part.'_'.$l] ?? ''));

                    if (mb_strlen($text) < $min || mb_strlen($text) > $max) {
                        throw new BreachException('VALIDATION_FAILED', __('validation.between.string', ['attribute' => __('breaches.notice.'.$part).' ('.$l.')', 'min' => $min, 'max' => $max]), $part.'_'.$l);
                    }

                    if (MobileText::has($text)) {
                        throw new BreachException('VALIDATION_FAILED', __('breaches.msg.no_mobile_numbers'), $part.'_'.$l);
                    }

                    $clean[$part.'_'.$l] = $text;
                }
            }

            $channels = array_values(array_unique(['in_app', ...array_intersect(BreachIncident::CHANNELS, $channels)]));
            $row->forceFill(['notice_vars' => $clean, 'notice_channels' => $channels])->save();
            Breaches::event($row, 'notice_saved', $actor, null, ['channels' => $channels]);

            return $row;
        });
    }

    /** True when every part is filled within its limits. */
    public static function complete(BreachIncident $incident): bool
    {
        $vars = (array) $incident->notice_vars;

        foreach (self::PARTS as $part => [$min, $max]) {
            foreach (['bn', 'en'] as $l) {
                $len = mb_strlen(trim((string) ($vars[$part.'_'.$l] ?? '')));

                if ($len < $min || $len > $max) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Approve and start sending (admin.breach.approve + step-up). Returns
     * the first wave's count.
     *
     * @throws BreachException
     */
    public static function approve(BreachIncident $incident, ?string $stepUpCode, User $actor): int
    {
        // AC-M26.08-02: no lawyer review → refused, nothing sent (checked before the code is used).
        if (! $incident->lawyerReviewed()) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.lawyer_review_required'));
        }

        if ($incident->isClosed() || $incident->notice_approved_at !== null || $incident->notify_needed !== 'yes') {
            throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
        }

        if (! self::complete($incident)) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.notice_incomplete'));
        }

        Breaches::stepUp($actor, $stepUpCode);

        DB::transaction(function () use ($incident, $actor) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());
            $row->forceFill(['notice_approved_at' => now(), 'notice_approved_by' => $actor->getKey(), 'notice_paused_at' => null])->save();
            $pending = BreachIncidentSubject::query()->where('incident_id', $row->getKey())->where('notice_status', 'pending')->count();
            Breaches::event($row, 'notice_approved', $actor, null, ['channels' => (array) $row->notice_channels, 'pending' => $pending]);
            Audit::record('admin.breach.notice_sent', $row, summary: __('breaches.audit.notice_approved', ['ref' => $row->ref, 'n' => $pending], 'bn'),
                meta: ['ref' => $row->ref, 'channels' => (array) $row->notice_channels, 'subjects' => $pending], business: false, actor: $actor);
        });

        return self::wave($incident->fresh());
    }

    public static function pause(BreachIncident $incident, User $actor): void
    {
        DB::transaction(function () use ($incident, $actor) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());

            if ($row->notice_approved_at === null || $row->notice_paused_at !== null) {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
            }

            $row->forceFill(['notice_paused_at' => now()])->save();
            Breaches::event($row, 'notice_paused', $actor, null, ['pending' => Breaches::pendingCount($row)]);
        });
    }

    public static function resume(BreachIncident $incident, User $actor): int
    {
        DB::transaction(function () use ($incident, $actor) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());

            if ($row->notice_paused_at === null) {
                throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
            }

            $row->forceFill(['notice_paused_at' => null])->save();
            Breaches::event($row, 'notice_resumed', $actor);
        });

        return self::wave($incident->fresh());
    }

    /** Every incident with an approved, running notice: one wave each. */
    public static function runWaves(): int
    {
        $sent = 0;

        foreach (BreachIncident::query()->whereNotNull('notice_approved_at')->whereNull('notice_paused_at')->where('status', '!=', 'closed')->get() as $incident) {
            if (Breaches::pendingCount($incident) > 0) {
                $sent += self::wave($incident);
            }
        }

        return $sent;
    }

    /** SMS still allowed today (Asia/Dhaka day) under breach.sms_daily_cap. */
    public static function smsLeftToday(): int
    {
        $cap = (int) BreachSettings::get('sms_daily_cap');
        $start = CarbonImmutable::now('Asia/Dhaka')->startOfDay()->utc();

        return max(0, $cap - BreachIncidentSubject::query()->where('sms_sent_at', '>=', $start)->count());
    }

    /** One wave: at most notice_batch_per_minute subjects. Returns subjects handled. */
    public static function wave(BreachIncident $incident): int
    {
        if ($incident->notice_approved_at === null || $incident->notice_paused_at !== null || $incident->isClosed()) {
            return 0;
        }

        $channels = (array) $incident->notice_channels;
        $sms = in_array('sms', $channels, true);
        $batch = (int) BreachSettings::get('notice_batch_per_minute');
        $smsLeft = self::smsLeftToday();
        $handled = 0;

        // SMS that waited for a new day go first.
        if ($sms) {
            foreach (BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('sms_status', 'waiting')->orderBy('id')->limit($batch)->get() as $subject) {
                if ($smsLeft <= 0) {
                    break;
                }

                $user = self::recipient($subject);

                if ($user !== null) {
                    BreachMessenger::sms($user->mobile, (string) $user->locale);
                }

                $subject->forceFill(['sms_status' => 'sent', 'sms_sent_at' => now()])->save();
                $smsLeft--;
                $handled++;
            }
        }

        $parties = [];
        $subjects = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('notice_status', 'pending')
            ->orderBy('id')->limit(max(0, $batch - $handled))->get();

        foreach ($subjects as $subject) {
            if ($subject->subject_type === 'party') {
                $parties[(string) $subject->business_id][] = $subject;
                continue;
            }

            try {
                $user = self::recipient($subject);

                if ($user === null || $user->status === 'deleted') {
                    $subject->forceFill(['notice_status' => 'not_contactable', 'notice_error' => 'no_recipient'])->save();
                    $handled++;
                    continue;
                }

                BreachMessenger::person($incident, $user, $channels);
                $fill = ['notice_status' => 'sent', 'notified_at' => now(), 'notice_attempts' => $subject->notice_attempts + 1];

                if ($sms && $user->mobile) {
                    if ($smsLeft > 0) {
                        BreachMessenger::sms($user->mobile, (string) $user->locale);
                        $fill += ['sms_status' => 'sent', 'sms_sent_at' => now()];
                        $smsLeft--;

                        // FR-M26.08-12: a minor's guardian too.
                        if ($user->is_minor && class_exists(Consents::class) && ($guardian = Consents::guardianOnRecord($user)) && ! empty($guardian['mobile'])) {
                            BreachMessenger::sms((string) $guardian['mobile'], 'bn');
                        }
                    } else {
                        $fill['sms_status'] = 'waiting';
                    }
                }

                $subject->forceFill($fill)->save();
            } catch (Throwable $e) {
                $attempts = $subject->notice_attempts + 1;
                $subject->forceFill([
                    'notice_attempts' => $attempts,
                    'notice_status' => $attempts >= (int) BreachSettings::get('notice_retries') ? 'failed' : 'pending',
                    'notice_error' => Str::limit(class_basename($e), 60, ''),
                ])->save();
            }

            $handled++;
        }

        foreach ($parties as $businessId => $rows) {
            $handled += self::tellOwner($incident, (string) $businessId, $rows);
        }

        $waiting = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('sms_status', 'waiting')->count();

        Breaches::event($incident, 'notice_wave', null, null, ['handled' => $handled, 'sms_waiting' => $waiting]);

        if ($waiting > 0 && $smsLeft === 0) {
            BreachMessenger::adminsInApp(__('breaches.msg.sms_cap', ['n' => \App\Support\Display::number((string) $waiting)], 'bn'), 'approve');
        }

        if (Breaches::pendingCount($incident) === 0 && $incident->users_notified_at === null) {
            BreachIncident::query()->whereKey($incident->getKey())->update(['users_notified_at' => now()]);
            Breaches::event($incident, 'notice_finished', null, null, self::counts($incident));
        }

        return $handled;
    }

    /** Notice states of an incident's subjects. @return array<string, int> */
    public static function counts(BreachIncident $incident): array
    {
        return BreachIncidentSubject::query()->where('incident_id', $incident->getKey())
            ->selectRaw('notice_status, count(*) as n')->groupBy('notice_status')->pluck('n', 'notice_status')->map(fn ($n) => (int) $n)->all();
    }

    /** The person a subject's notice goes to: the user, or a business's owner. */
    private static function recipient(BreachIncidentSubject $subject): ?User
    {
        return match ($subject->subject_type) {
            'user' => User::query()->find($subject->subject_id),
            'business' => Business::query()->find($subject->subject_id)?->owner,
            default => null,
        };
    }

    /** FR-M26.08-10 / MSG-M26.08-11: party subjects are told to their business's owner. */
    private static function tellOwner(BreachIncident $incident, string $businessId, array $rows): int
    {
        $owner = Business::query()->find($businessId)?->owner;
        $ids = array_map(fn ($r) => $r->subject_id, $rows);

        if ($owner === null || $owner->status === 'deleted') {
            BreachIncidentSubject::query()->whereIn('id', array_map(fn ($r) => $r->id, $rows))->update(['notice_status' => 'not_contactable', 'notice_error' => 'no_owner', 'updated_at' => now()]);

            return count($rows);
        }

        $max = (int) BreachSettings::get('party_names_max');
        $names = DB::table('parties')->whereIn('id', $ids)->orderBy('name')->limit($max)->pluck('name')->all();
        $l = in_array($owner->locale, ['bn', 'en'], true) ? $owner->locale : 'bn';
        $vars = (array) $incident->notice_vars;
        $text = __('breaches.msg.owner_party_notice', [
            'n' => \App\Support\Display::number((string) count($rows)),
            'what_data' => (string) ($vars['what_data_'.$l] ?? ''),
            'names' => implode(', ', $names).(count($rows) > count($names) ? ' …' : ''),
            'what_happened' => (string) ($vars['what_happened_'.$l] ?? ''),
        ], $l);

        Notice::inApp($owner, $text);
        BreachIncidentSubject::query()->whereIn('id', array_map(fn ($r) => $r->id, $rows))
            ->update(['notice_status' => 'not_required', 'notified_at' => now(), 'updated_at' => now()]);

        return count($rows);
    }
}
