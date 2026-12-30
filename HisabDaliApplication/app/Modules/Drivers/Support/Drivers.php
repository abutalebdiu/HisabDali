<?php

namespace App\Modules\Drivers\Support;

use App\Models\Business;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\DriverGuarantor;
use App\Modules\Drivers\Models\DriverPaper;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M37.02 The only writer of drivers and driver_guarantors.
 *
 *  - A driver is a party with the role "driver": a mobile that a party
 *    already has means that party; when the name typed is another one, the
 *    person has to say that it is the same man or woman. A guarantor is a
 *    party with the role "guarantor".
 *  - The same NID or licence number twice among the drivers of a business
 *    is refused.
 *  - An NID or a picture of a paper is kept only when the driver agreed.
 *  - Who leaves drives no more (Duties::driverGone); some months later NID,
 *    licence number and pictures go, unless money is still open (run()).
 *  - The change log holds no number, only that something changed.
 *
 * Added by hand (batch 21).
 */
final class Drivers
{
    /** What config('hisabdali.drivers') says, or these. */
    private const FIXED = [
        'per_page' => 25,
        'nid_lengths' => [10, 13, 17],
        // Letters and digits of a licence number (least, most).
        'licence_length' => [5, 20],
        'least_age' => 18,
        'guarantors' => 2,
        'photo_kb' => 6144,
        // Longest side of a kept picture, pixels; papers have to stay readable.
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'reason' => [3, 200],
        // Months after leaving when NID, licence number and pictures are deleted; 0 = never by itself.
        'purge_months' => 12,
        'job_time' => '03:25',
    ];

    /** Fields saved as they come. */
    private const PLAIN = ['joined_on', 'father_name', 'address', 'birth_date', 'licence_class', 'licence_pro', 'licence_ends_on', 'emergency_name', 'emergency_relation', 'emergency_mobile', 'note'];

    public static function setting(string $key): mixed
    {
        return config('hisabdali.drivers.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The active party of the business with this mobile ("+8801…"), or null. */
    public static function partyWith(string $businessId, ?string $mobile): ?Party
    {
        return blank($mobile) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('mobile', $mobile)->where('status', Party::ACTIVE)->first();
    }

    /**
     * @param  array<string, mixed>  $data  as DriverRequest::details(): name, mobile, PLAIN, nid, licence, agreed, guarantors
     * @param  array<string, UploadedFile|array<int, UploadedFile>>  $files  kind => picture, guarantors => [row => picture]
     *
     * @throws DriverException already, already_left, same_person, nid_used, licence_used, agree, photo, guarantor_*
     */
    public static function create(Business $business, array $data, array $files, string $userId, bool $samePerson = false): Driver
    {
        return self::withFiles($files, (string) $business->getKey(), fn (array $paths) => self::under((string) $business->getKey(), function () use ($business, $data, $paths, $userId, $samePerson) {
            $party = self::partyWith((string) $business->getKey(), $data['mobile'] ?? null);

            if ($party === null) {
                $party = self::newParty($business, (string) $data['name'], $data['mobile'] ?? null, 'driver');
            } elseif (! $samePerson && self::flat($party->name) !== self::flat((string) $data['name'])) {
                throw new DriverException('same_person', ['name' => $party->name], 'same_person');
            }

            $have = Driver::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->first();

            if ($have !== null) {
                throw new DriverException($have->isLeft() ? 'already_left' : 'already', ['name' => $party->name], 'mobile');
            }

            PartyRoles::open($party, 'driver');
            $driver = new Driver;
            $driver->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId])->setRelation('party', $party);
            self::fill($driver, $data);
            $driver->save();
            self::rest($business, $driver, $data, $paths, $userId);
            Audit::record('transport.driver.created', $driver, summary: __('drivers.audit.created', ['name' => $party->name], 'bn'), business: $business);

            return $driver;
        }));
    }

