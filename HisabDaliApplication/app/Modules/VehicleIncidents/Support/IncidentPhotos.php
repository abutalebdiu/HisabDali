<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentPhoto;
use App\Support\Display;
use App\Support\Security\SensitiveData;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M37.06 The private pictures of an incident. Each is drawn again as a
 * smaller JPEG, so the place and the camera hidden in the file are gone, and
 * encrypted before it touches the private disk. There is no public address:
 * IncidentPhotoController checks who asks. A bad file is left out with a
 * word about it, the good ones beside it are kept. The only writer of
 * vehicle_incident_photos. Added by hand (batch 24).
 */
final class IncidentPhotos
{
    /**
     * @param  list<UploadedFile>  $files
     * @return array{kept: int, problems: list<string>} problems: what was left out and why, ready to show
     *
     * @throws IncidentException not_open
     */
    public static function add(VehicleIncident $incident, array $files, string $kind, ?string $userId): array
    {
        $out = ['kept' => 0, 'problems' => []];
        $most = (int) IncidentSettings::get('photos');

        foreach (array_values($files) as $file) {
            $why = self::whyNot($file);
            $bytes = $why === null ? (string) file_get_contents($file->getRealPath()) : '';
            $picture = $why === null ? AdPicture::read($bytes) : null;
            $why ??= $picture === null ? 'unreadable' : self::keep($incident, $picture->jpeg((int) IncidentSettings::get('photo_side'), mark: false)['bytes'], hash('sha256', $bytes), $kind, $most, $userId);

            if ($why === null) {
                $out['kept']++;

                continue;
            }

            $out['problems'][] = (string) __('vehicle_incidents.photo.'.$why, ['name' => mb_substr((string) $file->getClientOriginalName(), 0, 40), 'max' => Display::number($most), 'mb' => Display::number(intdiv((int) IncidentSettings::get('photo_kb'), 1024))]);

            if ($why === 'too_many') {
                break;
            }
        }

        $out['kept'] > 0 && Incidents::log('photos', $incident->loadMissing('vehicle'), ['pictures' => $out['kept'], 'kind' => $kind]);

        return $out;
    }

    /** @throws IncidentException not_open */
    public static function remove(VehicleIncident $incident, VehicleIncidentPhoto $photo): void
    {
        DB::transaction(function () use ($incident, $photo) {
            $row = Incidents::lock($incident);
            Incidents::mustBeOpen($row);
            $photo->delete();
            DB::afterCommit(fn () => SellerStores::disk()->delete($photo->file_path));
            Incidents::log('photo_removed', $row, ['kind' => $photo->kind]);
        });
    }

    /** Every picture; the files go when the step is kept. Inside a transaction. */
    public static function purge(VehicleIncident $incident): void
    {
        $paths = VehicleIncidentPhoto::query()->withoutGlobalScope('business')->where('vehicle_incident_id', $incident->getKey())->pluck('file_path')->all();
        VehicleIncidentPhoto::query()->withoutGlobalScope('business')->where('vehicle_incident_id', $incident->getKey())->delete();
        $paths === [] || DB::afterCommit(fn () => SellerStores::disk()->delete($paths));
    }

    public static function show(VehicleIncidentPhoto $photo): Response
    {
        abort_unless(SellerStores::disk()->exists($photo->file_path), 404);

        return response(SensitiveData::decrypt((string) SellerStores::disk()->get($photo->file_path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="picture.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** The name of a word in vehicle_incidents.photo.*, or null when the file may be read. */
    private static function whyNot(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'too_big' : 'unreadable';
        }

        return match (true) {
            $file->getSize() > (int) IncidentSettings::get('photo_kb') * 1024 => 'too_big',
            // By what is in the file, not by its name.
            ! in_array($file->guessExtension(), (array) IncidentSettings::get('photo_mimes'), true) => 'unreadable',
            default => null,
        };
    }

    /** @return ?string why it was not kept after all */
    private static function keep(VehicleIncident $incident, string $small, string $hash, string $kind, int $most, ?string $userId): ?string
    {
        $path = 'businesses/'.$incident->business_id.'/vehicle_incidents/'.Str::uuid7().'.enc';

        if (! SellerStores::disk()->put($path, SensitiveData::encrypt($small))) {
            return 'unreadable';
        }

        try {
            $why = DB::transaction(function () use ($incident, $path, $hash, $kind, $most, $userId) {
                $row = Incidents::lock($incident);
                Incidents::mustBeOpen($row);

                if ($row->photos()->count() >= $most) {
                    return 'too_many';
                }

                if ($row->photos()->where('file_hash', $hash)->exists()) {
                    return 'twice';
                }

                (new VehicleIncidentPhoto)->forceFill(['business_id' => $row->business_id, 'vehicle_incident_id' => $row->getKey(), 'kind' => $kind, 'file_path' => $path, 'file_hash' => $hash, 'created_by' => $userId, 'created_at' => now()])->save();

                return null;
            });
        } catch (Throwable $e) {
            SellerStores::disk()->delete($path);

            throw $e;
        }

        $why === null || SellerStores::disk()->delete($path);

        return $why;
    }
}
