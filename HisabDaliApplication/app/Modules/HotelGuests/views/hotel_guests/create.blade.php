{{-- M69.03 One guest more for a stay. Started by hisab:crud hotel_guests, then by hand (batch 41). --}}
<x-layouts.panel :title="__('hotel_guests.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.hotel_stays.show', $stay) }}" class="btn-link !px-0">← {{ $title }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hotel_guests.new') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.hotel_guests.store', $stay) }}" class="card max-w-3xl" novalidate>@csrf
        @include('hotel_guests::hotel_guests._form', ['at' => '', 'guest' => null, 'name' => null])
        @include('hotel_guests::partials.privacy')
        <div class="mt-4 flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.hotel_stays.show', $stay) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
