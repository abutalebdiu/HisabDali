<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use App\Modules\ServiceProviders\Support\ServiceProviderException;
use App\Support\Security\SensitiveData;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M81.16 The picture of the trade licence or registration of an office: drawn
 * again and encrypted before it touches the private disk, as the papers of a
 * provider (ProviderPictures). An admin looks at it and says yes or no; nobody
 * decides on an office of their own. A refused picture goes at once, one that
 * passed when a newer one passes. Added by hand (batch 48).
 */
final class OfficePapers
{
    /** Why an admin refuses; words in lang service_offices.reasons. */
    public const REASONS = ['unreadable', 'other_name', 'not_this', 'old', 'other'];

    /** @throws OfficeException picture */
    public static function send(User $user, ServiceOffice $office, UploadedFile $file, ?string $registrationNo): void
    {
        try {
            $path = 'platform/service_offices/'.$office->getKey().'/'.Str::uuid7().'.enc';
            ProviderPictures::disk()->put($path, ProviderPictures::prepare($file)) || throw new OfficeException('picture', field: 'paper');
        } catch (ServiceProviderException $e) {
            throw new OfficeException('picture', field: 'paper');
        }

        $kept = false;

        try {
            DB::transaction(function () use ($user, $office, $path, $registrationNo, &$kept) {
                $row = Offices::managed($user, $office);
                $old = $row->paper_path;
                $row->forceFill(['paper_path' => $path, 'paper_state' => 'waiting', 'paper_sent_at' => now(), 'paper_decided_at' => null, 'paper_decided_by' => null, 'paper_reason' => null, 'paper_note' => null] + ($registrationNo === null ? [] : ['registration_no' => $registrationNo]))->save();
                Offices::audit($row, 'paper_sent');
                DB::afterCommit(fn () => ProviderPictures::remove([$old]));
                $kept = true;
            });
        } finally {
            $kept || ProviderPictures::remove([$path]);
        }
    }

    /** Which paper, with which name and number: sent back by the page of the admin, so that the answer is to what stood there. */
    public static function seen(ServiceOffice $office): string
    {
        return hash('xxh128', implode('|', [$office->getKey(), $office->paper_path, $office->name, $office->registration_no]));
    }

    /** @param string|null $reason one of REASONS; null = it is good @param string|null $seen what seen() said on the page @throws OfficeException */
    public static function decide(ServiceOffice $office, string $adminUserId, ?string $reason, ?string $note = null, ?string $seen = null): void
    {
        DB::transaction(function () use ($office, $adminUserId, $reason, $note, $seen) {
            $row = OfficeRules::lock((string) $office->getKey());
            self::isOwn($row, $adminUserId) && throw new OfficeException('own_office');
            $row->paper_state === 'waiting' || throw new OfficeException('paper_done');
            $seen === null || hash_equals(self::seen($row), $seen) || throw new OfficeException('paper_moved');
            $path = $row->paper_path;
            $row->forceFill(['paper_state' => $reason === null ? 'passed' : 'refused', 'paper_decided_at' => now(), 'paper_decided_by' => $adminUserId, 'paper_reason' => $reason, 'paper_note' => blank($note) ? null : mb_substr((string) $note, 0, 250)] + ($reason === null ? [] : ['paper_path' => null]))->save();
            Offices::audit($row, $reason === null ? 'paper_passed' : 'paper_refused', $reason === null ? [] : ['reason' => $reason], 'admin.service_office.');
            $reason === null || DB::afterCommit(fn () => ProviderPictures::remove([$path]));
            OfficeNotices::people($row, 'manage', $reason === null ? 'paper_passed' : 'paper_refused', $row->getKey().now()->format('YmdHisu'), fn () => ['why' => trim(($reason === null ? '' : __('service_offices.reasons.'.$reason)).' '.$note)]);
        });
    }

    public static function isOwn(ServiceOffice $office, string $userId): bool
    {
        return OfficePerson::query()->where('service_office_id', $office->getKey())->where('user_id', $userId)->where('state', OfficePerson::ACTIVE)->exists();
    }

    public static function show(ServiceOffice $office): Response
    {
        $disk = ProviderPictures::disk();
        abort_if($office->paper_path === null || ! $disk->exists($office->paper_path), 404);

        return response(SensitiveData::decrypt((string) $disk->get($office->paper_path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** M01.05: number and picture of a closed office nobody is left in. */
    public static function wipe(ServiceOffice $office): void
    {
        $path = $office->paper_path;
        $office->forceFill(['paper_path' => null, 'paper_state' => $path === null ? $office->paper_state : 'none', 'registration_no' => null, 'contact_user_id' => null])->save();
        $path === null || DB::afterCommit(fn () => ProviderPictures::remove([$path]));
    }
}
