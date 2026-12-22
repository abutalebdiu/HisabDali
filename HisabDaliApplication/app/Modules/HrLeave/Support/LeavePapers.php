<?php

namespace App\Modules\HrLeave\Support;

use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Security\SensitiveData;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * M79.03 The paper to a leave (a doctor's note): drawn again as a smaller
 * JPEG and encrypted before it touches the private disk. There is no public
 * address; the controllers check who asks. Added by hand (batch 19).
 */
final class LeavePapers
{
    /** @return string the path @throws LeaveException photo */
    public static function store(UploadedFile $file, string $businessId): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) LeaveSettings::get('paper_side'));
        $path = 'businesses/'.$businessId.'/leave/'.Str::uuid7().'.enc';

        if ($small === null || ! SellerStores::disk()->put($path, SensitiveData::encrypt($small))) {
            throw new LeaveException('photo', [], 'paper');
        }

        return $path;
    }

    public static function show(HrLeave $leave): Response
    {
        $path = $leave->paper_path;
        abort_if($path === null || ! SellerStores::disk()->exists($path), 404);

        return response(SensitiveData::decrypt((string) SellerStores::disk()->get($path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public static function remove(?string $path): void
    {
        $path === null || SellerStores::disk()->delete($path);
    }
}
