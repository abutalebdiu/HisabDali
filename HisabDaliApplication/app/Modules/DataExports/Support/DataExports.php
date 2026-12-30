<?php

namespace App\Modules\DataExports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\DataExports\Models\DataExport;
use App\Modules\Help\Support\HelpSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M26.07 Data exports: request, links, download, cancel, expire and the
 * hourly purge. Added by hand. The file itself is made by ExportBuilder
 * (through the queued job BuildDataExport).
 *
 * Rules kept here:
 *  - personal: any signed-in person, no permission (FR-M26.07-01); always
 *    "full" (BR-M26.07-03). Business: the Owner only, with a verification
 *    code (FR-M26.07-02; the caller passes the code check as $verify).
 *  - one queued or running export per user, scope and business: a second
 *    request returns the open one and uses no code (FR-M26.07-05);
 *  - at most export.<scope>_per_day requests per user per day (Asia/Dhaka),
 *    cancelled ones included (FR-M26.07-06, §9 cancellation);
 *  - a link is a signed URL valid export.link_minutes, only for the
 *    requester after a fresh check, at most export.max_downloads per part
 *    (FR-M26.07-11); admins never get one (FR-M26.07-16);
 *  - the file is deleted on expiry, cancel, account deletion, Owner role
 *    lost or breach response; the row stays (FR-M26.07-12, -13);
 *  - nothing here is blocked by a suspended or limited business or a
 *    pending re-consent (FR-M26.07-04): no such check is made.
 * Every step writes an audit event (FR-M26.07-17, §11).
 */
final class DataExports
{
    /** The route that serves a file to its requester (website area, signed). */
    public const DOWNLOAD_ROUTE = 'account.data_exports.download';

    public static function supportPhone(): string
    {
        return class_exists(HelpSettings::class) ? trim((string) HelpSettings::get('support.phone')) : '';
    }

    /** The person owns this business and it is not closed (FR-M26.07-02, -13). */
    public static function isOwner(?User $user, ?Business $business): bool
    {
        return $user !== null && $business !== null
            && (string) $business->owner_id === (string) $user->getKey()
            && $business->status !== 'closed'
            && ($user->status ?? 'active') !== 'deleted';
    }

    /** The open export of this person, scope and business, if any. */
    public static function openFor(User $user, string $scope, ?Business $business = null): ?DataExport
    {
        return DataExport::query()->open()
            ->where('user_id', $user->getKey())
            ->where('scope', $scope)
            ->when($business, fn ($q) => $q->where('business_id', $business->getKey()), fn ($q) => $q->whereNull('business_id'))
            ->latest('requested_at')
            ->first();
    }

    /** Requests made today (Asia/Dhaka) by this person for this scope. */
    public static function requestedToday(User $user, string $scope): int
    {
        return DataExport::query()->where('user_id', $user->getKey())->where('scope', $scope)
            ->where('requested_at', '>=', CarbonImmutable::now('Asia/Dhaka')->startOfDay()->utc())
            ->count();
    }

    /** Seconds until midnight in Asia/Dhaka (Retry-After of RATE_LIMITED). */
    public static function retryAfter(): int
    {
        $now = CarbonImmutable::now('Asia/Dhaka');

        return max(1, (int) $now->diffInSeconds($now->addDay()->startOfDay(), true));
    }

