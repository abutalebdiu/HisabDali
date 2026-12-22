{{-- M15.14 One visit for the buyer: what was agreed, and their next step. Opened with the account or with the key in the link. Added by hand (batch 17). --}}
@php
    use App\Modules\BigListings\Models\ListingViewing;
    use App\Support\Display;
    use App\Support\Site\SampleCatalog as C;

    $offered = $viewing->state === ListingViewing::OFFERED && $viewing->offered_at->isFuture();
    $go = route('shop.viewings.step', $viewing->getKey());
@endphp
<x-layouts.shop :title="__('listing_viewings.one')">
    @if ($viewing->user_id !== null)<a href="{{ route('shop.viewings.index') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('listing_viewings.mine') }}</a>@endif
    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="min-w-0 break-words text-2xl font-bold text-gray-900">{{ $viewing->listing->title() }}</h1>
        @include('big_listings::viewings._state')
    </div>
    @if ($viewing->user_id === null)<p class="mt-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('listing_viewings.keep_link') }}</p>@endif
    @error('step')<p class="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="h-fit rounded-2xl border border-gray-200 bg-white p-6 text-sm shadow-sm">
            <p class="text-lg font-semibold text-gray-900">{{ __($viewing->meets_at ? 'listing_viewings.agreed_at' : ($viewing->state === ListingViewing::OFFERED ? 'listing_viewings.offered' : 'listing_viewings.wanted'), ['time' => ListingViewing::timeText($viewing->at())]) }}</p>
            @if ($viewing->answer)<p class="mt-3"><span class="text-gray-500">{{ __('listing_viewings.said') }}:</span> <span class="whitespace-pre-line break-words">{{ $viewing->answer }}</span></p>@endif
            @if ($viewing->note)<p class="mt-2"><span class="text-gray-500">{{ __('listing_viewings.fields.note') }}:</span> <span class="whitespace-pre-line break-words">{{ $viewing->note }}</span></p>@endif
            <dl class="mt-4 space-y-2 border-t border-gray-100 pt-4">
                <div><dt class="inline text-gray-500">{{ __('listing_viewings.seller') }}:</dt> <dd class="inline font-medium">@if ($seller['url'])<a href="{{ $seller['url'] }}" class="text-emerald-700 hover:underline">{{ C::t($seller['name']) }}</a>@else{{ C::t($seller['name']) }}@endif</dd></div>
                @if (filled($big->view_place))<div><dt class="inline text-gray-500">{{ __('listing_viewings.place') }}:</dt> <dd class="inline break-words">{{ $big->view_place }}</dd></div>@endif
            </dl>
            @if ($mobile)<a href="tel:{{ $mobile }}" class="btn-secondary mt-4 h-11 justify-center px-5">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ Display::digits((string) preg_replace('/^\+88/', '', $mobile)) }}</a>@endif
            @if ($public)<p class="mt-4"><a href="{{ route('shop.show', $viewing->listing->slug) }}" class="font-medium text-emerald-700 hover:underline">{{ __('big_listings.admin.look') }} →</a></p>
            @else<p class="mt-4 text-gray-600">{{ __('listing_viewings.gone') }}</p>@endif
        </section>

        @if ($viewing->isOpen())
            <section class="h-fit space-y-5 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                @if ($offered)
                    <form method="POST" action="{{ $go }}">@csrf<input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="step" value="accept"><button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('listing_viewings.buyer_steps.accept') }}</button></form>
                @endif
                @if ($days !== [])
                    <details @if ($errors->hasAny(['day', 'time'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('listing_viewings.buyer_steps.again') }}</summary>
                        <form method="POST" action="{{ $go }}" class="mt-3 space-y-4" novalidate>
                            @csrf
                            <input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="step" value="again">
                            <x-form.select name="day" :label="__('listing_viewings.fields.day')" :options="$days" required />
                            <x-form.select name="time" :label="__('listing_viewings.fields.time')" :options="$times" required />
                            <button type="submit" class="btn-secondary h-11 w-full justify-center">{{ __('listing_viewings.buyer_steps.again') }}</button>
                        </form>
                    </details>
                @endif
                <form method="POST" action="{{ $go }}">@csrf<input type="hidden" name="key" value="{{ $key }}"><input type="hidden" name="step" value="withdraw"><button type="submit" class="btn-link !px-0 !text-red-700">{{ __('listing_viewings.buyer_steps.withdraw') }}</button></form>
            </section>
        @endif
    </div>
</x-layouts.shop>
