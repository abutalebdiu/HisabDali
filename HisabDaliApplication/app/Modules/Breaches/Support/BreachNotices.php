<?php

namespace App\Modules\Breaches\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Models\BreachIncidentSubject;
use App\Modules\Notifications\Support\Render;
use App\Modules\Privacy\Support\Consents;
use App\Modules\SmsPacks\Support\GatewayCosts;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
 *  - plan() and test(): how many people, SMS and taka before the press, and
 *    the notice to the admin alone, as often as wanted (batch 49);
 *  - wave(): at most breach.notice_batch_per_minute subjects get the in-app
 *    notice (pinned) and the push; then the SMS go, within the day cap
 *    (FR-M26.08-11; the rest wait for the next day, MSG-M26.08-15). A minor's
 *    guardian on record gets an SMS too (FR-M26.08-12); a business's notice
 *    goes to its owner; parties are told to the owner of their business with
 *    their names (MSG-M26.08-11) and become not_required; a deleted user, or
 *    a locked one without an SMS, is not_contactable. runWaves() runs every
 *    minute (routes/console.php).
 *    The state of an SMS is the gateway's answer: a failed one is tried again
 *    after sms_retry_minutes, notice_retries times in all, then it is failed.
 *    While the server cannot send SMS at all, they wait and nothing is lost.
 *    Two rounds at once: a subject is locked before it is told, and only one
 *    round sends SMS at a time.
 *  - pause() / resume(): a Super admin stops a wave halfway (§9); looked at
 *    before each person and each SMS.
 */
final class BreachNotices
{
    /** Purpose of the SMS in otp_requests: counted for the day cap. */
    public const PURPOSE = 'breach';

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
     * the first wave's count. $seen: seal() of what the page showed; when the
     * text, the ways or the list changed since, nothing goes.
     *
     * @throws BreachException
     */
    public static function approve(BreachIncident $incident, ?string $stepUpCode, User $actor, ?string $seen = null): int
    {
        // Checked before the code is used, and again under the lock: another admin may press or change something meanwhile.
        self::mayStart($incident, $seen);
        Breaches::stepUp($actor, $stepUpCode);

        DB::transaction(function () use ($incident, $actor, $seen) {
            $row = BreachIncident::query()->lockForUpdate()->findOrFail($incident->getKey());
            self::mayStart($row, $seen);
            $row->forceFill(['notice_approved_at' => now(), 'notice_approved_by' => $actor->getKey(), 'notice_paused_at' => null])->save();
            $pending = BreachIncidentSubject::query()->where('incident_id', $row->getKey())->where('notice_status', 'pending')->count();
            Breaches::event($row, 'notice_approved', $actor, null, ['channels' => (array) $row->notice_channels, 'pending' => $pending]);
            Audit::record('admin.breach.notice_sent', $row, summary: __('breaches.audit.notice_approved', ['ref' => $row->ref, 'n' => $pending], 'bn'),
                meta: ['ref' => $row->ref, 'channels' => (array) $row->notice_channels, 'subjects' => $pending], business: false, actor: $actor);
        });

        return self::wave($incident->fresh(), (int) BreachSettings::get('sms_at_press'));
    }

    /** @throws BreachException */
    private static function mayStart(BreachIncident $incident, ?string $seen): void
    {
        // AC-M26.08-02: no lawyer review → refused, nothing sent.
        if (! $incident->lawyerReviewed()) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.lawyer_review_required'));
        }

        if ($incident->isClosed() || $incident->notice_approved_at !== null || $incident->notify_needed !== 'yes') {
            throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
        }

