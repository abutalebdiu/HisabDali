<?php

namespace App\Modules\AreaMessages\Support;

use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\HomeContent\Support\HomeContent;
use App\Modules\Locations\Support\Levels;
use App\Modules\Sms\Support\SmsText;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M22.05 The way of a message from draft to its sending; the sending itself
 * is AreaSender's. The only place that writes area_messages besides it:
 *
 *  - save(): the words, the place and who, while it is a draft;
 *  - ask(): the writer asks for the approval; who it reaches is counted and
 *    kept, so that the second admin sees the same;
 *  - approve(): another admin than the one who wrote, changed or asked for
 *    it; reject() gives it back with a reason;
 *  - stop() and goOn() midway, cancel() for good. Who has it, has it.
 *
 * Added by hand (batch 18).
 */
final class AreaMessages
{
    /** @param array<string, mixed> $data of AreaMessageRequest @throws AreaMessageException */
    public static function save(?AreaMessage $message, array $data, string $adminId): AreaMessage
    {
        return DB::transaction(function () use ($message, $data, $adminId) {
            $row = $message === null ? new AreaMessage : self::locked($message);

            if ($message !== null && ! $row->isEditable()) {
                throw new AreaMessageException('locked');
            }

            $row->forceFill($data + self::place((string) $data['place']))->offsetUnset('place');
            $row->forceFill(['written_by' => $adminId] + ($message === null ? ['created_by' => $adminId] : []))->save();
            self::note($row, $message === null ? 'created' : 'changed');

            return $row;
        });
    }

    /** @throws AreaMessageException */
    public static function delete(AreaMessage $message): void
    {
        DB::transaction(function () use ($message) {
            $row = self::locked($message);

            if (! $row->isEditable()) {
                throw new AreaMessageException('locked');
            }

            self::note($row, 'deleted');
            $row->delete();
        });
    }

    /** @throws AreaMessageException */
    public static function ask(AreaMessage $message, string $adminId): AreaMessage
    {
        $row = self::step($message, [AreaMessage::DRAFT], 'asked', function (AreaMessage $row) use ($adminId) {
            $count = AreaAudience::count($row);

            if ($count['people'] === 0) {
                throw new AreaMessageException('nobody');
            }

            self::smsOk($row);

            return ['state' => AreaMessage::ASKED, 'asked_by' => $adminId, 'asked_at' => now(), 'expected' => $count, 'reason' => null];
        });
        AreaNotices::asked($row);

        return $row;
    }

    /** @throws AreaMessageException */
    public static function approve(AreaMessage $message, string $adminId): AreaMessage
    {
        return self::step($message, [AreaMessage::ASKED], 'approved', function (AreaMessage $row) use ($adminId) {
            if (in_array($adminId, [(string) $row->created_by, (string) $row->written_by, (string) $row->asked_by], true)) {
                throw new AreaMessageException('own');
            }

            self::smsOk($row);

            return ['state' => AreaMessage::APPROVED, 'approved_by' => $adminId, 'approved_at' => now()];
        });
    }

    /** @throws AreaMessageException */
    public static function reject(AreaMessage $message, string $reason): AreaMessage
    {
        $row = self::step($message, [AreaMessage::ASKED], 'rejected', fn () => ['state' => AreaMessage::DRAFT, 'reason' => $reason, 'asked_by' => null, 'asked_at' => null]);
        AreaNotices::rejected($row);

        return $row;
    }

    /** @throws AreaMessageException */
    public static function stop(AreaMessage $message, string $reason, string $adminId): AreaMessage
    {
        return self::step($message, [AreaMessage::SENDING], 'stopped', fn () => ['state' => AreaMessage::STOPPED, 'reason' => $reason, 'stopped_by' => $adminId, 'stopped_at' => now()]);
    }

    /** @throws AreaMessageException */
    public static function goOn(AreaMessage $message): AreaMessage
    {
        return self::step($message, [AreaMessage::STOPPED], 'went_on', fn () => ['state' => AreaMessage::SENDING, 'reason' => null, 'stopped_by' => null, 'stopped_at' => null]);
    }