    /**
     * Ask for an export. Returns [export, replayed].
     *
     * @param  array{format?: string, include_attachments?: bool, language?: string}  $options
     * @param  (callable(): ?string)|null  $verify  checks and uses up the verification code; returns the error or null
     *
     * @throws ExportException
     */
    public static function request(User $user, string $scope, ?Business $business, array $options = [], string $channel = 'web', ?callable $verify = null): array
    {
        if (! in_array($scope, ['personal', 'business'], true)) {
            throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.invalid_scope'), 'scope');
        }

        if ($scope === 'business' && ! self::isOwner($user, $business)) {
            throw new ExportException('FORBIDDEN', __('data_exports.msg.owner_only'));
        }

        $business = $scope === 'business' ? $business : null;

        if ($open = self::openFor($user, $scope, $business)) {
            return [$open, true];
        }

        $format = $scope === 'personal' ? 'full' : (string) ($options['format'] ?? 'xlsx');
        $attachments = (bool) ($options['include_attachments'] ?? false);
        $language = in_array($options['language'] ?? null, ['bn', 'en'], true) ? $options['language'] : (in_array($user->locale, ['bn', 'en'], true) ? $user->locale : 'bn');

        if (! in_array($format, DataExport::FORMATS, true)) {
            throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.invalid_format'), 'format');
        }

        if ($attachments && ($format !== 'full' || $scope !== 'business')) {
            throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.attachments_need_full'), 'include_attachments');
        }

        if ($scope === 'business' && $format === 'xlsx' && self::totalRows($business) > (int) ExportSettings::get('xlsx_max_total_rows')) {
            throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.too_large_for_excel'), 'format');
        }

        if (self::requestedToday($user, $scope) >= (int) ExportSettings::get($scope.'_per_day')) {
            throw new ExportException('RATE_LIMITED', __('data_exports.msg.limit_reached'));
        }

        if ($verify !== null && ($error = $verify()) !== null) {
            throw new ExportException('VALIDATION_FAILED', $error, 'verification_token');
        }

        try {
            $export = DB::transaction(function () use ($user, $scope, $business, $format, $attachments, $language, $channel) {
                User::query()->lockForUpdate()->find($user->getKey());

                if ($open = self::openFor($user, $scope, $business)) {
                    return [$open, true];
                }

                $row = new DataExport(['scope' => $scope, 'format' => $format, 'language' => $language]);
                $row->forceFill([
                    'user_id' => $user->getKey(),
                    'business_id' => $business?->getKey(),
                    'include_attachments' => $attachments,
                    'channel' => in_array($channel, ['app', 'web'], true) ? $channel : 'web',
                    'status' => 'queued',
                    'requested_at' => now(),
                ])->save();

                Audit::record('core.security.export.requested', $row,
                    summary: __('data_exports.audit.requested', ['scope' => __('data_exports.options.scope.'.$scope, [], 'bn')], 'bn'),
                    meta: ['scope' => $scope, 'format' => $format, 'attachments' => $attachments, 'language' => $language],
                    business: false,
                    actor: $user);

                BuildDataExport::dispatch((string) $row->getKey())->afterCommit();

                return [$row, false];
            });
        } catch (QueryException $e) {
            // 23505: a parallel request made the open row first (data_exports_one_open).
            if ($e->getCode() === '23505' && ($open = self::openFor($user, $scope, $business))) {
                return [$open, true];
            }

            throw $e;
        }

        return $export;
    }

    /** Rows of every set of the business (BR-M26.07-07 xlsx limit). */
    public static function totalRows(Business $business): int
    {
        $total = 0;

        foreach (ExportSets::business($business)['sets'] as $set) {
            $total += ExportSets::count($set);
        }

        return $total;
    }

    /** BR-M26.07-06: documents' bytes + about 1 KB per voucher line and ledger line. */
    public static function estimateBytes(Business $business): int
    {
        $id = $business->getKey();
        $files = Schema::hasTable('documents') ? (int) DB::table('documents')->where('business_id', $id)->whereNull('purged_at')->sum('size_bytes') : 0;
        $lines = (Schema::hasTable('voucher_lines') ? DB::table('voucher_lines')->where('business_id', $id)->count() : 0)
            + DB::table('ledger_lines')->where('business_id', $id)->count();

        return $files + $lines * (int) ExportSettings::get('bytes_per_line');
    }

