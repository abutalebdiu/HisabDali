<?php

namespace App\Modules\QrMessages\Support;

use App\Models\Business;
use App\Modules\AdChats\Support\AdWarnings;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageBlock;
use App\Modules\QrMessages\Models\QrMessageLine;
use App\Modules\QrMessages\Models\QrMessageReport;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M35.04 Messages to the owner from the page behind a QR code: the only
 * writer of qr_messages and its lines.
 *
 *  - anybody writes, without signing in; the business never learns who: no
 *    row it can see, no copy of its data and no line of its audit log holds
 *    an account, a network or a phone, but the number the sender gave for a
 *    call back;
 *  - the sender reads the answer behind a private link. It is made for the
 *    empty form already, so that a double press gives the same link, and only
 *    its hash is kept;
 *  - words are not refused: a complaint must be able to say what happened.
 *    What may be a trap is marked for the reader (AdWarnings, as in talks
 *    about ads);
 *  - what is new for the business is told once until it looks;
 *  - run() closes what nobody wrote in for close_days and deletes what was
 *    closed keep_months ago, never one with an open report.
 *
 * Locks: the code, the network, the account (only for a new one); then the
 * message; then its number. Added by hand (batch 23).
 */
final class QrMessages
{
    /** No 0/o, 1/l/i, as in the codes themselves. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public const LINK_LENGTH = 40;

    /** The same words again within so many seconds are one line (pressed twice). */
    private const SAME_SECONDS = 15;

