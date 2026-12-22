<?php

namespace App\Modules\Complaints\Support;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintMessage;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.01 Complaints: the only place that opens one or moves it on.
 *
 *  - about one seller's part of an online order it first waits on the
 *    seller; the buyer can ask HisabDali to look at it, and it goes there by
 *    itself when the seller does not answer in seller_hours;
 *  - about something else it waits on HisabDali at once;
 *  - once HisabDali looks at it, the buyer's words come to HisabDali again;
 *  - it must be settled due_hours after it was opened (72, Digital Commerce
 *    Guidelines 2021); past that it is marked late and the admins hear it;
 *  - it ends when the buyer says so, when HisabDali decides, or when the
 *    buyer is silent for silent_days. The buyer can open it again for
 *    reopen_days, an admin always.
 *
 * It moves no goods and no money: a return is OrderReturns, and what is to
 * be paid back is decided in a dispute (Disputes, M20.02), which closes the
 * complaint it came from. While one of the two is open, holds() keeps the
 * money paid online for that order where it is (M18.04). Added by hand
 * (batch 15).
 */
final class Complaints
{
    /** Is a complaint about this order still open, or a dispute undecided (M20.02)? Money held for it waits until then (M18.04). */
    public static function holds(SellerOrder $order): bool
    {
        return self::isOpenFor($order) || Disputes::waits($order);
    }

    private static function isOpenFor(SellerOrder $order): bool
    {
        return Complaint::query()->where('seller_order_id', $order->getKey())->where('state', Complaint::OPEN)->exists();
    }

    /** What was complained about this order, the newest first. @return Collection<int, Complaint> */
    public static function of(SellerOrder $order): Collection
    {
        return Complaint::query()->where('seller_order_id', $order->getKey())->orderByDesc('opened_at')->orderByDesc('number')->get();
    }

    /** Why the buyer cannot complain about this order now (lang complaint.errors.*), or null when they can. */
    public static function whyNot(SellerOrder $order): ?string
    {
        return match (true) {
            // Not paid online yet, or never: the seller was not told of it (SellerOrder::scopeForSeller), so nothing was sold.
            $order->payment_method !== 'cod' && $order->paid_at === null => 'not_paid',
            self::isOpenFor($order) => 'one_at_a_time',
            Disputes::waits($order) => 'dispute',
            $order->closed_at !== null && $order->closed_at->copy()->addDays((int) ComplaintSettings::get('after_days'))->isPast() => 'too_late',
            default => null,
        };
    }

    /** @param list<UploadedFile> $photos @throws ComplaintException */
    public static function openForOrder(SellerOrder $order, string $kind, string $body, array $photos, ?string $userId): Complaint
    {
        if (($why = self::whyNot($order)) !== null) {
            throw new ComplaintException($why, ['days' => Display::number((int) ComplaintSettings::get('after_days'))]);
        }

        return self::open([
            'business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'user_id' => $order->buyer_user_id,
            'person_name' => (string) $order->buyer_name, 'person_mobile' => (string) $order->buyer_mobile, 'kind' => $kind, 'waits_on' => Complaint::SELLER,
        ], $body, $photos, $userId);
    }

    /** About HisabDali itself, an account, a fee, a shop or an ad. @param list<UploadedFile> $photos @throws ComplaintException */
    public static function openOther(User $user, string $kind, string $body, array $photos): Complaint
    {
        return self::open([
            'user_id' => $user->getKey(), 'person_name' => mb_substr((string) $user->name, 0, 100), 'person_mobile' => mb_substr((string) $user->mobile, 0, 20),
            'kind' => $kind, 'waits_on' => Complaint::SUPPORT, 'support_since' => now(),
        ], $body, $photos, (string) $user->getKey());
    }