    /** "১১৪ MB" style size for the screen. */
    public static function size(?int $bytes): string
    {
        $bytes = (int) $bytes;

        return match (true) {
            $bytes >= 1048576 => Display::number(number_format($bytes / 1048576, 1)).' MB',
            $bytes >= 1024 => Display::number((string) (int) ceil($bytes / 1024)).' KB',
            default => Display::number((string) $bytes).' B',
        };
    }

    /** The last few exports of a person for a card. */
    public static function recent(User $user, string $scope, ?Business $business = null)
    {
        return DataExport::query()->where('user_id', $user->getKey())->where('scope', $scope)
            ->when($business, fn ($q) => $q->where('business_id', $business->getKey()), fn ($q) => $q->whereNull('business_id'))
            ->latest('requested_at')->limit((int) ExportSettings::get('list_last'))->get();
    }

    /**
     * A signed download link for one part (FR-M26.07-11). Counts one download.
     *
     * @return array{url: string, expires_at: Carbon}
     *
     * @throws ExportException
     */
    public static function link(DataExport $export, User $user, int $part = 1): array
    {
        self::guardRequester($export, $user);

        return DB::transaction(function () use ($export, $user, $part) {
            /** @var DataExport $row */
            $row = DataExport::query()->lockForUpdate()->findOrFail($export->getKey());

            if (! $row->isReady()) {
                throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.expired'));
            }

            $parts = $row->partList();
            $index = array_search($part, array_map(fn ($p) => (int) $p['n'], $parts), true);

            if ($index === false) {
                throw new ExportException('NOT_FOUND', __('data_exports.msg.not_found'));
            }

            if ($row->downloadsLeft($part) <= 0) {
                throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.downloads_used', ['n' => Display::number((string) ExportSettings::get('max_downloads'))]));
            }

            $parts[$index]['downloads'] = (int) ($parts[$index]['downloads'] ?? 0) + 1;
            $row->forceFill(['parts' => $parts, 'downloads_count' => (int) $row->downloads_count + 1])->save();

            Audit::record('core.security.export.downloaded', $row,
                summary: __('data_exports.audit.downloaded', ['part' => $part], 'bn'),
                meta: ['part' => $part, 'downloads' => $parts[$index]['downloads']],
                business: false,
                actor: $user);

            $expires = now()->addMinutes((int) ExportSettings::get('link_minutes'));

            return [
                'url' => URL::temporarySignedRoute(self::DOWNLOAD_ROUTE, $expires, ['export' => $row->getKey(), 'part' => $part]),
                'expires_at' => $expires,
            ];
        });
    }

    /** Serve the file of a signed link (the link already counted the download). */
    public static function download(DataExport $export, User $user, int $part = 1): StreamedResponse
    {
        self::guardRequester($export, $user);

        if (! $export->isReady()) {
            throw new ExportException('VALIDATION_FAILED', __('data_exports.msg.expired'));
        }

        foreach ($export->partList() as $row) {
            if ((int) $row['n'] === $part) {
                $disk = Storage::disk((string) ExportSettings::get('disk'));

                if (! $disk->exists($row['path'])) {
                    throw new ExportException('NOT_FOUND', __('data_exports.msg.expired'));
                }

                return $disk->download($row['path'], $row['name'], ['Cache-Control' => 'no-store, private']);
            }
        }

        throw new ExportException('NOT_FOUND', __('data_exports.msg.not_found'));
    }

    /**
     * The requester cancels (§10 DELETE): queued → cancelled, ready → expired
     * (user_cancelled). Returns the new status.
     *
     * @throws ExportException
     */
    public static function cancelByUser(DataExport $export, User $user): string
    {
        if ((string) $export->user_id !== (string) $user->getKey()) {
            throw new ExportException('NOT_FOUND', __('data_exports.msg.not_found'));
        }

        return DB::transaction(function () use ($export, $user) {
            $row = DataExport::query()->lockForUpdate()->findOrFail($export->getKey());

            if ($row->status === 'queued') {
                self::markCancelled($row, $user, null, 'user');

                return 'cancelled';
            }

            if ($row->status === 'ready') {
                self::expireRow($row, 'user_cancelled', $user, null, 'user');

                return 'expired';
            }

            throw new ExportException('INVALID_TRANSITION', __('data_exports.msg.invalid_transition'));
        });
    }

