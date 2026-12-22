<?php

namespace App\Modules\Hr\Support;

use App\Modules\Hr\Models\Employee;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Security\SensitiveData;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * M79.01 The photo of an employee: drawn again as a small JPEG (what was
 * hidden in the file is gone) and encrypted before it touches the private
 * disk. There is no public address; the controllers check who asks.
 * Added by hand (batch 18).
 */
final class HrPhotos
{
    /** @return string the path @throws HrException photo */
    public static function store(UploadedFile $file, string $businessId): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) HrSettings::get('photo_side'));
        $path = 'businesses/'.$businessId.'/employees/'.Str::uuid7().'.enc';

        if ($small === null || ! SellerStores::disk()->put($path, SensitiveData::encrypt($small))) {
            throw new HrException('photo', [], 'photo');
        }

        return $path;
    }

    public static function show(Employee $employee): Response
    {
        $path = $employee->photo_path;
        abort_if($path === null || ! SellerStores::disk()->exists($path), 404);

        return response(SensitiveData::decrypt((string) SellerStores::disk()->get($path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="employee.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public static function remove(?string $path): void
    {
        $path === null || SellerStores::disk()->delete($path);
    }
}