    /**
     * Somebody writes. Who must answer then: the seller's words wait on the
     * buyer; the buyer's on HisabDali once it looks at the complaint, else
     * on the seller; HisabDali says whom it asks.
     *
     * @param  list<UploadedFile>  $photos
     * @param  string|null  $asks  buyer or seller, only for HisabDali's words
     */
    public static function write(Complaint $complaint, string $side, string $body, array $photos, ?string $userId, ?string $asks = null): Complaint
    {
        return self::withPhotos($photos, fn (array $paths) => self::move($complaint, function (Complaint $row) use ($side, $body, $paths, $userId, $asks) {
            $next = match ($side) {
                Complaint::SELLER => $row->support_since !== null ? Complaint::SUPPORT : Complaint::BUYER,
                Complaint::SUPPORT => $asks === Complaint::SELLER && $row->business_id !== null ? Complaint::SELLER : Complaint::BUYER,
                default => $row->support_since !== null || $row->business_id === null ? Complaint::SUPPORT : Complaint::SELLER,
            };

            if ($side === Complaint::SUPPORT) {
                $row->taken_by ??= $userId;
                $row->support_since ??= now();
            }

            self::waitOn($row, $next);
            $message = self::say($row, $side, 'wrote', $body, $userId, $paths);
            DB::afterCommit(fn () => ComplaintNotices::wrote($row, $message));
        }));
    }

