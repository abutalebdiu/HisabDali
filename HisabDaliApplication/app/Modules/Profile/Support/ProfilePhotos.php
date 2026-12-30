<?php

namespace App\Modules\Profile\Support;

use App\Models\User;
use App\Modules\Profile\Models\UserPhoto;
use App\Support\Audit\Audit;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M01.03 Profile photo files (SRS M01.03 §3 step 3, FR-M01.03-04). Added by
 * hand; a stand-in for the attachments service of M34 (owner type "user").
 *
 *  - upload(): keeps the file on the private disk as a "pending" row (the
 *    app's POST /me/attachments; the web form uploads and uses it at once).
 *    The same file twice (sha256) gives back the row already there.
 *  - use(): puts a pending or active photo of the same person on the
 *    profile; the photo before it becomes "replaced" (soft delete) and the
 *    change is audited as core.account.profile.photo_changed.
 *  - remove(): takes the photo off the profile ("removed").
 *  - purge(): nightly; deletes the files of replaced/removed photos older
 *    than photo_keep_days and of pending photos older than
 *    unused_photo_hours; the rows stay with purged_at.
 *
 * Images are not resized on the server (the app resizes, §3.0.16).
 */
final class ProfilePhotos
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) ProfileSettings::get('disk'));
    }

    public static function upload(User $user, UploadedFile $file): UserPhoto
    {
        $sha = hash_file('sha256', $file->getRealPath()) ?: null;

        if ($sha !== null) {
            $same = UserPhoto::query()->where('user_id', $user->getKey())->where('sha256', $sha)
                ->whereIn('status', [UserPhoto::PENDING, UserPhoto::ACTIVE])->whereNull('purged_at')->first();

            if ($same !== null) {
                return $same;
            }
        }

        $id = (string) Str::uuid7();
        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $path = self::disk()->putFileAs('users/'.$user->getKey().'/photos', $file, $id.'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Profile photo could not be stored.');
        }

        $photo = new UserPhoto([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $mime,
            'size_bytes' => max(1, (int) $file->getSize()),
            'status' => UserPhoto::PENDING,
        ]);
        $photo->forceFill(['id' => $id, 'user_id' => $user->getKey(), 'file_path' => $path, 'sha256' => $sha])->save();

        return $photo;
    }

    /** Put a photo on the profile. Returns false when nothing changed. */
    public static function use(User $user, UserPhoto $photo): bool
    {
        abort_unless((string) $photo->user_id === (string) $user->getKey(), 404);

        if ((string) $user->getAttribute('photo_attachment_id') === (string) $photo->getKey()) {
            return false;
        }

        DB::transaction(function () use ($user, $photo) {
            $old = $user->getAttribute('photo_attachment_id');
            self::retire($old, UserPhoto::REPLACED);

            $photo->forceFill(['status' => UserPhoto::ACTIVE, 'replaced_at' => null])->save();
            $user->forceFill(['photo_attachment_id' => $photo->getKey()])->save();

            Audit::record('core.account.profile.photo_changed', $user, __('profile.audit.photo_changed', [], 'bn'),
                ['photo_attachment_id' => [$old, (string) $photo->getKey()]], [], false);
        });

        return true;
    }

    /** Take the photo off the profile. Returns false when there was none. */
    public static function remove(User $user): bool
    {
        $old = $user->getAttribute('photo_attachment_id');

        if ($old === null) {
            return false;
        }

        DB::transaction(function () use ($user, $old) {
            self::retire($old, UserPhoto::REMOVED);
            $user->forceFill(['photo_attachment_id' => null])->save();

            Audit::record('core.account.profile.photo_changed', $user, __('profile.audit.photo_removed', [], 'bn'),
                ['photo_attachment_id' => [$old, null]], [], false);
        });

        return true;
    }

    /** The active photo of a person, with its file, or null. */
    public static function active(User $user): ?UserPhoto
    {
        $id = $user->getAttribute('photo_attachment_id');

        return $id ? UserPhoto::query()->whereKey($id)->where('user_id', $user->getKey())->whereNull('purged_at')->first() : null;
    }

    /**
     * Nightly cleanup (03:30 Asia/Dhaka): delete old files, keep the rows.
     *
     * @return int files deleted
     */
    public static function purge(): int
    {
        $keep = now()->subDays((int) ProfileSettings::get('photo_keep_days'));
        $unused = now()->subHours((int) ProfileSettings::get('unused_photo_hours'));
        $count = 0;

        \App\Support\Privacy\Retention::free(UserPhoto::query(), 'account', people: ['user_id'])->whereNull('purged_at')
            ->where(fn ($q) => $q
                ->where(fn ($r) => $r->whereIn('status', [UserPhoto::REPLACED, UserPhoto::REMOVED])->where('replaced_at', '<', $keep))
                ->orWhere(fn ($r) => $r->where('status', UserPhoto::PENDING)->where('created_at', '<', $unused)))
            ->orderBy('created_at')
            ->chunkById(200, function ($photos) use (&$count) {
                foreach ($photos as $photo) {
                    self::disk()->delete($photo->file_path);
                    $photo->forceFill(['purged_at' => now(), 'status' => $photo->status === UserPhoto::PENDING ? UserPhoto::REMOVED : $photo->status])->save();
                    $count++;
                }
            });

        return $count;
    }

    private static function retire(?string $photoId, string $status): void
    {
        if ($photoId) {
            UserPhoto::query()->whereKey($photoId)->update(['status' => $status, 'replaced_at' => now(), 'updated_at' => now()]);
        }
    }
}