    /**
     * nid, licence and pictures left out stay as they are; null takes the number away.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $files
     *
     * @throws DriverException as create(), and mobile_taken, joined_after_duty
     */
    public static function change(Driver $driver, array $data, array $files, string $userId): Driver
    {
        $business = Business::query()->findOrFail($driver->business_id);

        return self::withFiles($files, (string) $business->getKey(), fn (array $paths) => self::locked($driver, function (Driver $row) use ($business, $data, $paths, $userId) {
            self::renameParty($row->party, (string) $data['name'], $data['mobile'] ?? null, 'mobile');
            $first = $row->duties()->min('from_on');

            if ($first !== null && (string) $data['joined_on'] > ($first = CarbonImmutable::parse($first))->toDateString()) {
                throw new DriverException('joined_after_duty', ['day' => Display::date($first)], 'joined_on');
            }

            self::fill($row, $data);
            $row->save();
            [$changes, $hidden] = [Audit::diff($row), array_intersect(array_keys($row->getChanges()), $row->getHidden()) !== []];
            $more = self::rest($business, $row, $data, $paths, $userId);
            // Batch 24 (M38.06): with another mobile the driver's look at the own account ends.
            DB::afterCommit(fn () => \App\Modules\DriverLedger\Support\DriverViews::check((string) $row->getKey()));

            if ($changes !== [] || $hidden || $more !== []) {
                Audit::record('transport.driver.updated', $row, summary: __('drivers.audit.updated', ['name' => $row->displayName()], 'bn'), changes: $changes, meta: array_filter(['pictures' => $more]), business: $business);
            }

            return $row;
        }));
    }

