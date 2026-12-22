{{-- M80.02 One ad as buyers will read it: pictures, price, facts, words, place. Needs $ad, $photos, $url (fn picture, size => address). Never the number. Added by hand (batch 19). --}}
@php use App\Support\Display; $main = $photos->first(); @endphp
<section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
    @if ($main)
        <a href="{{ $url($main, 'big') }}" class="block bg-gray-100"><img src="{{ $url($main, 'big') }}" alt="{{ $ad->shownTitle() }}" width="{{ $main->width }}" height="{{ $main->height }}" class="mx-auto h-auto max-h-96 w-auto max-w-full object-contain"></a>
        @if ($photos->count() > 1)
            <ul class="flex gap-2 overflow-x-auto p-3">
                @foreach ($photos as $i => $photo)
                    <li class="shrink-0"><a href="{{ $url($photo, 'big') }}"><img src="{{ $url($photo, 'small') }}" alt="{{ __('classifieds.post.photo_n', ['n' => Display::number($i + 1)]) }}" loading="lazy" class="h-16 w-20 rounded-lg border border-gray-200 object-cover"></a></li>
                @endforeach
            </ul>
        @endif
    @endif
    <div class="p-5">
        <p class="text-xs font-medium text-violet-700">{{ __('market.ads.kind_'.($ad->business_id ? 'business' : 'person')) }}@if ($ad->business) · {{ $ad->business->name }}@endif · {{ $ad->category?->parent ? $ad->category->parent->label().' › ' : '' }}{{ $ad->category?->label() }}</p>
        <h2 class="mt-1 break-words text-xl font-bold text-gray-900 sm:text-2xl">{{ $ad->shownTitle() }}</h2>
        <p class="mt-2 flex flex-wrap items-center gap-2"><span class="text-2xl font-bold text-emerald-700">{{ $ad->priceLabel() }}</span>
            @if ($ad->negotiable)<span class="rounded bg-amber-50 px-2 py-0.5 text-sm font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif
            @if ($ad->exchange)<span class="rounded bg-sky-50 px-2 py-0.5 text-sm font-medium text-sky-800">{{ __('classifieds.fields.exchange') }}</span>@endif</p>
        <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-600">
            <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4 shrink-0']) {{ $ad->placeLabel() }}</span>
            @if ($ad->condition)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ $ad->conditionLabel() }}</span>@endif
        </p>
        @if ($facts = $ad->facts())
            <dl class="mt-4 grid gap-x-6 gap-y-2 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2">
                @foreach ($facts as $fact)
                    <div class="flex justify-between gap-3 border-b border-gray-50 pb-2"><dt class="text-gray-500">{{ $fact['label'] }}</dt><dd class="min-w-0 break-words text-right font-medium text-gray-900">{{ $fact['value'] }}</dd></div>
                @endforeach
            </dl>
        @endif
        <h3 class="mt-4 font-semibold text-gray-900">{{ __('market.ads.description') }}</h3>
        <p class="mt-1 whitespace-pre-line break-words text-gray-700">{{ $ad->description }}</p>
    </div>
</section>
