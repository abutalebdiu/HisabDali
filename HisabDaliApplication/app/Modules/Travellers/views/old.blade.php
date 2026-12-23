{{-- M44.02 Whose papers are no longer needed: a list, and a press for each. Needs $travellers, $months. Added by hand (batch 27). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('travellers.old.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travellers.index') }}" class="btn-link !px-0">← {{ __('travellers.back') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('travellers.old.title') }}</h1>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('travellers.old.help', ['n' => Display::number($months)]) }}</p>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('travellers.clear.help') }}</p>
    @if ($travellers->isEmpty())<p class="card text-gray-600">{{ __('travellers.old.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($travellers as $traveller)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"><div><a href="{{ route('panel.travellers.show', $traveller) }}" class="font-medium text-emerald-800 hover:underline">{{ $traveller->displayName() }}</a><p class="text-xs text-gray-600">{{ $traveller->last_on ? __('travellers.old.last', ['date' => Display::date(CarbonImmutable::parse($traveller->last_on))]) : __('travellers.old.no_journey', ['date' => Display::date($traveller->updated_at)]) }}</p></div>
                    <form method="POST" action="{{ route('panel.travellers.clear', $traveller) }}">@csrf<input type="hidden" name="why" value="old"><button type="submit" class="btn-secondary !text-red-700">{{ __('travellers.clear.button') }}</button></form></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
