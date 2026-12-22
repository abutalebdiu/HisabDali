{{-- M36.03 the photos an entry was made from, for its own page (sale, purchase, expense …). Shows nothing when there are
     none. @include('ai_drafts::partials.voucher_photos', ['voucherId' => $voucher->id]). Added by hand (batch 11). --}}
@php
    $entryPhotos = rescue(fn () => \App\Modules\AiDrafts\Support\DraftPhotos::ofVoucher((string) $voucherId), collect(), false);
@endphp
@if ($entryPhotos->isNotEmpty())
    <section class="card mt-4 print:hidden">
        <h2 class="font-semibold mb-2">{{ __('ai_photos.of_entry') }}</h2>
        <div class="flex flex-wrap gap-3">
            @foreach ($entryPhotos as $photo)
                <a href="{{ route('panel.ai_photos.photo', $photo) }}" target="_blank" rel="noopener">
                    <img src="{{ route('panel.ai_photos.photo', $photo) }}" alt="{{ __('ai_photos.page', ['n' => \App\Support\Display::number($photo->page)]) }}" loading="lazy" class="h-32 rounded-lg border border-gray-200">
                </a>
            @endforeach
        </div>
    </section>
@endif
