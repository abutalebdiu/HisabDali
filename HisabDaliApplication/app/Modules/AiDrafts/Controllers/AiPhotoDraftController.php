<?php

namespace App\Modules\AiDrafts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiDraftPhoto;
use App\Modules\AiDrafts\Requests\AiPhotoAgainRequest;
use App\Modules\AiDrafts\Requests\AiPhotoDraftRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\DraftKinds;
use App\Modules\AiDrafts\Support\DraftPhotos;
use App\Modules\AiDrafts\Support\PhotoDrafts;
use App\Modules\Privacy\Support\Consents;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M36.03 "ছবি থেকে এন্ট্রি": take or choose a photo of a receipt, memo or
 * challan and get a draft to check. Added by hand (batch 11). The draft
 * opens on the card of M36.02 (AiDraftController::show), with the photo
 * beside it; saving it is that page's job.
 */
class AiPhotoDraftController extends Controller
{
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('ai_drafts::ai_photos.create', [
            'moduleOn' => DraftKinds::moduleOn($business),
            'photosOn' => PhotoDrafts::on(),
            'consent' => Consents::allowsAi($this->user($request)),
            'papers' => PhotoDrafts::papers($business),
            'remaining' => rescue(fn () => AiUsage::remaining($business), null, false),
            'clientRequestId' => (string) Str::uuid(),
            'maxPages' => (int) AiDraftSettings::get('photo.max_pages'),
            'maxMb' => (int) round((int) AiDraftSettings::get('photo.max_kb') / 1024),
            'keepSide' => (int) AiDraftSettings::get('photo.keep_side'),
            'accept' => implode(',', array_unique(array_map(fn ($m) => 'image/'.($m === 'jpg' ? 'jpeg' : $m), AiDraftSettings::list('photo.mimes')))),
        ]);
    }

    public function store(AiPhotoDraftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $result = PhotoDrafts::start(CurrentBusiness::get(), $this->user($request), array_values((array) $request->file('photos')),
            (string) $data['paper'], $data['client_request_id'] ?? null, $request->boolean('same_is_fine'));

        if ($result['draft'] === null) {
            return back()->withInput($request->only('paper'))->with('error', $result['message'])
                ->with('ai_photo_same', $result['same'] === null ? null : [
                    // Only the person who made it can open the draft; an entry is opened from its own list.
                    'url' => (string) $result['same']->user_id === (string) $this->user($request)->getKey() ? route('panel.ai_drafts.show', $result['same']) : null,
                    'number' => $result['same']->voucher?->number,
                ]);
        }

        return redirect()->route('panel.ai_drafts.show', $result['draft']);
    }

    /** The same photos as another kind of paper; the old draft is closed. */
    public function again(AiPhotoAgainRequest $request, AiDraft $aiDraft): RedirectResponse
    {
        abort_unless((string) $aiDraft->user_id === (string) $this->user($request)->getKey(), 404);
        $result = PhotoDrafts::again($aiDraft, $this->user($request), (string) $request->validated('paper'));

        return $result['draft'] === null
            ? redirect()->route('panel.ai_drafts.show', $aiDraft)->with('error', $result['message'])
            : redirect()->route('panel.ai_drafts.show', $result['draft']);
    }

    /** One page. Who may see it depends on the entry it belongs to, so it is checked here and not on the route. */
    public function photo(Request $request, AiDraftPhoto $aiDraftPhoto): Response
    {
        abort_unless(DraftPhotos::mayView($aiDraftPhoto, $this->user($request)), 404);

        return DraftPhotos::response($aiDraftPhoto);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