        if (! self::complete($incident)) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.notice_incomplete'));
        }

        if ($seen !== null && ! hash_equals(self::seal($incident), $seen)) {
            throw new BreachException('VERSION_CONFLICT', __('breaches.msg.version_conflict'));
        }
    }

    /** What the admin sees before the press, in a few letters: the texts, the ways and how many stand in the list. */
    public static function seal(BreachIncident $incident): string
    {
        $vars = (array) $incident->notice_vars;
        ksort($vars);
        $pending = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('notice_status', 'pending')->count();

        return substr(hash('sha256', json_encode([$vars, array_values((array) $incident->notice_channels), $pending], JSON_THROW_ON_ERROR)), 0, 24);
    }

    /**
     * Who a press would reach now, and what it costs HisabDali at the price
     * per SMS part of M24.12: people (each once), owners told about parties,
     * guardians, SMS, parts and taka in paisa.
     *
     * @return array{people: int, owners: int, guardians: int, sms: int, segments: int, cost: int}
     */
    public static function plan(BreachIncident $incident): array
    {
        $rows = fn (string $type) => DB::table('breach_incident_subjects')->where('incident_id', $incident->getKey())->where('notice_status', 'pending')->where('subject_type', $type);
        $ids = $rows('user')->select('subject_id as uid')->union(DB::table('businesses')->whereIn('id', $rows('business')->select('subject_id'))->select('owner_id as uid'));
        $people = DB::table('users')->whereIn('id', $ids)->where('status', '!=', 'deleted');
        $guardians = DB::table('consents')->where('by_guardian', true)->whereNotNull('guardian_mobile_enc')->whereIn('user_id', (clone $people)->where('is_minor', true)->select('id'))->distinct()->count('user_id');
        $n = ['bn' => 0, 'en' => 0];

        foreach ((clone $people)->selectRaw("case when locale = 'en' then 'en' else 'bn' end as l, count(*) as n")->groupBy('l')->pluck('n', 'l') as $l => $count) {
            $n[$l] = (int) $count;
        }

        $sms = in_array('sms', (array) $incident->notice_channels, true);
        $segments = ! $sms ? 0 : $n['bn'] * BreachMessenger::segments(BreachMessenger::smsText('bn')) + $n['en'] * BreachMessenger::segments(BreachMessenger::smsText('en'))
            + $guardians * BreachMessenger::segments(BreachMessenger::guardianText());

        return [
            'people' => array_sum($n), 'owners' => $rows('party')->distinct()->count('business_id'), 'guardians' => $guardians,
            'sms' => $sms ? array_sum($n) + $guardians : 0, 'segments' => $segments, 'cost' => (int) ceil($segments * GatewayCosts::nonMaskingE4() / 100),
        ];
    }

    /**
     * The notice as people would get it, to the admin alone. Returns whether
     * the SMS went; null when SMS is not among the channels.
     *
     * @throws BreachException
     */
    public static function test(BreachIncident $incident, User $actor): ?bool
    {
        if ($incident->isClosed() || $incident->notice_approved_at !== null || $incident->notify_needed !== 'yes') {
            throw new BreachException('INVALID_TRANSITION', __('breaches.msg.invalid_transition'));
        }

        if (! self::complete($incident)) {
            throw new BreachException('VALIDATION_FAILED', __('breaches.msg.notice_incomplete'));
        }

        BreachMessenger::person($incident, $actor, (array) $incident->notice_channels, true);
        $sms = in_array('sms', (array) $incident->notice_channels, true) ? BreachMessenger::sms($actor->mobile, $actor->locale, 'breach_test') : null;
        Breaches::event($incident, 'notice_tested', $actor, null, ['sms' => $sms]);

        return $sms;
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

        return self::wave($incident->fresh(), (int) BreachSettings::get('sms_at_press'));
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

    /** SMS still allowed today (Asia/Dhaka day) under breach.sms_daily_cap: guardians count, tests to oneself and SMS that failed do not. */
    public static function smsLeftToday(): int
    {
        return max(0, (int) BreachSettings::get('sms_daily_cap') - CodeSms::noticesToday(self::PURPOSE));
    }

    /** One wave: at most notice_batch_per_minute subjects, and $sms SMS (null: as the day and the batch allow). Returns subjects told or done with. */
    public static function wave(BreachIncident $incident, ?int $sms = null): int
    {
        if (! self::running($incident)) {
            return 0;
        }

        $handled = self::tellSubjects($incident);
        $sent = self::sendSms($incident, $sms);
        $waiting = self::waiting($incident)->count();

        // Nothing done is no line in the history: a round comes every minute.
        if ($handled + $sent > 0) {
            Breaches::event($incident, 'notice_wave', null, null, ['handled' => $handled, 'sms' => $sent, 'sms_waiting' => $waiting]);
        }

        if ($waiting > 0 && CodeSms::canSend() && self::smsLeftToday() === 0) {
            BreachMessenger::adminsInApp(__('breaches.msg.sms_cap', ['n' => Display::number((string) $waiting)], 'bn'), 'approve', $incident,
                $incident->ref.':cap:'.now('Asia/Dhaka')->toDateString());
        }

        if (Breaches::pendingCount($incident) === 0
            && BreachIncident::query()->whereKey($incident->getKey())->whereNull('users_notified_at')->update(['users_notified_at' => now()]) > 0) {
            Breaches::event($incident, 'notice_finished', null, null, self::counts($incident));
        }

        return $handled;
    }

    /** Approved, not paused, not closed: asked of the database, so a pause holds in the middle of a round. */
    private static function running(BreachIncident $incident): bool
    {
        return BreachIncident::query()->whereKey($incident->getKey())->whereNotNull('notice_approved_at')->whereNull('notice_paused_at')
            ->where('status', '!=', 'closed')->where('notify_needed', 'yes')->exists();
    }

    /** The notice in the app: one batch of the subjects still pending. */
    private static function tellSubjects(BreachIncident $incident): int
    {
        $handled = 0;
        $owners = [];
        $subjects = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('notice_status', 'pending')
            ->orderBy('id')->limit((int) BreachSettings::get('notice_batch_per_minute'))->get(['id', 'subject_type', 'business_id']);

        foreach ($subjects as $subject) {
            if ($subject->subject_type === 'party') {
                $owners[(string) $subject->business_id] = true;
            } elseif (! self::running($incident)) {
                return $handled;
            } else {
                $handled += self::attempt([$subject->id], fn () => self::tellPerson($incident, (int) $subject->id));
            }
        }

        foreach (array_keys($owners) as $businessId) {
            if (! self::running($incident)) {
                break;
            }

            $ids = fn () => BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('notice_status', 'pending')
                ->where('subject_type', 'party')->where('business_id', $businessId);
            $handled += self::attempt($ids()->pluck('id')->all(), fn () => self::tellOwner($incident, (string) $businessId, $ids()->orderBy('id')->lockForUpdate()->get()));
        }

        return $handled;
    }

    /** One transaction; a fault counts as one try of these subjects, and after notice_retries tries they are failed. @param list<int> $ids */
    private static function attempt(array $ids, callable $work): int
    {
        try {
            return DB::transaction(fn () => $work());
        } catch (Throwable $e) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                BreachIncidentSubject::query()->whereIn('id', $chunk)->where('notice_status', 'pending')->update([
                    'notice_attempts' => DB::raw('notice_attempts + 1'), 'updated_at' => now(), 'notice_error' => Str::limit(class_basename($e), 60, ''),
                    'notice_status' => DB::raw("case when notice_attempts + 1 >= ".(int) BreachSettings::get('notice_retries')." then 'failed' else 'pending' end"),
                ]);
            }

            return count($ids);
        }
    }

    private static function tellPerson(BreachIncident $incident, int $id): int
    {
        $subject = BreachIncidentSubject::query()->lockForUpdate()->find($id);

        // Another round has told this one.
        if ($subject === null || $subject->notice_status !== 'pending') {
            return 0;
        }

        $channels = (array) $incident->notice_channels;
        $user = self::recipient($subject);
        $sms = in_array('sms', $channels, true) && $user !== null && $user->status !== 'deleted' && filled($user->mobile);
        $told = $user !== null && $user->status !== 'deleted' && BreachMessenger::person($incident, $user, $channels);

        if (! $told && ! $sms) {
            $subject->forceFill(['notice_status' => 'not_contactable', 'notice_error' => 'no_recipient'])->save();

            return 1;
        }

        // FR-M26.08-12: a minor's guardian too.
        $guardian = in_array('sms', $channels, true) && $user->is_minor && filled(Consents::guardianOnRecord($user)['mobile'] ?? null);
        $subject->forceFill(['notice_status' => 'sent', 'notified_at' => now(), 'notice_attempts' => $subject->notice_attempts + 1, 'notice_error' => null, 'told_user_id' => $user->getKey(),
            'sms_status' => $sms ? 'waiting' : null, 'guardian_sms' => $guardian ? 'waiting' : null, 'sms_attempts' => 0, 'sms_try_after' => null])->save();

        return 1;
    }

    private static function waiting(BreachIncident $incident): Builder
    {
        return BreachIncidentSubject::query()->where('incident_id', $incident->getKey())
            ->where(fn ($q) => $q->where('sms_status', 'waiting')->orWhere('guardian_sms', 'waiting'));
    }

    /** The SMS that wait, by one round at a time. Returns SMS the gateway took. */
    private static function sendSms(BreachIncident $incident, ?int $limit): int
    {
        if (! CodeSms::canSend()) {
            return 0;
        }

        $seconds = (int) BreachSettings::get('sms_round_seconds');
        $lock = Cache::lock('breach-notice-sms', $seconds + 240);

        if (! $lock->get()) {
            return 0;
        }

        try {
            $batch = (int) BreachSettings::get('notice_batch_per_minute');
            $left = min(self::smsLeftToday(), $limit ?? $batch);
            $until = hrtime(true) + $seconds * 1_000_000_000;
            $sent = 0;
            $ids = $left < 1 ? [] : self::waiting($incident)->where(fn ($q) => $q->whereNull('sms_try_after')->orWhere('sms_try_after', '<=', now()))
                ->orderBy('id')->limit(min($batch, $left))->pluck('id');

            foreach ($ids as $id) {
                if ($left - $sent < 1 || hrtime(true) > $until || ! self::running($incident)) {
                    break;
                }

                $sent += self::sendOne($incident, BreachIncidentSubject::query()->findOrFail($id), $left - $sent);
            }

            return $sent;
        } finally {
            $lock->release();
        }
    }

    /** The SMS to the person and, for a minor, to the guardian: each only once. */
    private static function sendOne(BreachIncident $incident, BreachIncidentSubject $subject, int $left): int
    {
        // Taken before it is sent: a round that dies between the gateway's answer and our row, or a second round, does not send it every minute.
        $before = $subject->sms_attempts;
        $attempts = $before + 1;
        $pauses = array_values((array) BreachSettings::get('sms_retry_minutes'));
        $again = now()->addMinutes((int) ($pauses[$attempts - 1] ?? end($pauses) ?: 60));
        $mine = BreachIncidentSubject::query()->whereKey($subject->getKey())->where('sms_attempts', $before)
            ->where(fn ($q) => $q->where('sms_status', 'waiting')->orWhere('guardian_sms', 'waiting'))->where(fn ($q) => $q->whereNull('sms_try_after')->orWhere('sms_try_after', '<=', now()))
            ->update(['sms_attempts' => $attempts, 'sms_try_after' => $again]);

        if ($mine !== 1) {
            return 0;
        }

        $subject->refresh();
        $user = $subject->told_user_id === null ? null : User::query()->find($subject->told_user_id);
        $gone = $user === null || $user->status === 'deleted';
        $sent = 0;
        $missed = false;

        foreach (['sms_status' => fn () => BreachMessenger::sms($user->mobile, $user->locale),
            'guardian_sms' => fn () => BreachMessenger::guardianSms((string) (Consents::guardianOnRecord($user)['mobile'] ?? ''))] as $field => $send) {
            if ($subject->{$field} !== 'waiting') {
                continue;
            }

            if ($gone) {
                $subject->{$field} = 'failed';
                $subject->notice_error = 'no_recipient';
            } elseif (BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->where('told_user_id', $user->getKey())->where($field, 'sent')->exists()) {
                $subject->{$field} = 'same';
            } elseif ($sent >= $left) {
                continue;
            } elseif (self::went($send)) {
                $subject->{$field} = 'sent';
                $subject->sms_sent_at = now();
                $sent++;
            } else {
                $missed = true;
            }

            // Written at once: a round that breaks off here does not send this one again.
            $subject->save();
        }

        if (! $missed) {
            // Only a failed try counts as one.
            $subject->forceFill(['sms_attempts' => $before, 'sms_try_after' => null])->save();
        } else {
            $over = $attempts >= (int) BreachSettings::get('notice_retries');
            $subject->forceFill(['notice_error' => 'sms_not_taken'] + ($over ? ['sms_try_after' => null] : [])
                + ($over ? array_map(fn () => 'failed', array_filter(['sms_status' => $subject->sms_status, 'guardian_sms' => $subject->guardian_sms], fn ($s) => $s === 'waiting')) : []))->save();
        }

        return $sent;
    }

    /** A fault with one person (a guardian's number that cannot be opened) is a failed try of that one, and never stops the others. */
    private static function went(callable $send): bool
    {
        try {
            return (bool) $send();
        } catch (Throwable $e) {
            Log::warning('breach.sms_fault', ['error' => $e::class]);

            return false;
        }
    }

    /** What became of the SMS, the guardians' with them. @return array<string, int> */
    public static function smsCounts(BreachIncident $incident): array
    {
        $out = [];

        foreach (['sms_status', 'guardian_sms'] as $field) {
            foreach (BreachIncidentSubject::query()->where('incident_id', $incident->getKey())->whereNotNull($field)->selectRaw($field.' as s, count(*) as n')->groupBy($field)->pluck('n', 's') as $state => $n) {
                $out[$state] = ($out[$state] ?? 0) + (int) $n;
            }
        }

        return $out;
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

    /** FR-M26.08-10 / MSG-M26.08-11: party subjects are told to their business's owner, all of one business in one notice. @param Collection<int, BreachIncidentSubject> $rows */
    private static function tellOwner(BreachIncident $incident, string $businessId, Collection $rows): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }

        $owner = Business::query()->find($businessId)?->owner;
        $done = fn (array $fill) => $rows->pluck('id')->chunk(1000)->each(fn ($ids) => BreachIncidentSubject::query()->whereIn('id', $ids)->update($fill + ['updated_at' => now()]));

        if ($owner === null || $owner->status !== 'active') {
            $done(['notice_status' => 'not_contactable', 'notice_error' => 'no_owner']);

            return $rows->count();
        }

        $names = DB::table('parties')->whereIn('id', $rows->take(1000)->pluck('subject_id'))->orderBy('name')->limit((int) BreachSettings::get('party_names_max'))->pluck('name')->all();
        $l = in_array($owner->locale, ['bn', 'en'], true) ? $owner->locale : 'bn';
        $vars = (array) $incident->notice_vars;
        $text = __('breaches.msg.owner_party_notice', [
            'n' => Render::digits((string) $rows->count(), $l),
            'what_data' => (string) ($vars['what_data_'.$l] ?? ''),
            'names' => implode(', ', $names).($rows->count() > count($names) ? ' …' : ''),
            'what_happened' => (string) ($vars['what_happened_'.$l] ?? ''),
        ], $l);

        Notice::inApp($owner, $text, ['type' => 'security.breach_owner_parties', 'title' => __('breaches.msg.owner_party_title', [], $l), 'pinned' => true,
            'push' => in_array('push', (array) $incident->notice_channels, true), 'dedupe' => $incident->ref.':p:'.$rows->first()->id]);
        $done(['notice_status' => 'not_required', 'notified_at' => now(), 'told_user_id' => $owner->getKey()]);

        return $rows->count();
    }
}
