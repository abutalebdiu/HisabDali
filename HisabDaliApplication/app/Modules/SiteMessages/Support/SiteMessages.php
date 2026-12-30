<?php

namespace App\Modules\SiteMessages\Support;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ServiceBookings\Support\ServiceNumbers;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Modules\SiteMessages\Models\SiteMessageNote;
use App\Support\Access\PlatformRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What people send to HisabDali from the website: the contact page and a
 * wish for a service. The only place that writes site_messages. Saved first,
 * then the admins hear of it in their app; one answers by phone and writes
 * here what was done. The page says "sent" only when the row is there.
 *
 *     new ─▶ working ─▶ done
 *       └──────┴──────▶ spam       (done and spam can be opened again)
 *
 * Added by hand (batch 20).
 */
final class SiteMessages
{
    private const DEFAULTS = [
        // The promise: an answer within so many hours.
        'answer_hours' => 24,
        // From one mobile number in a day.
        'per_day' => 5,
        // The same words again within so many minutes are the same message (a double press).
        'same_minutes' => 10,
        // Months after it was closed, then it is deleted.
        'keep_months' => 12,
        'per_page' => 25,
        'job_time' => '04:10',
    ];

    public static function setting(string $key): mixed
    {
        return config('hisabdali.site_messages.'.$key, self::DEFAULTS[$key]);
    }

    /**
     * @param  array{name: string, mobile: string, subject: string, body?: ?string, details?: array<string, mixed>}  $data
     *
     * @throws SiteMessageException many
     */
    public static function send(string $kind, array $data, ?User $user): SiteMessage
    {
        return DB::transaction(function () use ($kind, $data, $user) {
            $mobile = (string) Mobile::normalize($data['mobile']);
            // One after the other for one number: the count of the day, and a double press.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['site_messages.'.$mobile]);
            $mine = fn () => SiteMessage::query()->where('mobile', $mobile);
            $details = array_filter($data['details'] ?? [], fn ($v) => $v !== null && $v !== '');
            $same = $mine()->where('kind', $kind)->where('created_at', '>', now()->subMinutes((int) self::setting('same_minutes')))->orderByDesc('created_at')->get()
                ->first(fn (SiteMessage $m) => $m->name === $data['name'] && $m->subject === $data['subject'] && (string) $m->body === (string) ($data['body'] ?? '') && (array) $m->details == $details);

            if ($same !== null) {
                return $same;
            }

            if ($mine()->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count() >= (int) self::setting('per_day')) {
                throw new SiteMessageException('many', ['count' => Display::number((int) self::setting('per_day'))]);
            }

            $row = new SiteMessage;
            $row->forceFill([
                'number' => self::nextNumber($kind), 'kind' => $kind, 'user_id' => $user?->getKey(), 'name' => $data['name'], 'mobile' => $mobile, 'subject' => $data['subject'],
                'body' => $data['body'] ?? null, 'details' => $details, 'locale' => app()->getLocale() === 'en' ? 'en' : 'bn', 'due_by' => now()->addHours((int) self::setting('answer_hours')),
            ])->save();
            DB::afterCommit(fn () => self::tellAdmins($row));

            return $row->refresh();
        });
    }

    /** An admin takes it, writes what was done, closes it or opens it again. @throws SiteMessageException state, note */
    public static function work(string $id, string $state, ?string $note, string $adminId): SiteMessage
    {
        return DB::transaction(function () use ($id, $state, $note, $adminId) {
            $row = SiteMessage::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $note = trim((string) $note) === '' ? null : trim((string) $note);

            // Nothing goes back to "new"; one that is closed is only opened again.
            if ($state === SiteMessage::NEW || (! $row->isOpen() && $state !== SiteMessage::WORKING)) {
                throw new SiteMessageException('state');
            }

            // Closing needs a word, and so does a note alone.
            if ($note === null && ($state !== SiteMessage::WORKING || $row->state === SiteMessage::WORKING)) {
                throw new SiteMessageException('note');
            }

            $before = $row->state;
            $row->forceFill(['state' => $state, 'taken_by' => $adminId, 'closed_at' => in_array($state, SiteMessage::CLOSED, true) ? now() : null])->save();
            (new SiteMessageNote)->forceFill(['site_message_id' => $row->getKey(), 'admin_id' => $adminId, 'state' => $state, 'note' => $note, 'created_at' => now()])->save();
            Audit::record('platform.site_message.'.$state, $row, summary: __('site_messages.audit.'.$state, ['number' => $row->number], 'bn'), changes: ['state' => [$before, $state]], business: false);

            return $row->refresh();
        });
    }

    /** The whole number, to call: who looked is written down. */
    public static function number(SiteMessage $message): string
    {
        Audit::record('platform.site_message.number_shown', $message, summary: __('site_messages.audit.number', ['number' => $message->number], 'bn'), business: false);

        return $message->localMobile();
    }

    /** The nightly job: what was closed long ago goes. */
    public static function run(): int
    {
        return \App\Support\Privacy\Retention::free(SiteMessage::query(), 'messages', people: ['user_id'])->whereIn('state', SiteMessage::CLOSED)->where('closed_at', '<', \App\Support\Privacy\Retention::before('messages', now()->subMonthsNoOverflow(max(1, (int) self::setting('keep_months')))))->delete();
    }

    /** M01.05: they go with the account. */
    public static function forget(string $userId): void
    {
        SiteMessage::query()->where('user_id', $userId)->delete();
    }

    /** Waiting longer than promised (also for the review before the launch). */
    public static function late(): int
    {
        return SiteMessage::query()->open()->where('due_by', '<=', now())->count();
    }

    // -------------------------------------------------------------- inside

    private static function tellAdmins(SiteMessage $row): void
    {
        try {
            $roles = PlatformRoles::rolesFor('admin.site_message.view');
            $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
                ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

            if ($admins !== []) {
                // Neither the name nor the words: a notice may stand on a locked phone.
                Notify::send(null, $admins, 'site_message.for_support', ['title_key' => 'site_messages.notice.'.$row->kind.'_title', 'body_key' => 'site_messages.notice.body', 'number' => $row->number, '_dedupe' => (string) $row->getKey()],
                    route('admin.site_messages.show', $row->number, absolute: false));
            }
        } catch (Throwable $e) {
            Log::warning('site_messages.notice failed', ['number' => $row->number, 'error' => $e->getMessage()]);
        }
    }

    private static function nextNumber(string $kind): string
    {
        // Batch 22: a request for a service shares its row of numbers with the bookings (M81.04).
        if ($kind === SiteMessage::SERVICE) {
            return ServiceNumbers::next();
        }

        DB::select("SELECT pg_advisory_xact_lock(hashtext('site_messages.number'))");
        $now = Carbon::now('Asia/Dhaka');
        [$stem, $pad] = ['MS-'.$now->format('y').'-', 6];
        $last = DB::table('site_messages')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) substr((string) $last, strlen($stem)) + 1), $pad, '0', STR_PAD_LEFT);
    }
}
