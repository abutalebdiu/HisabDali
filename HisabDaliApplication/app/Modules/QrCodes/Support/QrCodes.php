<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Lots\Models\Lot;
use App\Modules\Notifications\Support\Notify;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrShowSetting;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Fields\CustomFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M35.01, M35.02 The one place that writes QR codes: made once for a
 * business, an asset or a lot, switched off and on, made new when a sticker
 * is lost (the old one then says so), and stopped by HisabDali. The code in
 * the picture is random and never the record's id. Added by hand (batch 18).
 */
final class QrCodes
{
    /** No 0/o, 1/l/i: a person may have to read it aloud. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** Is the module on for this business and in its district? */
    public static function moduleOn(?Business $business): bool
    {
        return $business !== null && in_array((string) QrSettings::get('module'), CustomFields::modulesOn($business), true);
    }

    /** The code in use for a record, switched off ones too. */
    public static function current(string $businessId, string $kind, string $subjectId): ?QrCode
    {
        return QrCode::withoutGlobalScope('business')->where('business_id', $businessId)->where('kind', $kind)->where('subject_id', $subjectId)
            ->where('state', '!=', QrCode::REPLACED)->first();
    }

    /** The code of this record, made now when there is none. */
    public static function make(Business $business, Business|Asset|Lot $record, string $userId): QrCode
    {
        $kind = QrSubjects::kindOf($record);
        $owner = (string) ($record instanceof Business ? $record->getKey() : $record->getAttribute('business_id'));

        if ($kind === null || $owner !== (string) $business->getKey()) {
            throw new QrException('not_for_this');
        }

        return DB::transaction(function () use ($business, $record, $kind, $userId) {
            // Two presses at once give one code.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if ($have = self::current((string) $business->getKey(), $kind, (string) $record->getKey())) {
                return $have;
            }

            if (! QrSubjects::isOpen($record)) {
                throw new QrException('record_closed', ['name' => QrSubjects::label($record)['name']]);
            }

            $code = self::fresh($business, $kind, (string) $record->getKey(), $userId, null);
            self::note('created', $code, $record);

            return $code;
        });
    }

    /** Which facts this one shows; null = as set for the kind. @param array<string, bool>|null $shows */
    public static function show(QrCode $code, ?array $shows): QrCode
    {
        return self::change($code, 'shows', function (QrCode $row) use ($shows) {
            $row->shows = $shows === null ? null : array_intersect_key($shows, QrFields::FIELDS[$row->kind]);
        });
    }

    /** M35.04 (batch 23) May people write to the owner from this page? Null = as set for the kind. */
    public static function messages(QrCode $code, ?bool $on): QrCode
    {
        return self::change($code, 'messages', fn (QrCode $row) => $row->messages = $on);
    }

    public static function off(QrCode $code): QrCode
    {
        return self::change($code, 'off', fn (QrCode $row) => $row->state = QrCode::OFF);
    }

    public static function on(QrCode $code): QrCode
    {
        return self::change($code, 'on', function (QrCode $row) {
            if ($row->isStopped()) {
                throw new QrException('stopped');
            }
            $row->state = QrCode::ON;
        });
    }

    /** The sticker is lost or copied: a new code with the same switches; the old one says it is old. */
    public static function renew(QrCode $code, string $userId): QrCode
    {
        return DB::transaction(function () use ($code, $userId) {
            $business = Business::query()->whereKey($code->business_id)->lockForUpdate()->firstOrFail();
            $old = self::locked($code);

            if ($old->isStopped()) {
                throw new QrException('stopped');
            }

            $record = QrSubjects::of($old);

            if (! QrSubjects::isOpen($record)) {
                throw new QrException('record_closed', ['name' => QrSubjects::label($record)['name']]);
            }

            // The old one leaves first: only one code of a record is in use.
            $old->forceFill(['state' => QrCode::REPLACED, 'changed_at' => now()])->save();
            $new = self::fresh($business, $old->kind, (string) $old->subject_id, $userId, $old->shows, $old->messages);
            $old->forceFill(['replaced_by_id' => $new->getKey()])->save();
            self::note('renewed', $new, $record, ['old' => $old->number]);

            return $new;
        });
    }

    /** What every code of a kind shows, unless it has switches of its own. @param array<string, bool> $shows */
    public static function saveUsual(Business $business, string $kind, array $shows): void
    {
        DB::transaction(function () use ($business, $kind, $shows) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = QrShowSetting::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', $kind)->first() ?? new QrShowSetting;
            $before = QrFields::usual((string) $business->getKey(), $kind);
            $after = array_replace($before, array_intersect_key($shows, QrFields::FIELDS[$kind]));
            $row->forceFill(['business_id' => $business->getKey(), 'kind' => $kind, 'shows' => $after])->save();

            if ($before !== $after) {
                Audit::record('core.qr.code.usual_updated', $row, summary: __('qr_codes.audit.usual', ['kind' => __('qr_codes.kinds.'.$kind, [], 'bn')], 'bn'),
                    changes: Audit::compare($before, $after), business: $business);
            }
        });
    }

    /** M35.04 (batch 23) The same for every code of a kind; $all = codes with a switch of their own follow it from now on too. */
    public static function usualMessages(Business $business, string $kind, bool $on, bool $all): void
    {
        DB::transaction(function () use ($business, $kind, $on, $all) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = QrShowSetting::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', $kind)->first() ?? new QrShowSetting;
            $before = $row->messages;
            $row->forceFill(['business_id' => $business->getKey(), 'kind' => $kind, 'shows' => $row->shows ?? [], 'messages' => $on])->save();
            $changed = $all ? QrCode::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', $kind)->where('state', '!=', QrCode::REPLACED)
                ->whereNotNull('messages')->update(['messages' => null, 'changed_at' => now()]) : 0;

            if ($before !== $on || $changed > 0) {
                Audit::record('core.qr.code.usual_updated', $row, summary: __('qr_codes.audit.usual', ['kind' => __('qr_codes.kinds.'.$kind, [], 'bn')], 'bn'),
                    changes: ['messages' => [$before, $on]], meta: ['codes' => $changed], business: $business);
            }
        });
    }

    // ------------------------------------------------------------ HisabDali

    /** Stopped by an admin, for a reason the owner reads. */
    public static function stop(QrCode $code, string $reason, string $adminId): QrCode
    {
        $code = DB::transaction(function () use ($code, $reason, $adminId) {
            $row = self::locked($code);

            if ($row->isStopped()) {
                throw new QrException('stopped_already');
            }

            $row->forceFill(['stopped_at' => now(), 'stopped_by' => $adminId, 'stopped_reason' => $reason])->save();
            Audit::record('platform.qr_code.stopped', $row, summary: __('qr_codes.audit.stopped', ['number' => $row->number], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);

            return $row;
        });
        self::tell($code, 'stopped', ['reason' => $reason]);

        return $code;
    }

    public static function resume(QrCode $code): QrCode
    {
        $code = DB::transaction(function () use ($code) {
            $row = self::locked($code);

            if (! $row->isStopped()) {
                throw new QrException('not_stopped');
            }

            $reason = $row->stopped_reason;
            $row->forceFill(['stopped_at' => null, 'stopped_by' => null, 'stopped_reason' => null])->save();
            Audit::record('platform.qr_code.resumed', $row, summary: __('qr_codes.audit.resumed', ['number' => $row->number], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);

            return $row;
        });
        self::tell($code, 'resumed');

        return $code;
    }

    // -------------------------------------------------------------- finding

    public static function byToken(string $token): ?QrCode
    {
        return QrCode::withoutGlobalScope('business')->where('token', $token)->first();
    }

    /** The number as somebody typed it: Bangla digits, spaces and dashes are fine. */
    public static function byNumber(string $typed): ?QrCode
    {
        $number = preg_replace('/[\s\-]+/u', '', (string) BanglaInput::digits($typed));

        return preg_match('/^\d{12}$/', (string) $number) === 1 ? QrCode::withoutGlobalScope('business')->where('number', $number)->first() : null;
    }

    // --------------------------------------------------------------- inside

    private static function fresh(Business $business, string $kind, string $subjectId, string $userId, ?array $shows, ?bool $messages = null): QrCode
    {
        $code = new QrCode;
        $code->forceFill([
            'business_id' => $business->getKey(), 'kind' => $kind, 'subject_id' => $subjectId, 'state' => QrCode::ON, 'shows' => $shows, 'messages' => $messages,
            'token' => self::newToken(), 'number' => self::newNumber(), 'created_by' => $userId, 'changed_at' => now(),
        ])->save();

        return $code;
    }

    private static function newToken(): string
    {
        do {
            $token = '';
            for ($i = 0; $i < max(12, (int) QrSettings::get('token_length')); $i++) {
                $token .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
        } while (QrCode::withoutGlobalScope('business')->where('token', $token)->exists());

        return $token;
    }

    /** Twelve digits, also random, for typing by hand. */
    private static function newNumber(): string
    {
        do {
            $number = random_int(1000, 9999).str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (QrCode::withoutGlobalScope('business')->where('number', $number)->exists());

        return $number;
    }

    /** @param callable(QrCode): mixed $do */
    private static function change(QrCode $code, string $event, callable $do): QrCode
    {
        return DB::transaction(function () use ($code, $event, $do) {
            $row = self::locked($code);
            $before = [$row->state, QrFields::of($row), $row->messages];
            $do($row);

            if (! $row->isDirty()) {
                return $row;
            }

            $row->changed_at = now();
            $row->save();
            Audit::record('core.qr.code.'.(in_array($event, ['shows', 'messages'], true) ? 'updated' : 'switched_'.$event), $row,
                summary: __('qr_codes.audit.'.$event, ['number' => $row->number, 'name' => QrSubjects::label(QrSubjects::of($row))['name']], 'bn'),
                changes: match ($event) {
                    'shows' => Audit::compare($before[1], QrFields::of($row)),
                    'messages' => ['messages' => [$before[2], $row->messages]],
                    default => ['state' => [$before[0], $row->state]],
                }, business: (string) $row->business_id);

            return $row;
        });
    }

    private static function locked(QrCode $code): QrCode
    {
        $row = QrCode::withoutGlobalScope('business')->whereKey($code->getKey())->lockForUpdate()->firstOrFail();

        if (! $row->isCurrent()) {
            throw new QrException('replaced');
        }

        return $row;
    }

    /** @param array<string, mixed> $meta */
    private static function note(string $event, QrCode $code, Business|Asset|Lot|null $record, array $meta = []): void
    {
        Audit::record('core.qr.code.'.$event, $code, summary: __('qr_codes.audit.'.$event, ['number' => $code->number, 'name' => QrSubjects::label($record)['name']], 'bn'),
            meta: ['kind' => $code->kind] + $meta, business: (string) $code->business_id);
    }

    /** @param array<string, string> $values */
    private static function tell(QrCode $code, string $key, array $values = []): void
    {
        $values += ['name' => QrSubjects::label(QrSubjects::of($code))['name'], 'number' => $code->number];
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('qr_codes.notice.'.$key.'.'.$part, $values, $locale), '{}', '()');
            }
        }

        try {
            Notify::send(Business::query()->findOrFail($code->business_id), null, 'qr_code.for_owner',
                $texts + ['_dedupe' => mb_substr($key.':'.$code->getKey().':'.now()->timestamp, 0, 80)], route('panel.qr_codes.show', $code, absolute: false));
        } catch (Throwable $e) {
            Log::warning('qr_codes.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
        }
    }
}
