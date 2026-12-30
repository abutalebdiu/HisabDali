{{-- "বলে লিখুন" on the form of a sale, purchase, cost, income, collection or supplier payment (FR-M36.02-01): opens the draft page with that kind chosen.
     Nothing is drawn where AI entry is off or the person may not use it for this kind. Needs $kind. Added by hand (batch 50). --}}
@if (\App\Modules\AiDrafts\Support\DraftKinds::offered(\App\Support\Access\CurrentBusiness::get(), $kind))
    <p class="mb-4"><a href="{{ route('panel.ai_drafts.create', ['kind' => $kind]) }}" class="btn-secondary">{{ __('ai_drafts.card.say_link') }}</a></p>
@endif