    /** One picture is taken away. */
    public static function dropPaper(Driver $driver, DriverPaper $paper): void
    {
        self::locked($driver, function (Driver $row) use ($paper) {
            if (DriverPapers::drop($row, $paper->kind, $paper->guarantor_id)) {
                Audit::record('transport.driver.paper_removed', $row, summary: __('drivers.audit.paper_removed', ['name' => $row->displayName()], 'bn'), meta: ['picture' => $paper->kind], business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /** @return int duties that ended @throws DriverException state, left_before_joined */
    public static function leave(Driver $driver, string $lastDay, string $reason): int
    {
        $ended = 0;
        self::locked($driver, function (Driver $row) use ($lastDay, $reason, &$ended) {
            if ($row->isLeft()) {
                throw new DriverException('state', [], 'day');
            }

            if ($lastDay < $row->joined_on->toDateString()) {
                throw new DriverException('left_before_joined', ['day' => Display::date($row->joined_on)], 'day');
            }

            $ended = Duties::driverGone($row, $lastDay);
            $row->forceFill(['status' => Driver::LEFT, 'left_on' => $lastDay, 'left_reason' => $reason])->save();
            LicencePaper::write($row);
            Audit::record('transport.driver.left', $row, summary: __('drivers.audit.left', ['name' => $row->displayName()], 'bn'), changes: ['status' => [Driver::ACTIVE, Driver::LEFT]], meta: ['day' => $lastDay, 'reason' => $reason, 'duties' => $ended], business: (string) $row->business_id);
            // Batch 24 (M38.06): so does his look at the own account.
            DB::afterCommit(fn () => \App\Modules\DriverLedger\Support\DriverViews::check((string) $row->getKey()));

            return $row;
        });

        return $ended;
    }

    /** Drives again. @throws DriverException state */
    public static function back(Driver $driver): Driver
    {
        return self::locked($driver, function (Driver $row) {
            if (! $row->isLeft()) {
                throw new DriverException('state', [], 'day');
            }

            $row->forceFill(['status' => Driver::ACTIVE, 'left_on' => null, 'left_reason' => null, 'purged_at' => null])->save();
            PartyRoles::open($row->party, 'driver');
            LicencePaper::write($row);
            Audit::record('transport.driver.back', $row, summary: __('drivers.audit.back', ['name' => $row->displayName()], 'bn'), changes: ['status' => [Driver::LEFT, Driver::ACTIVE]], business: (string) $row->business_id);

            return $row;
        });
    }

    /** What the driver owes the business, paisa, or null while the daily deposit (M38) is not there. */
    public static function owes(Driver $driver): ?int
    {
        $money = \App\Modules\DailyDeposits\Support\DriverMoney::class;

        return class_exists($money) ? $money::due((string) $driver->business_id, (string) $driver->party_id) : null;
    }

    /** Daily: numbers and pictures of drivers who left long ago and owe nothing. @return int drivers */
    public static function run(?string $today = null): int
    {
        $months = (int) self::setting('purge_months');

        if ($months < 1) {
            return 0;
        }

        $before = CarbonImmutable::parse($today ?? self::today())->subMonthsNoOverflow($months)->toDateString();
        $done = 0;

        foreach (\App\Support\Privacy\Retention::free(Driver::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->where('status', Driver::LEFT)->whereNull('purged_at')->where('left_on', '<', $before)->with('party')->lazyById(100) as $driver) {
            if ((self::owes($driver) ?? 0) === 0) {
                self::purge($driver);
                $done++;
            }
        }

        return $done;
    }

    /** The owner's account is deleted and the business closed with it: nobody needs papers of its drivers any more. */
    public static function forget(string $userId): void
    {
        Driver::query()->withoutGlobalScope('business')->whereNull('purged_at')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->with('party')->get()->each(fn (Driver $d) => self::purge($d));
    }

    /** NID, licence, birth date, address, contact in need and every picture; name, mobile and the days stay for the books. */
    private static function purge(Driver $driver): void
    {
        self::locked($driver, function (Driver $row) {
            foreach (['nid', 'licence', 'birth_date', 'address', 'emergency_mobile'] as $field) {
                $row->setAttribute($field, null);
            }

            $row->forceFill(['father_name' => null, 'emergency_name' => null, 'emergency_relation' => null, 'licence_class' => null, 'licence_pro' => null, 'licence_ends_on' => null, 'agreed_on' => null, 'agreed_by' => null, 'purged_at' => now()])->save();

            foreach ($row->guarantors()->get() as $guarantor) {
                $guarantor->setAttribute('nid', null);
                $guarantor->save();
            }

            $pictures = DriverPapers::purge($row);
            LicencePaper::write($row);
            Audit::record('transport.driver.purged', $row, summary: __('drivers.audit.purged', ['name' => $row->displayName()], 'bn'), meta: ['pictures' => $pictures], business: (string) $row->business_id, actorType: 'system');

            return $row;
        });
    }

    /** @param array<string, mixed> $data */
    private static function fill(Driver $row, array $data): void
    {
        foreach ([...self::PLAIN, 'nid', 'licence'] as $field) {
            // An encrypted value looks new each time it is written, so one that stays is left alone.
            if (array_key_exists($field, $data) && ! (in_array($field, $row->sensitiveFields(), true) && $row->getAttribute($field) === $data[$field])) {
                $row->setAttribute($field, $data[$field]);
            }
        }

        foreach (['nid', 'licence'] as $field) {
            if (blank($data[$field] ?? null)) {
                continue;
            }

            $same = Driver::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))
                ->where($field.'_hash', $row->getAttributes()[$field.'_hash'])->with('party')->first();

            if ($same !== null) {
                throw new DriverException($field.'_used', ['name' => $same->displayName()], $field);
            }
        }
    }

    /**
     * Guarantors, pictures, the agreement and the paper of the licence.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $paths
     * @return list<string> kinds of pictures and guarantors that changed
     */
    private static function rest(Business $business, Driver $driver, array $data, array $paths, string $userId): array
    {
        $changed = [];

        foreach (DriverPaper::OWN as $kind) {
            if (isset($paths[$kind])) {
                DriverPapers::put($driver, $kind, $paths[$kind], $userId);
                $changed[] = $kind;
            }
        }

        foreach ((array) ($data['guarantors'] ?? []) as $i => $given) {
            if (self::guarantor($business, $driver, (int) $i, $given, $paths['guarantors'][$i] ?? null, $userId)) {
                $changed[] = 'guarantor';
            }
        }

        $private = $driver->nid_last4 !== null
            || $driver->papers()->where('kind', '!=', DriverPaper::PHOTO)->exists()
            || $driver->guarantors()->whereNotNull('nid_last4')->exists();

        if (! $private) {
            $driver->agreed_on === null || $driver->forceFill(['agreed_on' => null, 'agreed_by' => null])->save();
        } elseif ($driver->agreed_on === null) {
            if (! ($data['agreed'] ?? false)) {
                throw new DriverException('agree', [], 'agreed');
            }

            $driver->forceFill(['agreed_on' => self::today(), 'agreed_by' => $userId])->save();
        }

        LicencePaper::write($driver);

        return $changed;
    }

    /** @param array<string, mixed> $given id, name, relation, mobile, nid, remove @return bool something changed */
    private static function guarantor(Business $business, Driver $driver, int $i, array $given, ?string $path, string $userId): bool
    {
        $row = blank($given['id'] ?? null) ? null : $driver->guarantors()->with('party')->find($given['id']);

        if ($row === null && blank($given['name'] ?? null)) {
            return false;
        }

        if ($row !== null && ($given['remove'] ?? false)) {
            DriverPapers::drop($driver, DriverPaper::GUARANTOR, (string) $row->getKey());
            $row->delete();

            return true;
        }

        $field = 'guarantors.'.$i.'.';

        if ($row === null) {
            $party = self::partyWith((string) $business->getKey(), $given['mobile'] ?? null);

            if ($party === null) {
                $party = self::newParty($business, (string) $given['name'], $given['mobile'] ?? null, 'guarantor');
            } elseif (self::flat($party->name) !== self::flat((string) $given['name'])) {
                throw new DriverException('guarantor_name', ['name' => $party->name], $field.'name');
            }

            if ((string) $party->getKey() === (string) $driver->party_id) {
                throw new DriverException('guarantor_self', [], $field.'mobile');
            }

            if ($driver->guarantors()->where('party_id', $party->getKey())->exists()) {
                throw new DriverException('guarantor_twice', ['name' => $party->name], $field.'mobile');
            }

            PartyRoles::open($party, 'guarantor');
            $row = (new DriverGuarantor)->forceFill(['business_id' => $business->getKey(), 'driver_id' => $driver->getKey(), 'party_id' => $party->getKey()]);
            $renamed = true;
        } else {
            $renamed = self::renameParty($row->party, (string) $given['name'], $given['mobile'] ?? null, $field.'mobile');
        }

        $row->relation = $given['relation'] ?? null;

        if (array_key_exists('nid', $given) && $row->getAttribute('nid') !== $given['nid']) {
            $row->setAttribute('nid', $given['nid']);
        }

        $dirty = $row->isDirty();
        $row->save();

        if ($path !== null) {
            DriverPapers::put($driver, DriverPaper::GUARANTOR, $path, $userId, (string) $row->getKey());
        }

        return $renamed || $dirty || $path !== null;
    }

    private static function newParty(Business $business, string $name, ?string $mobile, string $role): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: __('drivers.audit.party_created', ['name' => $name], 'bn'), meta: ['roles' => [$role]], business: $business);

        return $party;
    }

    /** @return bool it was another name or number @throws DriverException mobile_taken */
    private static function renameParty(Party $party, string $name, ?string $mobile, string $field): bool
    {
        $party = Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->firstOrFail();
        $other = self::partyWith((string) $party->business_id, $mobile);

        if ($other !== null && ! $other->is($party)) {
            throw new DriverException('mobile_taken', ['name' => $other->name], $field);
        }

        $party->fill(['name' => $name, 'mobile' => $mobile])->save();

        if ($party->wasChanged()) {
            Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: (string) $party->business_id);
        }

        return $party->wasChanged();
    }

    /** One writer of drivers at a time in a business; not its row, which every other entry of the business holds on to. */
    private static function under(string $businessId, Closure $do): Driver
    {
        return DB::transaction(function () use ($businessId, $do) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['drivers.'.$businessId]);

            return $do();
        });
    }

    /** Run on the locked row; the caller's model gets the new values. */
    private static function locked(Driver $driver, Closure $do): Driver
    {
        return self::under((string) $driver->business_id, function () use ($driver, $do) {
            $row = Driver::query()->withoutGlobalScope('business')->whereKey($driver->getKey())->with('party')->lockForUpdate()->firstOrFail();
            $do($row);
            $driver->setRawAttributes($row->getAttributes(), true);

            return $driver->unsetRelations()->load('party');
        });
    }

    /** Pictures are written before the rows; when the rows are refused the files go again. @param array<string, mixed> $files */
    private static function withFiles(array $files, string $businessId, Closure $do): Driver
    {
        $paths = [];

        try {
            foreach (DriverPaper::OWN as $kind) {
                if (($files[$kind] ?? null) instanceof UploadedFile) {
                    $paths[$kind] = DriverPapers::store($files[$kind], $businessId, $kind);
                }
            }

            foreach ((array) ($files['guarantors'] ?? []) as $i => $file) {
                if ($file instanceof UploadedFile) {
                    $paths['guarantors'][$i] = DriverPapers::store($file, $businessId, 'guarantors.'.$i.'.paper');
                }
            }

            return $do($paths);
        } catch (\Throwable $e) {
            foreach (collect($paths)->flatten() as $path) {
                DriverPapers::remove($path);
            }

            throw $e;
        }
    }

    private static function flat(string $name): string
    {
        return mb_strtolower(preg_replace('/[\s.\-]+/u', '', $name) ?? $name);
    }
}
