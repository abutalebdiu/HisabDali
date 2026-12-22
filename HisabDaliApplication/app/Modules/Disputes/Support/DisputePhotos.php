<?php

namespace App\Modules\Disputes\Support;

use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Disputes\Models\DisputeMessage;
use App\Modules\Disputes\Models\DisputePhoto;
use Symfony\Component\HttpFoundation\Response;

/** M20.02 A picture of a dispute, for one who may see the dispute. The files are kept as those of complaints (ComplaintPhotos). Added by hand (batch 16). */
final class DisputePhotos
{
    /** Never one of a note of HisabDali's own. */
    public static function show(string $disputeId, string $photoId, bool $support = false): Response
    {
        $photo = DisputePhoto::query()->where('dispute_id', $disputeId)->with('message')->find($photoId);
        abort_if($photo === null || (! $support && $photo->message?->action === DisputeMessage::NOTE) || ! ComplaintPhotos::disk()->exists($photo->path), 404);

        return ComplaintPhotos::disk()->response($photo->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