    /** System: the requester is no longer the Owner (FR-M26.07-13). */
    public static function cancelBySystem(DataExport $export, string $reason): void
    {
        DB::transaction(function () use ($export, $reason) {
            $row = DataExport::query()->lockForUpdate()->find($export->getKey());

            if ($row === null) {
                return;
            }

            if ($row->isOpen()) {
                self::markCancelled($row, null, $reason, 'system');
            } elseif ($row->status === 'ready') {
                self::expireRow($row, $reason, null, null, 'system');
            }
        });
    }

    /** An admin stops a queued or running export, with a reason (§6). */
    public static function adminCancel(DataExport $export, User $admin, string $reason): bool
    {
        return DB::transaction(function () use ($export, $admin, $reason) {
            $row = DataExport::query()->lockForUpdate()->find($export->getKey());

            if ($row === null || ! $row->isOpen()) {
                return false;
            }

            self::markCancelled($row, $admin, $reason, 'admin');

            return true;
        });
    }

    /** An admin expires a ready export, with a reason (§6). */
    public static function adminExpire(DataExport $export, User $admin, string $reason): bool
    {
        return DB::transaction(function () use ($export, $admin, $reason) {
            $row = DataExport::query()->lockForUpdate()->find($export->getKey());

            if ($row === null || $row->status !== 'ready') {
                return false;
            }

            self::expireRow($row, 'admin', $admin, $reason, 'admin');

            return true;
        });
    }

