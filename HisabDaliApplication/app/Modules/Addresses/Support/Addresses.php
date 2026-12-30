<?php

namespace App\Modules\Addresses\Support;

use App\Models\User;
use App\Modules\Addresses\Models\UserAddress;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M03.10 A person's saved addresses: the only place that writes
 * user_addresses. The checkout (M17.02) and booking ask of(); the tick "keep
 * this address" calls remember(). Added by hand (batch 13).
 *
 * Every write locks the person's row first, so two devices can never make
 * two defaults or go over the limit. A person with addresses always has one
 * default: the first saved, and when the default is deleted the newest one
 * left. The audit log says which address (its name and district), never the
 * address line itself (BR-M03.10-03).
 */
final class Addresses
{
    /**
     * For the pages that offer them, the default first; [] when nobody is signed in.
     *
     * @return list<array{id: string, label: array{bn: string, en: string}, line: string, district: string, upazila: string, default: bool}>
     */
    public static function of(?User $user): array
    {
        return $user === null ? [] : self::list($user)->map(fn (UserAddress $a) => [
            'id' => (string) $a->getKey(),
            'label' => $a->names(),
            'line' => (string) $a->address_line,
            'district' => (string) $a->district,
            // Under its name of today (batch 50): the forms compare it and put it into their list.
            'upazila' => Upazilas::current($a->district, $a->upazila),
            'default' => (bool) $a->is_default,
        ])->values()->all();
    }

    /** @return Collection<int, UserAddress> the default first, then the newest */
    public static function list(User $user): Collection
    {
        return UserAddress::query()->where('user_id', $user->getKey())->orderByDesc('is_default')->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    public static function full(User $user): bool
    {
        return UserAddress::query()->where('user_id', $user->getKey())->count() >= (int) AddressSettings::get('max');
    }

    /**
     * Save the address just typed at checkout when it is not there yet. An
     * order must never fail because of it: a place that is not on the list,
     * a line too short or a full list is left out without a word.
     */
    public static function remember(User $user, string $district, string $upazila, string $line, ?string $label = null): void
    {
        $line = trim((string) BanglaInput::text($line));
        [$min, $max] = (array) AddressSettings::get('line');

        if (! Upazilas::valid($district, $upazila) || mb_strlen($line) < $min || mb_strlen($line) > $max) {
            return;
        }

        DB::transaction(function () use ($user, $district, $upazila, $line, $label) {
            self::lock($user);
            $have = self::list($user);

            if ($have->contains(fn (UserAddress $a) => $a->district === $district && Upazilas::current($district, $a->upazila) === Upazilas::current($district, $upazila) && self::same($a->address_line, $line))
                || $have->count() >= (int) AddressSettings::get('max')) {
                return;
            }

            // Not guessed: only the first one is called "home", the next are "ঠিকানা ২", "ঠিকানা ৩" until the person names them.
            $label = trim((string) $label) ?: ($have->isEmpty()
                ? (string) ((array) AddressSettings::get('labels'))[0]['bn']
                : __('addresses.numbered', ['number' => Display::number($have->count() + 1)], 'bn'));
            self::insert($user, ['label' => $label, 'district' => $district, 'upazila' => $upazila, 'address_line' => $line], false);
        });
    }

    /**
     * @param  array{label: string, district: string, upazila: string, address_line: string}  $data
     *
     * @throws AddressException when the list is full
     */
    public static function create(User $user, array $data, bool $default = false): UserAddress
    {
        return DB::transaction(function () use ($user, $data, $default) {
            self::lock($user);

            if (self::full($user)) {
                throw new AddressException((string) __('addresses.full', ['max' => Display::number((int) AddressSettings::get('max'))]));
            }

            return self::insert($user, $data, $default);
        });
    }

    /** Only the fields given change. An address stops being the default when another one is made it, not by itself. */
    public static function update(User $user, UserAddress $address, array $data, bool $default = false): UserAddress
    {
        return DB::transaction(function () use ($user, $address, $data, $default) {
            self::lock($user);
            $address->refresh()->fill($data);
            $moved = $default && ! $address->is_default;

            if (! $address->isDirty() && ! $moved) {
                return $address;
            }

            if ($moved) {
                self::clearDefault($user);
                $address->is_default = true;
            }

            $address->save();
            $changes = Audit::diff($address);
            $lineChanged = array_key_exists('address_line', $changes);
            unset($changes['address_line']);
            Audit::record('core.user.address.updated', $address,
                summary: __('addresses.audit.updated', ['label' => $address->label], 'bn'),
                changes: $changes, meta: $lineChanged ? ['line_changed' => true] : [], business: false);

            return $address;
        });
    }

    public static function makeDefault(User $user, UserAddress $address): void
    {
        self::update($user, $address, [], true);
    }

    public static function delete(User $user, UserAddress $address): void
    {
        DB::transaction(function () use ($user, $address) {
            self::lock($user);
            $address->refresh();
            $address->delete();

            if ($address->is_default) {
                self::list($user)->first()?->forceFill(['is_default' => true])->save();
            }

            Audit::record('core.user.address.deleted', $address,
                summary: __('addresses.audit.deleted', ['label' => $address->label], 'bn'),
                meta: ['label' => $address->label, 'district' => $address->district], business: false);
        });
    }

    private static function insert(User $user, array $data, bool $default): UserAddress
    {
        $default = $default || ! UserAddress::query()->where('user_id', $user->getKey())->exists();

        if ($default) {
            self::clearDefault($user);
        }

        $address = (new UserAddress($data))->forceFill(['user_id' => $user->getKey(), 'is_default' => $default]);
        $address->save();
        Audit::record('core.user.address.created', $address,
            summary: __('addresses.audit.created', ['label' => $address->label], 'bn'),
            meta: ['label' => $address->label, 'district' => $address->district, 'is_default' => $default], business: false);

        return $address;
    }

    private static function clearDefault(User $user): void
    {
        UserAddress::query()->where('user_id', $user->getKey())->where('is_default', true)->update(['is_default' => false]);
    }

    private static function lock(User $user): void
    {
        User::query()->whereKey($user->getKey())->lockForUpdate()->first();
    }

    private static function same(?string $a, string $b): bool
    {
        $clean = fn (?string $v) => mb_strtolower(preg_replace('/[\s,।.]+/u', ' ', trim((string) BanglaInput::digits((string) $v))));

        return $clean($a) === $clean($b);
    }
}
