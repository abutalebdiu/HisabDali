<?php

namespace App\Modules\RentalHandovers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Models\RentalHandoverPhoto;
use App\Modules\RentalHandovers\Requests\HandoverRequest;
use App\Modules\RentalHandovers\Support\HandoverPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M39.02 The private pictures of a handover: look at one, add some later, take one away. Added by hand (batch 24). */
class HandoverPhotoController extends Controller
{
    use Refuses;

    public function show(RentalHandoverPhoto $photo, string $size): Response
    {
        return HandoverPhotos::show($photo, $size);
    }

    public function store(Request $request, RentalHandover $handover): RedirectResponse
    {
        $files = HandoverRequest::sorted((array) $request->file('photos', []));
        $to = redirect()->route('panel.rental_handovers.show', $handover->operation_id);

        if ($files === []) {
            return $to->withErrors(['photos' => __('rental_handovers.photo.none_picked')]);
        }

        $problems = HandoverPhotos::add($handover->load('rental'), $files, (string) $request->user()->getKey());

        return ($problems === [] || count($problems) < count($files) ? $to->with('success', __('rental_handovers.done.photos')) : $to)->with('photo_problems', $problems);
    }

    public function remove(RentalHandoverPhoto $photo): RedirectResponse
    {
        return $this->doing(function () use ($photo) {
            HandoverPhotos::remove($photo);

            return redirect()->route('panel.rental_handovers.show', $photo->handover->operation_id)->with('success', __('rental_handovers.done.photo_removed'));
        });
    }
}