    /** Never sent, or not to the rest. @throws AreaMessageException */
    public static function cancel(AreaMessage $message, string $reason, string $adminId): AreaMessage
    {
        return self::step($message, [AreaMessage::ASKED, AreaMessage::APPROVED, AreaMessage::STOPPED], 'cancelled', function (AreaMessage $row) use ($reason, $adminId) {
            DB::table('area_message_people')->where('area_message_id', $row->getKey())->where('state', 'waiting')->update(['state' => 'skipped', 'error' => 'cancelled']);
            DB::table('area_message_people')->where('area_message_id', $row->getKey())->where('sms_state', 'waiting')->update(['sms_state' => 'skipped']);

            return ['state' => AreaMessage::CANCELLED, 'reason' => $reason, 'stopped_by' => $adminId, 'stopped_at' => now(), 'finished_at' => now()];
        });
    }

    /** "country" or "district:<id>" as the columns of the message. @return array<string, mixed> */
    public static function place(string $typed): array
    {
        if ($typed === AreaMessage::COUNTRY) {
            return ['level' => AreaMessage::COUNTRY, 'location_id' => null, 'place_bn' => null, 'place_en' => null];
        }

        $place = self::findPlace($typed) ?? throw new AreaMessageException('place', field: 'place');
        $names = [];
        $was = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $names['place_'.$locale] = mb_substr($place->level() === 'division' ? __('area_messages.division_of', ['name' => $place->label()]) : $place->displayLabel(), 0, 200);
            }
        } finally {
            app()->setLocale($was);
        }

        return ['level' => $place->level(), 'location_id' => (string) $place->getKey()] + $names;
    }

    /** The place in use now behind "upazila:<id>", or null. */
    public static function findPlace(string $typed): ?Model
    {
        [$level, $id] = array_pad(explode(':', $typed, 2), 2, '');

        return in_array($level, AreaMessage::LEVELS, true) && Str::isUuid($id) ? Levels::model($level)::query()->find($id)?->current() : null;
    }

    /** A page of our own as its path, or null: "/shop/products", or its whole address on this site. */
    public static function ownPath(?string $typed): ?string
    {
        $typed = trim((string) $typed);
        $home = rtrim((string) config('app.url'), '/');

        // Its whole address on this site, as copied from the browser.
        if ($home !== '' && str_starts_with(mb_strtolower($typed), mb_strtolower($home).'/')) {
            $typed = mb_substr($typed, mb_strlen($home));
        }

        $link = HomeContent::link($typed);

        // Never into the admin's side, never up a folder, never to another host.
        return $link === null || ! str_starts_with($link, '/') || str_contains($link, '..') || preg_match('~^/(admin|logout|api)(/|\?|#|$)~i', $link) ? null : $link;
    }

    /** SMS only while its switch is on and in as many parts as allowed. */
    private static function smsOk(AreaMessage $row): void
    {
        if (! $row->by_sms) {
            return;
        }

        if (! AreaSettings::smsOn($row->kind)) {
            throw new AreaMessageException('sms_off');
        }

        $parts = max(SmsText::segments($row->text('sms', 'bn')), SmsText::segments($row->text('sms', 'en')));

        if ($parts > (int) AreaSettings::get('sms_parts_max')) {
            throw new AreaMessageException('sms_long', ['max' => Display::number((int) AreaSettings::get('sms_parts_max'))]);
        }
    }

    /**
     * @param  list<string>  $from  states it may be in
     * @param  Closure(AreaMessage): array<string, mixed>  $fill
     *
     * @throws AreaMessageException
     */
    private static function step(AreaMessage $message, array $from, string $what, Closure $fill): AreaMessage
    {
        return DB::transaction(function () use ($message, $from, $what, $fill) {
            $row = self::locked($message);

            if (! in_array($row->state, $from, true)) {
                throw new AreaMessageException('state', ['state' => (string) __('area_messages.states.'.$row->state)]);
            }

            $was = $row->state;
            $row->forceFill($fill($row))->save();
            self::note($row, $what, ['state' => [$was, $row->state]]);

            return $row;
        });
    }

    private static function locked(AreaMessage $message): AreaMessage
    {
        return AreaMessage::query()->lockForUpdate()->findOrFail($message->getKey());
    }

    /** @param array<string, mixed> $changes */
    public static function note(AreaMessage $row, string $what, array $changes = [], ?string $actorType = null): void
    {
        Audit::record('platform.area_message.'.$what, $row, summary: __('area_messages.audit.'.$what, ['title' => $row->title_bn, 'place' => $row->place_bn ?? __('area_messages.country', [], 'bn')], 'bn'),
            changes: $changes, meta: array_filter(['kind' => $row->kind, 'who' => $row->who, 'reason' => $row->reason, 'people' => $row->expected['people'] ?? null]), business: false, actorType: $actorType);
    }
}
