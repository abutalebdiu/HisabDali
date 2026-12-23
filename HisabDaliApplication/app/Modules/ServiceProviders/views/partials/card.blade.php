{{--
    M81.05 One provider in a list a buyer picks from: the service page and the
    booking form use the same card. Needs $card (Support\ProviderCard). Also:

      $button  HTML in place of the "Book" button, or false for no button
      $choice  ['name' => 'provider', 'checked' => bool]: the card is a radio
               choice of a form (its value is the provider's slug), no button

    No mobile and no address stand here. Added by hand (batch 22).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\Slots; use App\Support\Display; use Carbon\CarbonImmutable;
    $p = $card->provider; $item = $card->offer->item; $choice ??= null; $button ??= null;
    $tag = $choice === null ? 'div' : 'label';
@endphp
<{{ $tag }} @class(['flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center', 'cursor-pointer has-checked:border-teal-600 has-checked:ring-1 has-checked:ring-teal-600 hover:border-teal-400' => $choice !== null])>
    @if ($choice !== null)
        <input type="radio" name="{{ $choice['name'] }}" value="{{ $p->slug }}" @checked($choice['checked'] ?? false) class="h-5 w-5 shrink-0 self-start border-gray-300 text-teal-600 focus:ring-teal-600 sm:self-center">
    @endif
    <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
            @if ($choice === null)<a href="{{ route('services.provider', $p->slug) }}" class="font-semibold text-gray-900 hover:text-teal-700">{{ $p->name }}</a>@else<span class="font-semibold text-gray-900">{{ $p->name }}</span>@endif
            @if ($card->verified)@include('service_providers::partials.mark')@endif
            @if ($card->policeOn)@include('service_providers::partials.police_mark', ['policeOn' => $card->policeOn])@endif
        </p>
        <p class="mt-1 text-sm text-gray-600">
            {{ __('service_providers.kinds.'.$p->kind) }}@if ($p->experience_years) · {{ __('service_providers.public.years', ['count' => Display::number($p->experience_years)]) }}@endif · {{ $p->placeLabel() }} <span class="text-gray-500">({{ __('service_providers.near.'.$card->near) }})</span>
        </p>
        <p class="mt-1 text-sm text-gray-600">
            @if ($p->rating_count > 0)<span class="font-medium text-amber-700">{{ __('service_providers.public.rating', ['stars' => Display::number(number_format((float) $p->rating_avg, 1)), 'count' => Display::number($p->rating_count)]) }}</span>@elseif ($p->jobs_done === 0)<span class="rounded bg-teal-50 px-1.5 py-0.5 text-xs font-medium text-teal-800">{{ __('service_providers.public.new') }}</span>@endif
            @if ($p->jobs_done > 0) @if ($p->rating_count > 0)· @endif{{ __('service_providers.public.jobs', ['count' => Display::number($p->jobs_done)]) }}@endif
            @if ($card->next) · {{ __('service_providers.public.next') }}: {{ Display::date(CarbonImmutable::parse($card->next['day'])) }}, {{ Slots::label($card->next['slot']) }}@endif
        </p>
        @if ($card->offer->note)<p class="mt-1 text-sm text-gray-600">{{ $card->offer->note }}</p>@endif
    </div>
    <div class="flex shrink-0 items-center justify-between gap-3 sm:flex-col sm:items-end">
        <p class="text-right">
            @if ($item->isQuoted())
                <span class="block text-lg font-bold text-gray-900">{{ $card->visit === 0 ? __('service_providers.public.visit_free') : Money::show((int) $card->visit) }}</span>
                <span class="block text-xs text-gray-500">{{ __('service_providers.public.visit_note') }}</span>
            @else
                <span class="block text-lg font-bold text-gray-900">{{ $card->from ? __('service_providers.public.from', ['amount' => Money::show((int) $card->unit)]) : Money::show((int) $card->estimate) }}</span>
                @if ($item->price_type === 'hourly')<span class="block text-xs text-gray-500">{{ $card->quantity > 1 && ! $card->from ? __('service_providers.public.hours', ['amount' => Money::show((int) $card->unit), 'count' => Display::number($card->quantity)]) : __('service_providers.public.per_hour') }}</span>
                @elseif ($card->quantity > 1 && ! $card->from)<span class="block text-xs text-gray-500">{{ __('service_providers.public.times', ['amount' => Money::show((int) $card->unit), 'count' => Display::number($card->quantity)]) }}</span>@endif
            @endif
        </p>
        @if ($choice === null && $button !== false)
            @if ($button !== null){!! $button !!}@else<a href="{{ $card->bookUrl() }}" class="inline-flex h-10 items-center justify-center rounded-xl bg-teal-600 px-5 text-sm font-semibold text-white hover:bg-teal-700">{{ __('service_providers.public.book') }}</a>@endif
        @endif
    </div>
</{{ $tag }}>
