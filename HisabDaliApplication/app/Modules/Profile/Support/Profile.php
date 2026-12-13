<?php

namespace App\Modules\Profile\Support;

use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M01.03 Read and change one's own profile (FR-M01.03-01). Added by hand.
 * Used by the web page (/account/profile) and the JSON API (/account/api/me).
 *
 *  - update(): name, locale, area and address line. Last write wins
 *    (BR-M01.03-02); one audit event core.account.profile.updated with old
 *    and new values, only when something changed (§9 Duplicates).
 *  - Changing the name changes how the person shows in staff lists and the
 *    audit log, never party names a business keeps (BR-M01.03-01): nothing
 *    else is written.
 *  - users.locale is what Notify, SMS and push read for this person
 *    (FR-M01.03-03); the web page language follows at once.
 */
final class Profile
{
    public const FIELDS = ['name', 'locale', 'location_level', 'location_id', 'address_line'];

    /**
     * Save the fields given (a key left out is not changed).
     *
     * @param  array{name?: string, locale?: string, location_level?: ?string, location_id?: ?string, address_line?: ?string}  $data
     * @return array<string, array{0: mixed, 1: mixed}> what changed: field => [old, new]
     */
    public static function update(User $user, array $data): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));

        // The place saved before and later merged: picking its successor again keeps the old id (SRS M01.03 §9).
        if (array_key_exists('location_id', $data) && $data['location_id'] !== null) {
            $saved = ProfileLocation::of($user);

            if ($saved !== null && (string) $saved->current()->getKey() === (string) $data['location_id'] && $saved->current()->level() === ($data['location_level'] ?? null)) {
                $data['location_level'] = $saved->level();
                $data['location_id'] = (string) $saved->getKey();
            }
        }

        if (array_key_exists('address_line', $data)) {
            $data['address_line'] = filled($data['address_line']) ? (string) $data['address_line'] : null;
        }

        return DB::transaction(function () use ($user, $data) {
            $user->forceFill($data);

            if (! $user->isDirty()) {
                return [];
            }

            $user->save();
            $changes = Audit::diff($user, ['remember_token', 'password', 'last_login_at']);

            if ($changes !== []) {
                Audit::record('core.account.profile.updated', $user, __('profile.audit.updated', [], 'bn'), $changes, [], false);
            }

            return $changes;
        });
    }

    /** "•••••••0001": the local number with all but the last 4 digits hidden. */
    public static function maskedMobile(User $user): string
    {
        $local = $user->localMobile();
        $show = 4;

        return mb_strlen($local) <= $show ? $local : str_repeat('•', mb_strlen($local) - $show).mb_substr($local, -$show);
    }

    /** GET /me (SRS M01.03 §10). */
    public static function payload(User $user): array
    {
        $photo = ProfilePhotos::active($user);

        return [
            'id' => (string) $user->getKey(),
            'name' => $user->name,
            'mobile_masked' => self::maskedMobile($user),
            'locale' => in_array($user->locale, ['bn', 'en'], true) ? $user->locale : 'bn',
            'location' => ProfileLocation::payload($user),
            'address_line' => $user->getAttribute('address_line'),
            'photo_attachment_id' => $photo ? (string) $photo->getKey() : null,
            'photo_url' => $photo ? route('account.profile.photo', ['v' => substr((string) $photo->sha256, 0, 12) ?: $photo->getKey()]) : null,
            'status' => (string) $user->status,
        ];
    }
}