    public static function newLink(): string
    {
        $link = '';

        for ($i = 0; $i < self::LINK_LENGTH; $i++) {
            $link .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return $link;
    }

    /** The message behind a private link, or null. */
    public static function byLink(string $link): ?QrMessage
    {
        return QrMessage::withoutGlobalScope('business')->where('token_hash', self::hash($link))->with('code')->first();
    }

    /**
     * The first message from the page of a code.
     *
     * @param  array{topic: string, body: ?string, mobile?: ?string, happened_on?: ?string, link: string}  $data
     * @return string the private link: the one of the form, or a new one when that was used for something else
     *
     * @throws QrMessageException off, topic, not_now, many_code, many_network, many_account, photo
     */
    public static function send(QrCode $code, array $data, ?UploadedFile $photo, QrSender $sender): string
    {
        if (! QrMessageSwitch::open($code)) {
            throw new QrMessageException('off');
        }

        if (! in_array($data['topic'], QrMessageSwitch::topics($code), true)) {
            throw new QrMessageException('topic', field: 'topic');
        }

        $link = self::linkFor($code, $data);
        self::withPhoto($photo, fn (?string $path) => DB::transaction(function () use ($code, $data, $link, $sender, $path) {
            self::lock('code', (string) $code->getKey());
            self::lock('network', $sender->network);
            self::lock('user', $sender->userId());

            // The same press a moment ago: that one is the message.
            if (QrMessage::withoutGlobalScope('business')->where('token_hash', self::hash($link))->exists()) {
                return null;
            }

            self::mayBegin($code, $sender);
            $message = new QrMessage;
            $message->forceFill([
                'number' => self::nextNumber(), 'business_id' => $code->business_id, 'qr_code_id' => $code->getKey(), 'kind' => $code->kind, 'subject_id' => $code->subject_id,
                'subject_name' => mb_substr(QrSubjects::label(QrSubjects::of($code))['name'], 0, 200), 'topic' => $data['topic'],
                'happened_on' => $data['topic'] === 'complaint' && QrMessageSwitch::isVehicle($code) ? ($data['happened_on'] ?? self::today()) : null,
                'token_hash' => self::hash($link), 'user_id' => $sender->userId(), 'network_hash' => $sender->network, 'mobile' => $data['mobile'] ?? null, 'last_at' => now(),
            ])->save();
            self::say($message, QrMessageLine::SENDER, $data['body'], $path, null);

            return $message;
        }));

        return $link;
    }

    /** One more line of the sender, behind the link. @throws QrMessageException off, over, wait, photo */
    public static function reply(QrMessage $message, ?string $body, ?UploadedFile $photo, QrSender $sender): void
    {
        if ($message->code === null || ! QrMessageSwitch::goesOn($message->code)) {
            throw new QrMessageException('off');
        }

        self::withPhoto($photo, fn (?string $path) => DB::transaction(function () use ($message, $body, $path, $sender) {
            $row = self::locked($message);

            if (! self::senderMay($row)) {
                throw new QrMessageException('over');
            }

            if ($path === null && self::same($row, QrMessageLine::SENDER, $body)) {
                return null;
            }

            $answered = (int) $row->lines()->where('side', QrMessageLine::OWNER)->max('line_no');
            $most = (int) QrMessageSettings::get('per_talk');

            if ($row->last_no - $answered >= $most) {
                throw new QrMessageException('wait', ['count' => Display::number($most)]);
            }

            $row->network_hash = $sender->network;

            return self::say($row, QrMessageLine::SENDER, $body, $path, null);
        }));
    }

    /** The business answers. @throws QrMessageException closed */
    public static function answer(QrMessage $message, string $body, string $userId): void
    {
        DB::transaction(function () use ($message, $body, $userId) {
            $row = self::locked($message);

            if (! $row->isOpen()) {
                throw new QrMessageException('closed');
            }

            if (! self::same($row, QrMessageLine::OWNER, $body)) {
                self::say($row, QrMessageLine::OWNER, $body, null, $userId);
                self::note('answered', $row);
            }
        });
    }

    public static function close(QrMessage $message, string $userId): void
    {
        DB::transaction(function () use ($message, $userId) {
            $row = self::locked($message);

            if (self::shut($row, $userId)) {
                self::note('closed', $row);
            }
        });
    }

    /** @throws QrMessageException blocked, stopped */
    public static function reopen(QrMessage $message): void
    {
        DB::transaction(function () use ($message) {
            $row = self::locked($message);

            if (QrMessageBlocks::has($row)) {
                throw new QrMessageException('blocked');
            }

            self::open($row) && self::note('reopened', $row);
        });
    }

    /** The business does not want to hear this sender any more; the talk ends with it. */
    public static function block(QrMessage $message, string $userId): void
    {
        DB::transaction(function () use ($message, $userId) {
            $row = self::locked($message);

            if (QrMessageBlocks::put($row, false, $userId)) {
                self::shut($row, $userId);
                self::note('blocked', $row);
            }
        });
    }

    /** Heard again, and the talk goes on. @throws QrMessageException stopped */
    public static function unblock(QrMessage $message): void
    {
        DB::transaction(function () use ($message) {
            $row = self::locked($message);

            if (QrMessageBlocks::take($row, false)) {
                self::open($row);
                self::note('unblocked', $row);
            }
        });
    }

    /** This side has it open: nothing is new any more. */
    public static function read(QrMessage $message, string $side): void
    {
        $column = $side === QrMessageLine::OWNER ? 'owner_unread' : 'sender_unread';

        if ($message->getAttribute($column) > 0) {
            QrMessage::withoutGlobalScope('business')->whereKey($message->getKey())->where('last_no', $message->last_no)->update([$column => 0]);
        }
    }

    /** May the sender still write here? What stands in the way (closed, blocked) is not told apart to them. */
    public static function senderMay(QrMessage $message): bool
    {
        return $message->isOpen() && ! QrMessageBlocks::stops((string) $message->business_id, $message->user_id, null, (string) $message->getKey());
    }

    /**
     * An account is deleted (M01.05): who wrote is nowhere any more, the
     * number they gave and their pictures go. The words stay for the
     * business, which never knew who it was, until their own day comes.
     */
    public static function forget(string $userId): void
    {
        $ids = QrMessage::withoutGlobalScope('business')->where('user_id', $userId)->orderBy('id')->lockForUpdate()->pluck('id')->all();
        $pictures = QrMessageLine::withoutGlobalScope('business')->whereIn('qr_message_id', $ids)->where('side', QrMessageLine::SENDER)->whereNotNull('photo_path');
        $paths = (clone $pictures)->pluck('photo_path')->all();
        $pictures->update(['photo_path' => null]);
        QrMessage::withoutGlobalScope('business')->whereIn('id', $ids)->update(['user_id' => null, 'network_hash' => null, 'mobile_enc' => null, 'mobile_last4' => null]);
        QrMessageBlock::query()->where('user_id', $userId)->update(['user_id' => null]);
        DB::afterCommit(fn () => QrMessagePhotos::remove($paths));
    }

    /** The job of each night: @return int how many were deleted */
    public static function run(): int
    {
        $today = Carbon::now('Asia/Dhaka')->startOfDay()->utc()->toDateTimeString();
        QrSender::forgetSalts();
        QrMessage::withoutGlobalScope('business')->whereNotNull('network_hash')->where('last_at', '<', $today)->update(['network_hash' => null]);
        // Closed by itself: closed_by stays empty.
        QrMessage::withoutGlobalScope('business')->where('state', QrMessage::OPEN)->where('last_at', '<', now()->subDays((int) QrMessageSettings::get('close_days')))
            ->update(['state' => QrMessage::CLOSED, 'closed_at' => now(), 'closed_by' => null]);
        $gone = 0;

        $old = \App\Support\Privacy\Retention::before('messages', now()->subMonthsNoOverflow((int) QrMessageSettings::get('keep_months')));

        foreach (\App\Support\Privacy\Retention::free(QrMessage::withoutGlobalScope('business'), 'messages', 'business_id', ['user_id'])->where('state', QrMessage::CLOSED)->where('closed_at', '<', $old)->orderBy('id')->pluck('id') as $id) {
            try {
                $gone += self::remove((string) $id);
            } catch (Throwable $e) {
                Log::warning('qr_messages.purge failed', ['message' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        QrMessageBlocks::clean($today);

        return $gone;
    }

    /** @internal under the message's lock: also when HisabDali stops the sender */
    public static function shut(QrMessage $row, ?string $userId): bool
    {
        return $row->isOpen() && $row->forceFill(['state' => QrMessage::CLOSED, 'closed_at' => now(), 'closed_by' => $userId, 'owner_unread' => 0])->save();
    }

    // -------------------------------------------------------------- inside

    /** @throws QrMessageException stopped */
    private static function open(QrMessage $row): bool
    {
        if (QrMessageBlocks::stopped($row)) {
            throw new QrMessageException('stopped');
        }

        return ! $row->isOpen() && $row->forceFill(['state' => QrMessage::OPEN, 'closed_at' => null, 'closed_by' => null, 'last_at' => now()])->save();
    }

    /** @throws QrMessageException not_now, many_code, many_network, many_account */
    private static function mayBegin(QrCode $code, QrSender $sender): void
    {
        if (QrMessageBlocks::stops((string) $code->business_id, $sender->userId(), $sender->network)) {
            throw new QrMessageException('not_now');
        }

        foreach (['code' => ['qr_code_id', (string) $code->getKey()], 'network' => ['network_hash', $sender->network], 'account' => ['user_id', $sender->userId()]] as $limit => [$column, $value]) {
            if ($value !== null && QrMessage::withoutGlobalScope('business')->where($column, $value)->where('created_at', '>', now()->subDay())->count() >= (int) QrMessageSettings::get('per_'.$limit)) {
                throw new QrMessageException('many_'.$limit);
            }
        }
    }

    /** Under the message's lock. */
    private static function say(QrMessage $row, string $side, ?string $body, ?string $path, ?string $userId): QrMessage
    {
        $owner = $side === QrMessageLine::OWNER;
        (new QrMessageLine)->forceFill([
            'qr_message_id' => $row->getKey(), 'business_id' => $row->business_id, 'line_no' => $row->last_no + 1, 'side' => $side, 'written_by' => $owner ? $userId : null,
            'body' => blank($body) ? null : $body, 'photo_path' => $path, 'warnings' => AdWarnings::of((string) $body), 'created_at' => now(),
        ])->save();
        $new = ! $owner && (int) $row->owner_unread === 0;
        $row->forceFill([
            'last_no' => $row->last_no + 1, 'last_side' => $side, 'last_at' => now(),
            'owner_unread' => $owner ? 0 : $row->owner_unread + 1, 'sender_unread' => $owner ? $row->sender_unread + 1 : 0,
        ])->save();

        if ($new) {
            DB::afterCommit(fn () => QrMessageNotices::wrote($row));
        }

        return $row;
    }

    private static function same(QrMessage $row, string $side, ?string $body): bool
    {
        $last = $row->lines()->reorder()->orderByDesc('line_no')->first();

        return $last !== null && $last->side === $side && $last->photo_path === null && (string) $last->body === (string) $body && $last->created_at->gt(now()->subSeconds(self::SAME_SECONDS));
    }

    /** The link of the form, unless other words were sent with it already (the browser's "back"). */
    private static function linkFor(QrCode $code, array $data): string
    {
        $there = self::byLink($data['link']);

        return $there === null || ((string) $there->qr_code_id === (string) $code->getKey() && $there->topic === $data['topic'] && (string) $there->lines()->first()?->body === (string) $data['body'])
            ? $data['link'] : self::newLink();
    }

    private static function remove(string $id): int
    {
        return DB::transaction(function () use ($id) {
            $row = QrMessage::withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->first();

            if ($row === null || $row->isOpen() || $row->reports()->where('state', QrMessageReport::OPEN)->exists()) {
                return 0;
            }

            $paths = $row->lines()->whereNotNull('photo_path')->pluck('photo_path')->all();
            $row->delete();
            DB::afterCommit(fn () => QrMessagePhotos::remove($paths));

            return 1;
        });
    }

    /** The file is written first; when the rest fails, or nothing came of it, it goes again. @param Closure(?string): ?QrMessage $do */
    private static function withPhoto(?UploadedFile $photo, Closure $do): ?QrMessage
    {
        $path = QrMessagePhotos::store($photo);

        try {
            $done = $do($path);
        } catch (Throwable $e) {
            QrMessagePhotos::remove([$path]);
            throw $e;
        }

        $done === null && QrMessagePhotos::remove([$path]);

        return $done;
    }

    /** What the business's own people did, in its log. Nothing the sender does is written there: the log keeps who and from where. */
    private static function note(string $event, QrMessage $row): void
    {
        Audit::record('core.qr.message.'.$event, $row, summary: __('qr_messages.audit.'.$event, ['number' => $row->number, 'name' => $row->subject_name], 'bn'), business: (string) $row->business_id);
    }

    private static function locked(QrMessage $message): QrMessage
    {
        return QrMessage::withoutGlobalScope('business')->whereKey($message->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function lock(string $what, ?string $id): void
    {
        $id === null || DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['qr_messages.'.$what.'.'.$id]);
    }

    private static function hash(string $link): string
    {
        return hash('sha256', $link);
    }

    private static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    private static function nextNumber(): string
    {
        self::lock('number', 'next');
        $stem = 'QM-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        $last = DB::table('qr_messages')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) substr((string) $last, strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }

    /** Messages of a business nobody looked at yet. */
    public static function unread(Business $business): int
    {
        return QrMessage::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('owner_unread', '>', 0)->count();
    }
}