    /**
     * Breach response (M26.08, BR-M26.08-04 "Expire export files"): every
     * ready export, or those of the listed people, expires now. Returns how many.
     *
     * @param  list<string>|null  $userIds
     */
    public static function expireAll(?array $userIds, string $reason = 'breach_response', ?User $actor = null, ?string $note = null): int
    {
        $count = 0;

        DataExport::query()->where('status', 'ready')
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $userIds))
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$count, $reason, $actor, $note) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row, &$count, $reason, $actor, $note) {
                        $locked = DataExport::query()->lockForUpdate()->find($row->getKey());

                        if ($locked !== null && $locked->status === 'ready') {
                            self::expireRow($locked, $reason, $actor, $note, $actor ? 'admin' : 'system');
                            $count++;
                        }
                    });
                }
            });

        return $count;
    }

    /** running → failed (job step 5). */
    public static function fail(DataExport $export, string $code): void
    {
        $failed = DB::transaction(function () use ($export, $code) {
            $row = DataExport::query()->lockForUpdate()->find($export->getKey());

            if ($row === null || $row->status !== 'running') {
                return null;
            }

            $row->forceFill(['status' => 'failed', 'failed_at' => now(), 'error_code' => $code])->save();

            Audit::record('core.security.export.failed', $row,
                summary: __('data_exports.audit.failed', ['code' => $code], 'bn'),
                meta: ['error_code' => $code],
                business: false,
                actor: $row->user,
                actorType: 'system');

            return $row;
        });

        if ($failed === null) {
            return;
        }

        if ($failed->user) {
            Notice::inApp($failed->user, __('data_exports.msg.failed', ['trace' => $code.'-'.substr((string) $failed->getKey(), 0, 8)], 'bn'), ['url' => self::page($failed)]);
        }

        $lastHour = DataExport::query()->where('status', 'failed')->where('failed_at', '>=', now()->subHour())->count();

        if ($lastHour > (int) ExportSettings::get('failure_alert_per_hour')) {
            Log::error('NTF-10 stand-in: data export failures in the last hour', ['failed' => $lastHour]);
        }
    }

    /** After the job set "ready": audit and tell the person in the app (NTF-32). */
    public static function readied(DataExport $export): void
    {
        $export->loadMissing(['user', 'business']);

        Audit::record('core.security.export.ready', $export,
            summary: __('data_exports.audit.ready', ['size' => $export->file_size_bytes], 'bn'),
            meta: ['size' => $export->file_size_bytes, 'as_of' => $export->as_of?->toIso8601String(), 'parts' => count($export->partList()), 'rows' => $export->rows_total],
            business: false,
            actor: $export->user,
            actorType: 'system');

        if ($export->scope === 'business' && $export->business) {
            Audit::record('core.business.data.exported', $export,
                summary: __('data_exports.audit.business_exported', ['format' => __('data_exports.options.format.'.$export->format, [], 'bn')], 'bn'),
                meta: ['group' => 'export', 'format' => $export->format, 'attachments' => $export->include_attachments, 'as_of' => $export->as_of?->toIso8601String(), 'rows' => $export->rows_total, 'modules_excluded' => $export->modules_excluded],
                business: $export->business,
                actor: $export->user,
                actorType: 'system');
        }

        if ($export->user) {
            Notice::inApp($export->user, __('data_exports.msg.ready', ['date' => Display::date($export->expires_at?->copy()->timezone('Asia/Dhaka'))], 'bn'), ['url' => self::page($export)]);
        }
    }

    /** The page a notice opens: the copies of a business are in its panel. */
    private static function page(DataExport $export): string
    {
        return route($export->scope === 'business' ? 'panel.data_exports.index' : 'account.data_exports.index', [], false);
    }

    /** Delete stored parts (job clean-up). @param list<array{path?: string}> $parts */
    public static function deleteFiles(array $parts): void
    {
        $disk = Storage::disk((string) ExportSettings::get('disk'));

        foreach ($parts as $part) {
            if (! empty($part['path'])) {
                $disk->delete((string) $part['path']);
            }
        }
    }

    /**
     * Hourly (routes/console.php): expire by time, by used-up links, for a
     * deleted account and for a lost Owner role; fail runs past the time
     * limit; send stuck queued rows to the queue again.
     *
     * @return array<string, int>
     */
    public static function purge(?Carbon $now = null): array
    {
        $now ??= now();
        $out = ['time' => 0, 'downloads_used' => 0, 'account_deleted' => 0, 'owner_lost' => 0, 'timeout' => 0, 'requeued' => 0];

        foreach (DataExport::query()->where('status', 'ready')->where('expires_at', '<=', $now)->get() as $row) {
            self::cancelOrExpire($row, 'time') && $out['time']++;
        }

        $linkAge = $now->copy()->subMinutes((int) ExportSettings::get('link_minutes'));

        foreach (DataExport::query()->where('status', 'ready')->where('downloads_count', '>', 0)->where('updated_at', '<=', $linkAge)->get() as $row) {
            if ($row->downloadsUsedUp()) {
                self::cancelOrExpire($row, 'downloads_used') && $out['downloads_used']++;
            }
        }

        foreach (DataExport::query()->whereIn('status', ['queued', 'running', 'ready'])
            ->whereHas('user', fn ($q) => $q->where('status', 'deleted'))->get() as $row) {
            self::cancelOrExpire($row, 'account_deleted') && $out['account_deleted']++;
        }

        foreach (DataExport::query()->where('scope', 'business')->whereIn('status', ['queued', 'running', 'ready'])->with(['user', 'business'])->get() as $row) {
            if (! self::isOwner($row->user, $row->business)) {
                self::cancelOrExpire($row, 'owner_lost') && $out['owner_lost']++;
            }
        }

        $limit = $now->copy()->subMinutes((int) ExportSettings::get('job_time_limit_minutes'));

        foreach (DataExport::query()->where('status', 'running')->where('started_at', '<=', $limit)->get() as $row) {
            self::fail($row, 'timeout');
            $out['timeout']++;
        }

        $stuck = $now->copy()->subMinutes((int) ExportSettings::get('requeue_after_minutes'));

        foreach (DataExport::query()->where('status', 'queued')->where('requested_at', '<=', $stuck)->pluck('id') as $id) {
            BuildDataExport::dispatch((string) $id);
            $out['requeued']++;
        }

        return $out;
    }

    private static function cancelOrExpire(DataExport $export, string $reason): bool
    {
        return (bool) DB::transaction(function () use ($export, $reason) {
            $row = DataExport::query()->lockForUpdate()->find($export->getKey());

            if ($row === null) {
                return false;
            }

            if ($row->status === 'ready') {
                self::expireRow($row, $reason, null, null, 'system');

                return true;
            }

            if ($row->isOpen() && in_array($reason, ['account_deleted', 'owner_lost'], true)) {
                self::markCancelled($row, null, $reason, 'system');

                return true;
            }

            return false;
        });
    }

    /** Only the requester; a business copy also needs the Owner role now. */
    private static function guardRequester(DataExport $export, User $user): void
    {
        if ((string) $export->user_id !== (string) $user->getKey()) {
            throw new ExportException('NOT_FOUND', __('data_exports.msg.not_found'));
        }

        if ($export->scope === 'business' && ! self::isOwner($user, $export->business)) {
            self::cancelBySystem($export, 'owner_lost');

            throw new ExportException('FORBIDDEN', __('data_exports.msg.owner_only'));
        }
    }

    private static function markCancelled(DataExport $row, ?User $actor, ?string $reason, string $by): void
    {
        $before = $row->status;
        self::deleteFiles($row->partList());
        $row->forceFill([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => $actor?->getKey(),
            'cancel_reason' => $reason,
            'parts' => [],
            'file_path' => null,
        ])->save();

        Audit::record('core.security.export.cancelled', $row,
            summary: __('data_exports.audit.cancelled', [], 'bn'),
            changes: ['status' => [$before, 'cancelled']],
            meta: array_filter(['by' => $by, 'reason' => $reason]),
            business: false,
            actor: $actor ?? $row->user,
            actorType: $by === 'system' ? 'system' : ($by === 'admin' ? 'admin' : 'user'));

        if ($by === 'admin') {
            Audit::record('admin.data_export.cancelled', $row,
                summary: __('data_exports.audit.admin_cancelled', ['name' => (string) $row->user?->name], 'bn'),
                meta: ['reason' => $reason, 'scope' => $row->scope],
                business: false,
                actor: $actor,
                actorType: 'admin');
        }
    }

    private static function expireRow(DataExport $row, string $reason, ?User $actor, ?string $note, string $by): void
    {
        self::deleteFiles($row->partList());
        $row->forceFill([
            'status' => 'expired',
            'expired_reason' => $reason,
            'expired_at' => now(),
            'file_path' => null,
            'parts' => array_map(fn ($p) => array_merge($p, ['path' => null]), $row->partList()),
            'cancel_reason' => $note ?? $row->cancel_reason,
            'cancelled_by' => $by === 'admin' ? $actor?->getKey() : $row->cancelled_by,
        ])->save();

        Audit::record('core.security.export.expired', $row,
            summary: __('data_exports.audit.expired', ['reason' => __('data_exports.options.expired_reason.'.$reason, [], 'bn')], 'bn'),
            changes: ['status' => ['ready', 'expired']],
            meta: array_filter(['reason' => $reason, 'note' => $note]),
            business: false,
            actor: $actor ?? $row->user,
            actorType: $by === 'system' ? 'system' : ($by === 'admin' ? 'admin' : 'user'));

        if ($by === 'admin') {
            Audit::record('admin.data_export.expired', $row,
                summary: __('data_exports.audit.admin_expired', ['name' => (string) $row->user?->name], 'bn'),
                meta: ['reason' => $note, 'expired_reason' => $reason, 'scope' => $row->scope],
                business: false,
                actor: $actor,
                actorType: 'admin');
        }
    }
}
