{{-- M42.05 What each service takes on average, and how it is written. Needs $services, $recipes (by service id), $mode. Added by hand (batch 26). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.salon.service.manage'); $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('salon_supplies.nav.services')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_supplies.nav.services') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_supplies.services_intro') }}</p>
    @include('salon_supplies::partials.nav', ['at' => 'services'])
    @if ($may)
        <form method="POST" action="{{ route('panel.salon_supplies.mode') }}" class="card mb-4 max-w-2xl space-y-2">@csrf @method('PUT')
            <fieldset><legend class="font-semibold">{{ __('salon_supplies.mode.label') }}</legend>
                @foreach (['ask', 'auto', 'off'] as $m)<label class="mt-2 flex items-start gap-2 text-sm"><input type="radio" name="supplies" value="{{ $m }}" class="mt-0.5 h-5 w-5" @checked(old('supplies', $mode) === $m)><span>{{ __('salon_supplies.mode.'.$m) }}</span></label>@endforeach</fieldset>
            @error('supplies')<p class="error">{{ $message }}</p>@enderror
            <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>
    @endif
    @if ($services->isEmpty())<p class="card text-gray-600">{{ __('salon_supplies.no_services') }}</p>@endif
    <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($services as $s)
            <li class="card !p-4 text-sm"><p class="flex items-start justify-between gap-2"><span class="font-semibold">{{ $s->label() }}</span>@if ($may)<a href="{{ route('panel.salon_supplies.services.edit', $s) }}" class="btn-link !px-0 !py-0">{{ __('salon_supplies.write') }}</a>@endif</p>
                @forelse ($recipes[(string) $s->id] ?? [] as $r)<p class="mt-1 flex justify-between gap-2 text-gray-700"><span class="min-w-0">{{ $r->item->name }}</span><span class="shrink-0">{{ Display::quantity($r->qty) }} {{ $en ? $r->unit->name_en : $r->unit->name_bn }}</span></p>
                @empty<p class="mt-1 text-gray-500">{{ __($s->is_package ? 'salon_supplies.by_parts' : 'salon_supplies.nothing_written') }}</p>@endforelse</li>
        @endforeach
    </ul>
</x-layouts.panel>