    /** HisabDali's own note; it changes nothing else and nobody hears of it. @param list<UploadedFile> $photos */
    public static function note(Complaint $complaint, string $body, array $photos, ?string $adminId): Complaint
    {
        return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($complaint, $body, $paths, $adminId) {
            $row = self::lock($complaint);
            self::say($row, Complaint::SUPPORT, ComplaintMessage::NOTE, $body, $adminId, $paths);

            return $row;
        }));
    }

    /** The buyer asks HisabDali to look at it. Twice is the same as once. */
    public static function askHelp(Complaint $complaint, ?string $userId): Complaint
    {
        return self::move($complaint, function (Complaint $row) use ($userId) {
            if ($row->support_since !== null) {
                return;
            }

            self::toSupport($row);
            self::say($row, Complaint::BUYER, 'asked_help', null, $userId);
            DB::afterCommit(fn () => ComplaintNotices::support($row, 'asked_help'));
        });
    }

    /** An admin looks after it from now on; another one may take it over. */
    public static function take(Complaint $complaint, string $adminId): Complaint
    {
        return self::move($complaint, function (Complaint $row) use ($adminId) {
            if ((string) $row->taken_by === $adminId) {
                return;
            }

            $row->taken_by = $adminId;

            if ($row->support_since === null) {
                self::toSupport($row);
            }

            $row->save();
            self::say($row, Complaint::SUPPORT, 'taken', null, $adminId);
            self::audit($row, 'taken');
        });
    }

    /** HisabDali's decision, with words both sides read. */
    public static function decide(Complaint $complaint, string $result, string $note, string $adminId): Complaint
    {
        return self::move($complaint, function (Complaint $row) use ($result, $note, $adminId) {
            $row->taken_by ??= $adminId;
            $row->support_since ??= now();
            self::close($row, Complaint::DECIDED, Complaint::SUPPORT, $result, $note);
            self::say($row, Complaint::SUPPORT, 'decided', $note, $adminId);
            self::audit($row, 'decided', ['result' => $result]);
            DB::afterCommit(fn () => ComplaintNotices::over($row));
        });
    }

    /** Inside Disputes' own step, with the order's row locked: from now on it is looked at as that dispute (M20.02, batch 16). */
    public static function toDispute(Complaint $complaint, string $disputeNumber, string $side, ?string $userId): Complaint
    {
        return self::move($complaint, function (Complaint $row) use ($disputeNumber, $side, $userId) {
            $row->support_since ??= now();
            self::close($row, Complaint::DECIDED, Complaint::SUPPORT, 'dispute', (string) __('complaint.to_dispute', ['number' => $disputeNumber], 'bn'));
            self::say($row, $side, 'to_dispute', $disputeNumber, $userId);
            self::audit($row, 'to_dispute', ['dispute' => $disputeNumber]);
        });
    }

    /** The buyer says it is settled. */
    public static function solve(Complaint $complaint, ?string $userId): Complaint
    {
        return self::move($complaint, function (Complaint $row) use ($userId) {
            self::close($row, Complaint::SOLVED, Complaint::BUYER);
            self::say($row, Complaint::BUYER, 'solved', null, $userId);
            self::audit($row, 'solved');
            DB::afterCommit(fn () => ComplaintNotices::over($row));
        });
    }

    public static function mayReopen(Complaint $complaint): bool
    {
        return ! $complaint->isOpen() && ($complaint->result !== 'dispute' || $complaint->order === null || ! Disputes::waits($complaint->order)) && $complaint->closed_at->copy()->addDays((int) ComplaintSettings::get('reopen_days'))->isFuture();
    }

    /** Not settled after all: it goes to HisabDali and gets a new time limit. @param string $side buyer or support */
    public static function reopen(Complaint $complaint, string $side, string $body, ?string $userId): Complaint
    {
        try {
            return DB::transaction(function () use ($complaint, $side, $body, $userId) {
                $row = self::lock($complaint);

                if ($row->isOpen()) {
                    throw new ComplaintException('open_already', ['number' => $row->number]);
                }

                if ($row->order !== null && Disputes::waits($row->order)) {
                    throw new ComplaintException('dispute');
                }

                if ($side === Complaint::BUYER && ! self::mayReopen($row)) {
                    throw new ComplaintException('reopen_late', ['days' => Display::number((int) ComplaintSettings::get('reopen_days'))]);
                }

                $row->forceFill([
                    'state' => Complaint::OPEN, 'result' => null, 'result_note' => null, 'closed_at' => null, 'closed_by' => null, 'late_at' => null,
                    'reopened' => $row->reopened + 1, 'due_by' => now()->addHours((int) ComplaintSettings::get('due_hours')), 'support_since' => $row->support_since ?? now(),
                ]);
                self::waitOn($row, Complaint::SUPPORT);
                self::say($row, $side, 'reopened', $body, $userId);
                self::audit($row, 'reopened');
                DB::afterCommit(fn () => ComplaintNotices::support($row, 'reopened'));

                return $row->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            // A new complaint about the same order is open meanwhile.
            throw new ComplaintException('one_at_a_time');
        }
    }

    /**
     * The job (every quarter of an hour): sellers who did not answer in
     * time, complaints past their limit, buyers who are silent. One that
     * fails never stops the others.
     *
     * @return array{passed_on: int, late: int, silent: int}
     */
    public static function run(): array
    {
        $done = ['passed_on' => 0, 'late' => 0, 'silent' => 0];

        $done['passed_on'] = self::each(
            fn ($q) => $q->where('waits_on', Complaint::SELLER)->where('waits_since', '<=', now()->subHours((int) ComplaintSettings::get('seller_hours'))),
            function (Complaint $row) {
                self::toSupport($row);
                self::say($row, Complaint::SYSTEM, 'passed_on', null, null);
                DB::afterCommit(fn () => ComplaintNotices::support($row, 'passed_on'));
            });

        $done['late'] = self::each(fn ($q) => $q->whereNull('late_at')->where('due_by', '<=', now()), function (Complaint $row) {
            $row->forceFill(['late_at' => now()])->save();
            self::say($row, Complaint::SYSTEM, 'late', null, null);
            DB::afterCommit(fn () => ComplaintNotices::support($row, 'late'));
        });

        $done['silent'] = self::each(
            fn ($q) => $q->where('waits_on', Complaint::BUYER)->where('waits_since', '<=', now()->subDays((int) ComplaintSettings::get('silent_days'))),
            function (Complaint $row) {
                self::close($row, Complaint::SOLVED, Complaint::SYSTEM);
                self::say($row, Complaint::SYSTEM, 'fell_silent', null, null);
                self::audit($row, 'fell_silent');
                DB::afterCommit(fn () => ComplaintNotices::over($row));
            });

        return $done;
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $fields @param list<UploadedFile> $photos */
    private static function open(array $fields, string $body, array $photos, ?string $userId): Complaint
    {
        try {
            return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($fields, $body, $paths, $userId) {
                self::notTooMany($fields);
                $row = new Complaint;
                $row->forceFill($fields + [
                    'number' => self::nextNumber(), 'state' => Complaint::OPEN, 'waits_since' => now(), 'opened_at' => now(),
                    'due_by' => now()->addHours((int) ComplaintSettings::get('due_hours')),
                ])->save();
                self::say($row, Complaint::BUYER, 'opened', $body, $userId, $paths);
                self::audit($row, 'opened');
                DB::afterCommit(fn () => ComplaintNotices::opened($row));

                return $row->refresh();
            }));
        } catch (UniqueConstraintViolationException) {
            throw new ComplaintException('one_at_a_time');
        }
    }

    /** One person cannot flood the list. @param array<string, mixed> $fields */
    private static function notTooMany(array $fields): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['complaints.mobile.'.$fields['person_mobile']]);
        $max = (int) ComplaintSettings::get('max_open');
        $open = Complaint::query()->where('state', Complaint::OPEN)->where(fn ($q) => $q->where('person_mobile', $fields['person_mobile'])
            ->when($fields['user_id'] !== null, fn ($w) => $w->orWhere('user_id', $fields['user_id'])))->count();

        if ($open >= $max) {
            throw new ComplaintException('too_many', ['max' => Display::number($max)]);
        }
    }

    /** Under the complaint's lock, only while it is open. */
    private static function move(Complaint $complaint, Closure $do): Complaint
    {
        return DB::transaction(function () use ($complaint, $do) {
            $row = self::lock($complaint);

            if (! $row->isOpen()) {
                throw new ComplaintException('closed', ['number' => $row->number]);
            }

            $do($row);

            return $row->refresh();
        });
    }

    private static function lock(Complaint $complaint): Complaint
    {
        return Complaint::query()->whereKey($complaint->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function waitOn(Complaint $row, string $who): void
    {
        // The clock of the one who must answer starts when it became their turn, not with every line written meanwhile.
        $row->forceFill(['waits_since' => $row->waits_on === $who ? $row->waits_since : now(), 'waits_on' => $who])->save();
    }

    private static function toSupport(Complaint $row): void
    {
        $row->support_since ??= now();
        self::waitOn($row, Complaint::SUPPORT);
    }

    private static function close(Complaint $row, string $state, string $by, ?string $result = null, ?string $note = null): void
    {
        $row->forceFill(['state' => $state, 'waits_on' => null, 'waits_since' => null, 'closed_at' => now(), 'closed_by' => $by, 'result' => $result, 'result_note' => $note])->save();
    }

    /** @param list<string> $paths */
    private static function say(Complaint $row, string $side, string $action, ?string $body, ?string $userId, array $paths = []): ComplaintMessage
    {
        $message = new ComplaintMessage;
        $message->forceFill([
            'complaint_id' => $row->getKey(), 'message_no' => (int) ComplaintMessage::query()->where('complaint_id', $row->getKey())->max('message_no') + 1,
            'side' => $side, 'user_id' => $userId, 'action' => $action, 'body' => $body, 'created_at' => now(),
        ])->save();
        ComplaintPhotos::attach($message, $paths);

        return $message;
    }

    /** The files are written first; when the rest fails they go again. @param list<UploadedFile> $photos */
    private static function withPhotos(array $photos, Closure $do): Complaint
    {
        $paths = ComplaintPhotos::store($photos);

        try {
            return $do($paths);
        } catch (Throwable $e) {
            ComplaintPhotos::remove($paths);

            throw $e;
        }
    }

    private static function each(Closure $which, Closure $do): int
    {
        $done = 0;

        foreach ($which(Complaint::query()->where('state', Complaint::OPEN))->orderBy('opened_at')->limit((int) ComplaintSettings::get('batch'))->pluck('id') as $id) {
            try {
                // Looked at again under the lock: somebody may have answered a moment ago.
                $done += DB::transaction(function () use ($id, $which, $do) {
                    $row = $which(Complaint::query()->where('state', Complaint::OPEN)->whereKey($id))->lockForUpdate()->first();
                    $row === null || $do($row);

                    return $row === null ? 0 : 1;
                });
            } catch (Throwable $e) {
                Log::warning('complaints.job failed', ['complaint' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** @param array<string, mixed> $meta */
    private static function audit(Complaint $row, string $action, array $meta = []): void
    {
        Audit::record('commerce.complaint.'.$action, $row, summary: __('complaint.audit.'.$action, ['number' => $row->number], 'bn'),
            meta: $meta + ['kind' => $row->kind], business: $row->business_id === null ? false : (string) $row->business_id);
    }

    /** CT-26-000001. */
    private static function nextNumber(): string
    {
        $stem = ComplaintSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('complaints.number'))");
        $last = DB::table('complaints')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) ComplaintSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
