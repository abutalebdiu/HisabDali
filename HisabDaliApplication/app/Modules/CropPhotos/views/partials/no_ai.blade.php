{{-- Why the AI does not look at pictures now; the page goes on without it. Needs $why (lang crop_photos.no_ai.*, or an error of the gateway, or null). Added by hand (batch 25). --}}
@if ($why !== null)
    <div class="mb-4 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">
        <p>{{ __('crop_photos.no_ai.'.(Lang::has('crop_photos.no_ai.'.$why) ? $why : 'failed')) }}</p>
        @if ($why === 'consent' && Route::has('account.consents.index'))<a href="{{ route('account.consents.index') }}" class="btn-link !px-0">{{ __('ai_drafts.card.open_consents') }}</a>@endif
    </div>
@endif
