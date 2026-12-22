{{-- M80.11 Ads on the front page (a part of it the admin can move or leave out, M24.06): nothing at all while none is there. Added by hand (batch 20). --}}
@php $spotlight = App\Modules\AdBoosts\Support\AdBoosts::spotlight(); @endphp
@if ($spotlight->isNotEmpty())
    <section id="spotlight" class="mx-auto max-w-6xl px-4 pt-16">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('ad_boosts.spotlight.title') }}</h2>
                <p class="mt-1 text-gray-600">{{ __('ad_boosts.spotlight.text') }}</p>
            </div>
            <a href="{{ route('ads.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:underline">{{ __('ad_boosts.spotlight.all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3">
            @foreach ($spotlight as $ad)
                @include('classifieds::partials.card', ['ad' => $ad])
            @endforeach
        </div>
    </section>
@endif
