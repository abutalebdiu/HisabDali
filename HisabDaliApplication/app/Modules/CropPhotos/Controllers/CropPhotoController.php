<?php

namespace App\Modules\CropPhotos\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Requests\CropPhotoRequest;
use App\Modules\CropPhotos\Support\CropPhotoException;
use App\Modules\CropPhotos\Support\PlantChoice;
use App\Modules\CropPhotos\Support\PlantLooks;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M27.01 "ছবি দেখে রোগ চেনা" (/panel/crop_photos): pictures in, a first idea out, compared with the checked entries. Added by hand (batch 25). */
class CropPhotoController extends Controller
{
    public function index(): View
    {
        return view('crop_photos::index', [
            'looks' => CropPhoto::query()->with(['crop', 'files', 'operation'])->orderByDesc('created_at')->orderByDesc('id')->paginate((int) CaseSettings::get('per_page')),
        ]);
    }

    public function create(Request $request): View
    {
        $cycle = $request->query('cycle');

        return view('crop_photos::create', [
            'plants' => PlantChoice::options(),
            'chosen' => PlantChoice::value(PlantChoice::cropId($request->query('crop')), is_string($cycle) && $cycle !== '' ? $cycle : null),
            'noAi' => PlantLooks::whyNoAi(CurrentBusiness::get(), $this->user($request)),
            'sample' => PlantLooks::isSample(),
            'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(CropPhotoRequest $request): RedirectResponse
    {
        try {
            $look = PlantLooks::start(CurrentBusiness::get(), $this->user($request), $request->values(), $request->pictures(), $request->boolean('ask'));
        } catch (CropPhotoException $e) {
            return back()->withInput($request->except('photos'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.crop_photos.show', $look);
    }

    public function show(Request $request, CropPhoto $cropPhoto): View
    {
        $cropPhoto->load(['crop', 'files', 'operation']);
        $keys = array_column((array) $cropPhoto->guesses, 'key');

        return view('crop_photos::show', [
            'look' => $cropPhoto, 'state' => $cropPhoto->stateNow(),
            'entries' => PlantLooks::entries($cropPhoto, $cropPhoto->outcome === 'matched' ? [(string) $cropPhoto->matched_key] : $keys),
            'noAi' => PlantLooks::whyNoAi(CurrentBusiness::get(), $this->user($request), (string) $cropPhoto->crop_id),
            'sample' => PlantLooks::isSample(),
        ]);
    }

    /** Shows pictures kept before to the AI, with the tick given just now. */
    public function ask(Request $request, CropPhoto $cropPhoto): RedirectResponse
    {
        $request->validate(['notice' => ['accepted']], ['notice.accepted' => __('crop_photos.errors.notice')]);
        PlantLooks::ask($cropPhoto, CurrentBusiness::get(), $this->user($request));

        return redirect()->route('panel.crop_photos.show', $cropPhoto);
    }

    /** Which one matches: a key, "none", or "again" to compare once more. */
    public function answer(Request $request, CropPhoto $cropPhoto): RedirectResponse
    {
        $key = (string) $request->validate(['key' => ['required', 'string', 'max:120']], ['key.required' => __('crop_photos.errors.not_a_guess')])['key'];

        try {
            $key === 'again' ? PlantLooks::compareAgain($cropPhoto) : PlantLooks::answer($cropPhoto, $key === 'none' ? null : $key);
        } catch (CropPhotoException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.crop_photos.show', $cropPhoto);
    }

    public function destroy(CropPhoto $cropPhoto): RedirectResponse
    {
        PlantLooks::delete($cropPhoto);

        return redirect()->route('panel.crop_photos.index')->with('success', __('crop_photos.done.deleted'));
    }

    public function picture(CropPhoto $cropPhoto, int $page): Response
    {
        return PlantPictures::show($cropPhoto->files()->where('page', $page)->value('path'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
